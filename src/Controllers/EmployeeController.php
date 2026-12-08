<?php
// ./src/Controllers/EmployeeController.php

namespace App\Controllers;

use App\Core\Database;
use App\Core\Mailer;
use PDO;

class EmployeeController
{
    public function __construct()
    {
        requireRole('employee');
    }

    public function reservations(): void
    {
        $pdo = Database::get();
        $employeeId = $this->employeeId($pdo);
        $stmt = $pdo->prepare('
            SELECT r.id, r.reservation_date, r.start_time, r.end_time,
                   r.price_at_booking, r.comment,
                   rs.code AS status_code, rs.label AS status_label,
                   s.name AS service_name, c.name AS client_name, c.surname AS client_surname,
                   (rs.code <> \'cancelled\' AND TIMESTAMP(r.reservation_date, r.start_time) >= NOW()) AS is_upcoming,
                   (TIMESTAMP(r.reservation_date, r.end_time) <= NOW()) AS can_complete
            FROM reservations r
            JOIN reservation_statuses rs ON rs.id = r.status_id
            JOIN services s ON s.id = r.service_id
            JOIN users c ON c.id = r.user_id
            WHERE r.employee_id = ?
            ORDER BY is_upcoming DESC, r.reservation_date ASC, r.start_time ASC
        ');
        $stmt->execute([$employeeId]);

        $upcomingRows = '';
        $historyRows = '';
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $reservation) {
            $isUpcoming = (bool)$reservation['is_upcoming'];
            $row = $this->reservationRow($reservation, $isUpcoming);
            if ($isUpcoming) {
                $upcomingRows .= $row;
            } else {
                $historyRows .= $row;
            }
        }

        $content = '
            <div class="admin-page"><div>
            <h1>Panel pracownika</h1>
            ' . flash() . '
            <h2>Nadchodzące wizyty</h2>
            <table>
                <tr><th>Termin</th><th>Klient</th><th>Usługa</th><th>Status</th><th>Akcja</th></tr>
                ' . ($upcomingRows !== '' ? $upcomingRows : '<tr><td colspan="5">Brak nadchodzących wizyt.</td></tr>') . '
            </table>
            <h2 class="mt-2">Historia wizyt</h2>
            <table>
                <tr><th>Termin</th><th>Klient</th><th>Usługa</th><th>Status</th><th>Akcja</th></tr>
                ' . ($historyRows !== '' ? $historyRows : '<tr><td colspan="5">Brak wcześniejszych wizyt.</td></tr>') . '
            </table>
            </div></div>
        ';
        view('Panel pracownika', $content);
    }

    public function reservationStatus(): void
    {
        validateCsrf();
        $id = filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT);
        $newStatusCode = $_POST['status'] ?? '';
        if ($id === false || $id <= 0 || !is_string($newStatusCode) ||
            !in_array($newStatusCode, ['confirmed', 'completed'], true)) {
            setFlash('Nieprawidłowa rezerwacja lub status.');
            header('Location: /pracownik/rezerwacje');
            exit;
        }

        $pdo = Database::get();
        $employeeId = $this->employeeId($pdo);
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('
                SELECT r.status_id, rs.code AS status_code,
                       (TIMESTAMP(r.reservation_date, r.start_time) >= NOW()) AS is_upcoming,
                       (TIMESTAMP(r.reservation_date, r.end_time) <= NOW()) AS visit_finished
                FROM reservations r
                JOIN employees e ON e.id = r.employee_id
                JOIN reservation_statuses rs ON rs.id = r.status_id
                WHERE r.id = ? AND e.id = ? AND e.user_id = ?
                FOR UPDATE
            ');
            $stmt->execute([$id, $employeeId, (int)$_SESSION['user']['id']]);
            $reservation = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$reservation) {
                $pdo->rollBack();
                setFlash('Nie znaleziono wizyty przypisanej do Twojego konta.');
                header('Location: /pracownik/rezerwacje');
                exit;
            }

            $isAllowedTransition =
                ($reservation['status_code'] === 'pending' && $newStatusCode === 'confirmed' && (bool)$reservation['is_upcoming']) ||
                (in_array($reservation['status_code'], ['pending', 'confirmed'], true) &&
                    $newStatusCode === 'completed' && (bool)$reservation['visit_finished']);
            if (!$isAllowedTransition) {
                $pdo->rollBack();
                setFlash('Nie można wykonać tej zmiany statusu.');
                header('Location: /pracownik/rezerwacje');
                exit;
            }

            $statusStmt = $pdo->prepare('SELECT id FROM reservation_statuses WHERE code = ?');
            $statusStmt->execute([$newStatusCode]);
            $newStatusId = $statusStmt->fetchColumn();
            if ($newStatusId === false) {
                $pdo->rollBack();
                error_log('Employee reservation status update failed: required status is missing.');
                setFlash('Nie udało się zmienić statusu wizyty. Spróbuj ponownie później.');
                header('Location: /pracownik/rezerwacje');
                exit;
            }

            $update = $pdo->prepare('UPDATE reservations SET status_id = ? WHERE id = ?');
            $update->execute([(int)$newStatusId, $id]);
            $history = $pdo->prepare('
                INSERT INTO reservation_status_history (reservation_id, old_status_id, new_status_id, changed_by)
                VALUES (?, ?, ?, ?)
            ');
            $history->execute([
                $id,
                (int)$reservation['status_id'],
                (int)$newStatusId,
                (int)$_SESSION['user']['id'],
            ]);
            $pdo->commit();
            if ($newStatusCode === 'confirmed') {
                Mailer::reservation($id, 'confirmed');
            }
            setFlash('Status wizyty został zmieniony.', 'success');
        } catch (\PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Employee reservation status update failed: ' . $e->getMessage());
            setFlash('Nie udało się zmienić statusu wizyty. Spróbuj ponownie.');
        }

        header('Location: /pracownik/rezerwacje');
        exit;
    }

    private function employeeId(PDO $pdo): int
    {
        $stmt = $pdo->prepare('SELECT id FROM employees WHERE user_id = ? AND active = 1 LIMIT 1');
        $stmt->execute([(int)$_SESSION['user']['id']]);
        $employeeId = $stmt->fetchColumn();
        if ($employeeId === false) {
            http_response_code(403);
            exit('Konto pracownika nie jest aktywne.');
        }

        return (int)$employeeId;
    }

    private function reservationRow(array $reservation, bool $isUpcoming): string
    {
        $date = \DateTime::createFromFormat('!Y-m-d', $reservation['reservation_date']);
        $dateLabel = $date !== false ? $date->format('d.m.Y') : $reservation['reservation_date'];
        $time = substr($reservation['start_time'], 0, 5) . '-' . substr($reservation['end_time'], 0, 5);
        $client = htmlspecialchars($reservation['client_name'] . ' ' . $reservation['client_surname']);
        $service = htmlspecialchars($reservation['service_name']);
        $status = htmlspecialchars($reservation['status_label']);
        $actions = '';

        if ($isUpcoming && $reservation['status_code'] === 'pending') {
            $actions = $this->statusForm((int)$reservation['id'], 'confirmed', 'Potwierdź wizytę');
        } elseif (in_array($reservation['status_code'], ['pending', 'confirmed'], true) && (bool)$reservation['can_complete']) {
            $actions = $this->statusForm((int)$reservation['id'], 'completed', 'Oznacz jako zrealizowaną');
        }

        return '<tr><td>' . htmlspecialchars($dateLabel . ' ' . $time) . '</td>' .
            '<td>' . $client . '</td><td>' . $service . '</td><td>' . $status . '</td><td>' . $actions . '</td></tr>';
    }

    private function statusForm(int $reservationId, string $status, string $label): string
    {
        return '<form method="post" action="/pracownik/rezerwacje/status">' . csrfField() . '
            <input type="hidden" name="id" value="' . $reservationId . '">
            <input type="hidden" name="status" value="' . htmlspecialchars($status) . '">
            <button type="submit">' . htmlspecialchars($label) . '</button>
        </form>';
    }
}

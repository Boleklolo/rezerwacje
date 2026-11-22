<?php
// ./src/Controllers/ReservationController.php

namespace App\Controllers;

use App\Core\Database;
use PDO;

class ReservationController
{
    public function __construct()
    {
        // Sprawdzenie czy user jest w ogóle zalogowany
        if (!isset($_SESSION['user'])) {
            setFlash('Musisz być zalogowany, aby zarządzać rezerwacjami.');
            header('Location: /login');
            exit;
        }
    }

    // Ukazanie formularzy i list

    public function myReservations(): void
    {
        requireRole('client');
        $userId = (int)$_SESSION['user']['id'];
        $pdo = Database::get();
        $stmt = $pdo->prepare('
            SELECT r.id, r.reservation_date, r.start_time, r.end_time,
                   rs.label AS status, r.price_at_booking, s.name AS service_name,
                   u.name AS employee_name, u.surname AS employee_surname,
                   CASE
                       WHEN rs.code IN (\'pending\', \'confirmed\')
                           AND TIMESTAMP(r.reservation_date, r.start_time) > NOW()
                       THEN 1 ELSE 0
                   END AS can_cancel
            FROM reservations r
            JOIN reservation_statuses rs ON r.status_id = rs.id
            JOIN services s ON r.service_id = s.id
            JOIN employees e ON r.employee_id = e.id
            JOIN users u ON e.user_id = u.id
            WHERE r.user_id = ?
            ORDER BY r.reservation_date DESC, r.start_time DESC
        ');
        $stmt->execute([$userId]);
        $reservations = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $rowsHtml = '';
        foreach ($reservations as $reservation) {
            $date = \DateTime::createFromFormat('!Y-m-d', $reservation['reservation_date']);
            $dateLabel = $date !== false ? $date->format('d.m.Y') : $reservation['reservation_date'];
            $time = substr($reservation['start_time'], 0, 5) . '–' . substr($reservation['end_time'], 0, 5);
            $cancelForm = '';
            if ((int)$reservation['can_cancel'] === 1) {
                $cancelForm = '<form method="post" action="/moje-rezerwacje/anuluj" onsubmit="return confirm(\'Czy na pewno chcesz anulować tę rezerwację?\')">' . csrfField() . '
                    <input type="hidden" name="id" value="' . (int)$reservation['id'] . '">
                    <button type="submit" class="danger">Anuluj rezerwację</button>
                </form>';
            }

            $rowsHtml .= '<tr>
                <td>' . htmlspecialchars($dateLabel . ' ' . $time) . '</td>
                <td>' . htmlspecialchars($reservation['service_name']) . '</td>
                <td>' . htmlspecialchars($reservation['employee_name'] . ' ' . $reservation['employee_surname']) . '</td>
                <td>' . htmlspecialchars(number_format((float)$reservation['price_at_booking'], 2, ',', ' ')) . ' zł</td>
                <td>' . htmlspecialchars($reservation['status']) . '</td>
                <td>' . $cancelForm . '</td>
            </tr>';
        }

        $content = '
            <div class="admin-page"><div>
            <h1>Moje rezerwacje</h1>
            ' . flash() . '
            <p><a class="btn" href="/rezerwacja">Nowa rezerwacja</a></p>
            <table>
                <tr><th>Termin</th><th>Usługa</th><th>Pracownik</th><th>Cena</th><th>Status</th><th>Akcja</th></tr>
                ' . ($rowsHtml !== '' ? $rowsHtml : '<tr><td colspan="6">Brak rezerwacji.</td></tr>') . '
            </table>
            </div></div>
        ';
        view('Moje rezerwacje', $content);
    }

    public function cancel(): void
    {
        requireRole('client');
        validateCsrf();
        $id = filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT);
        if ($id === false || $id <= 0) {
            setFlash('Nieprawidłowa rezerwacja.');
            header('Location: /moje-rezerwacje');
            exit;
        }

        $pdo = Database::get();
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('
                SELECT r.status_id, rs.code AS status_code,
                       (TIMESTAMP(r.reservation_date, r.start_time) > NOW()) AS is_future
                FROM reservations r
                JOIN reservation_statuses rs ON rs.id = r.status_id
                WHERE r.id = ? AND r.user_id = ?
                FOR UPDATE
            ');
            $stmt->execute([$id, (int)$_SESSION['user']['id']]);
            $reservation = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$reservation) {
                $pdo->rollBack();
                setFlash('Nie znaleziono rezerwacji.');
                header('Location: /moje-rezerwacje');
                exit;
            }
            if (!in_array($reservation['status_code'], ['pending', 'confirmed'], true) || !(int)$reservation['is_future']) {
                $pdo->rollBack();
                setFlash('Tej rezerwacji nie można już anulować.');
                header('Location: /moje-rezerwacje');
                exit;
            }

            $cancelledStatus = $pdo->prepare("SELECT id FROM reservation_statuses WHERE code = 'cancelled'");
            $cancelledStatus->execute();
            $cancelledStatusId = $cancelledStatus->fetchColumn();
            if ($cancelledStatusId === false) {
                $pdo->rollBack();
                error_log('Reservation cancellation failed: cancelled status is missing.');
                setFlash('Nie udało się anulować rezerwacji. Spróbuj ponownie później.');
                header('Location: /moje-rezerwacje');
                exit;
            }

            $update = $pdo->prepare('UPDATE reservations SET status_id = ? WHERE id = ? AND user_id = ?');
            $update->execute([(int)$cancelledStatusId, $id, (int)$_SESSION['user']['id']]);
            $history = $pdo->prepare('INSERT INTO reservation_status_history (reservation_id, old_status_id, new_status_id, changed_by) VALUES (?, ?, ?, ?)');
            $history->execute([$id, (int)$reservation['status_id'], (int)$cancelledStatusId, (int)$_SESSION['user']['id']]);
            $pdo->commit();
            setFlash('Rezerwacja została anulowana.', 'success');
        } catch (\PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Reservation cancellation failed: ' . $e->getMessage());
            setFlash('Nie udało się anulować rezerwacji. Spróbuj ponownie.');
        }

        header('Location: /moje-rezerwacje');
        exit;
    }

    public function employees(): void
    {
        requireRole('client');

        $serviceId = filter_var($_GET['service_id'] ?? 0, FILTER_VALIDATE_INT);
        header('Content-Type: application/json; charset=UTF-8');
        if ($serviceId === false || $serviceId <= 0) {
            http_response_code(400);
            echo json_encode(['error' => 'Wybierz prawidłową usługę.'], JSON_UNESCAPED_UNICODE);
            return;
        }

        $stmt = Database::get()->prepare('
            SELECT e.id, u.name, u.surname
            FROM employees e
            JOIN users u ON u.id = e.user_id
            JOIN employee_services es ON es.employee_id = e.id
            JOIN services s ON s.id = es.service_id
            WHERE s.id = ? AND s.active = 1 AND e.active = 1 AND u.active = 1
            ORDER BY u.surname, u.name
        ');
        $stmt->execute([$serviceId]);
        echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function form(): void
    {
        requireRole('client');
        $pdo = Database::get();
        $serviceId = filter_var($_GET['service_id'] ?? 0, FILTER_VALIDATE_INT);
        $employeeId = filter_var($_GET['employee_id'] ?? 0, FILTER_VALIDATE_INT);
        $reservationDate = $_GET['reservation_date'] ?? '';
        $reservationDate = is_string($reservationDate) ? trim($reservationDate) : '';
        $checkedAvailability = isset($_GET['service_id'], $_GET['employee_id'], $_GET['reservation_date']);

        $stmtServices = $pdo->query('SELECT id, name, price, duration FROM services WHERE active = 1 ORDER BY name');
        $services = $stmtServices->fetchAll(PDO::FETCH_ASSOC);

        if ($serviceId !== false && $serviceId > 0) {
            $stmtEmployees = $pdo->prepare('
                SELECT e.id, u.name, u.surname
                FROM employees e
                JOIN users u ON e.user_id = u.id
                JOIN employee_services es ON es.employee_id = e.id
                WHERE e.active = 1 AND u.active = 1 AND es.service_id = ?
                ORDER BY u.surname, u.name
            ');
            $stmtEmployees->execute([$serviceId]);
        } else {
            $stmtEmployees = $pdo->query('
                SELECT e.id, u.name, u.surname
                FROM employees e
                JOIN users u ON e.user_id = u.id
                WHERE e.active = 1 AND u.active = 1
                ORDER BY u.surname, u.name
            ');
        }
        $employees = $stmtEmployees->fetchAll(PDO::FETCH_ASSOC);

        $servicesOptions = '';
        foreach ($services as $s) {
            $selected = $serviceId === (int)$s['id'] ? ' selected' : '';
            $servicesOptions .= sprintf(
                '<option value="%d"%s>%s (%d min - %.2f zł)</option>',
                (int)$s['id'],
                $selected,
                htmlspecialchars($s['name']),
                (int)$s['duration'],
                (float)$s['price']
            );
        }

        $employeesOptions = '';
        foreach ($employees as $e) {
            $selected = $employeeId === (int)$e['id'] ? ' selected' : '';
            $employeesOptions .= sprintf(
                '<option value="%d"%s>%s %s</option>',
                (int)$e['id'],
                $selected,
                htmlspecialchars($e['name']),
                htmlspecialchars($e['surname'])
            );
        }

        $slotsHtml = '';
        if ($checkedAvailability) {
            $slotsHtml = $this->slotsHtml($pdo, $serviceId, $employeeId, $reservationDate);
        }

        $content = '
            <div class="auth-wrapper">
            <div>
            <h1>Złóż Rezerwację</h1>
            ' . flash() . '
            <form method="get" action="/rezerwacja">
                <label>Usługa<br>
                    <select id="reservation-service" name="service_id" data-employees-url="/rezerwacja/pracownicy" required>
                        <option value="">-- Wybierz usługę --</option>
                        ' . $servicesOptions . '
                    </select>
                </label><br><br>

                <label>Pracownik<br>
                    <select id="reservation-employee" name="employee_id" required>
                        <option value="">-- Wybierz pracownika --</option>
                        ' . $employeesOptions . '
                    </select>
                </label><br><br>

                <label>Data<br>
                    <input type="date" name="reservation_date" min="' . date('Y-m-d') . '" value="' . htmlspecialchars($reservationDate) . '" required>
                </label><br><br>

                <button type="submit" id="reservation-show">Pokaż dostępne godziny</button>
            </form>
            <div id="reservation-slots">' . $slotsHtml . '</div>
            <p><a href="/moje-rezerwacje">Powrót do listy</a></p>
            </div>
            </div>
        ';

        view('Nowa Rezerwacja', $content);
    }

    // PRZETWARZANIE FORMULARZY

    public function store(): void
    {
        requireRole('client');
        validateCsrf();

        $userId = (int)$_SESSION['user']['id'];
        $serviceId = filter_var($_POST['service_id'] ?? 0, FILTER_VALIDATE_INT);
        $employeeId = filter_var($_POST['employee_id'] ?? 0, FILTER_VALIDATE_INT);
        $reservationDate = $_POST['reservation_date'] ?? '';
        $startTime = $_POST['start_time'] ?? '';
        $comment = $_POST['comment'] ?? '';

        if ($serviceId === false || $serviceId <= 0 ||
            $employeeId === false || $employeeId <= 0 ||
            !is_string($reservationDate) || !$this->validDate($reservationDate) ||
            !is_string($startTime) || !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/', $startTime) ||
            !is_string($comment) || mb_strlen($comment) > 255) {
            setFlash('Wypełnij wszystkie wymagane pola poprawnymi danymi.');
            header('Location: /rezerwacja');
            exit;
        }

        $startTime = strlen($startTime) === 5 ? $startTime . ':00' : $startTime;
        $comment = trim($comment);
        $reservationDate = trim($reservationDate);
        $startTimestamp = strtotime($reservationDate . ' ' . $startTime);
        if ($startTimestamp === false || $startTimestamp <= time()) {
            $this->redirectToBooking($serviceId, $employeeId, $reservationDate, 'Nie można zarezerwować terminu w przeszłości.');
        }

        $pdo = Database::get();
        $pendingStatus = $pdo->prepare("SELECT id FROM reservation_statuses WHERE code = 'pending'");
        $pendingStatus->execute();
        $pendingStatusId = $pendingStatus->fetchColumn();
        if ($pendingStatusId === false) {
            error_log('Reservation creation failed: pending status is missing.');
            setFlash('Nie udało się złożyć rezerwacji. Spróbuj ponownie później.');
            header('Location: /rezerwacja');
            exit;
        }

        try {
            $pdo->beginTransaction();
            $employeeLock = $pdo->prepare('
                SELECT e.id
                FROM employees e
                JOIN users u ON u.id = e.user_id
                WHERE e.id = ? AND e.active = 1 AND u.active = 1
                FOR UPDATE
            ');
            $employeeLock->execute([$employeeId]);
            if (!$employeeLock->fetchColumn()) {
                $this->rejectBooking($pdo, $serviceId, $employeeId, $reservationDate, 'Wybrany pracownik nie istnieje lub jest nieaktywny.');
            }

            $serviceStmt = $pdo->prepare('SELECT price, duration FROM services WHERE id = ? AND active = 1 FOR UPDATE');
            $serviceStmt->execute([$serviceId]);
            $service = $serviceStmt->fetch(PDO::FETCH_ASSOC);
            if (!$service || (int)$service['duration'] <= 0) {
                $this->rejectBooking($pdo, $serviceId, $employeeId, $reservationDate, 'Wybrana usługa nie istnieje lub jest nieaktywna.');
            }

            $assignment = $pdo->prepare('
                SELECT 1 FROM employee_services
                WHERE employee_id = ? AND service_id = ?
                FOR UPDATE
            ');
            $assignment->execute([$employeeId, $serviceId]);
            if (!$assignment->fetchColumn()) {
                $this->rejectBooking($pdo, $serviceId, $employeeId, $reservationDate, 'Wybrany pracownik nie wykonuje tej usługi.');
            }

            $availableSlots = $this->availableSlots($pdo, $serviceId, $employeeId, $reservationDate);
            if (!in_array($startTime, $availableSlots, true)) {
                $this->rejectBooking($pdo, $serviceId, $employeeId, $reservationDate, 'Wybrany termin nie jest już dostępny. Wybierz godzinę z aktualnej listy.');
            }
            if ($startTimestamp <= time()) {
                $this->rejectBooking($pdo, $serviceId, $employeeId, $reservationDate, 'Nie można zarezerwować terminu w przeszłości.');
            }

            $duration = (int)$service['duration'];
            $endTime = date('H:i:s', $startTimestamp + ($duration * 60));

            // Ostatnia kontrola kolizji tuz przed zapisem, blokujaca wiec widzi najnowsze dane
            if ($this->hasConflict($pdo, $employeeId, $reservationDate, $startTime, $endTime)) {
                $this->rejectBooking($pdo, $serviceId, $employeeId, $reservationDate, 'Ten termin został właśnie zajęty. Wybierz inną godzinę.');
            }
            $insert = $pdo->prepare('
                INSERT INTO reservations
                    (user_id, employee_id, service_id, reservation_date, start_time, end_time,
                     status_id, comment, price_at_booking, duration_at_booking, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
            ');
            $insert->execute([
                $userId,
                $employeeId,
                $serviceId,
                $reservationDate,
                $startTime,
                $endTime,
                (int)$pendingStatusId,
                $comment !== '' ? $comment : null,
                (float)$service['price'],
                $duration,
            ]);
            $pdo->commit();
        } catch (\PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Reservation creation failed: ' . $e->getMessage());
            $this->redirectToBooking($serviceId, $employeeId, $reservationDate, 'Nie udało się zapisać rezerwacji. Sprawdź dostępność i spróbuj ponownie.');
        }

        setFlash('Rezerwacja została pomyślnie złożona!', 'success');
        header('Location: /moje-rezerwacje');
        exit;
    }

    // Endpoint dla JS, zwraca gotowy fragment HTML z terminami
    public function slots(): void
    {
        requireRole('client');
        $serviceId = filter_var($_GET['service_id'] ?? 0, FILTER_VALIDATE_INT);
        $employeeId = filter_var($_GET['employee_id'] ?? 0, FILTER_VALIDATE_INT);
        $reservationDate = $_GET['reservation_date'] ?? '';
        $reservationDate = is_string($reservationDate) ? trim($reservationDate) : '';

        header('Content-Type: text/html; charset=UTF-8');
        echo $this->slotsHtml(Database::get(), $serviceId, $employeeId, $reservationDate);
    }

    // Fragment z wolnymi terminami, uzywany przez form() i przez JS
    private function slotsHtml(PDO $pdo, int|false $serviceId, int|false $employeeId, string $reservationDate): string
    {
        if ($serviceId === false || $serviceId <= 0 ||
            $employeeId === false || $employeeId <= 0 ||
            !$this->validDate($reservationDate)) {
            return '<p>Wybierz prawidłową usługę, pracownika i datę.</p>';
        }

        $slots = $this->availableSlots($pdo, $serviceId, $employeeId, $reservationDate);
        if ($slots === []) {
            return '<p>Brak dostępnych terminów w wybranym dniu. Pracownik może nie pracować, być na urlopie lub mieć już zajęte terminy.</p>';
        }

        $durationStmt = $pdo->prepare('SELECT duration FROM services WHERE id = ?');
        $durationStmt->execute([$serviceId]);
        $duration = (int)$durationStmt->fetchColumn();
        $date = \DateTime::createFromFormat('!Y-m-d', $reservationDate);

        $slotOptions = '';
        foreach ($slots as $slot) {
            $endLabel = date('H:i', strtotime($reservationDate . ' ' . $slot) + ($duration * 60));
            $slotOptions .= '<label class="slot"><input type="radio" name="start_time" value="' . htmlspecialchars($slot) . '" required>'
                . '<span>' . htmlspecialchars(substr($slot, 0, 5)) . '<small>do ' . $endLabel . '</small></span></label>';
        }

        return '
            <form method="post" action="/rezerwacja">
                ' . csrfField() . '
                <input type="hidden" name="service_id" value="' . $serviceId . '">
                <input type="hidden" name="employee_id" value="' . $employeeId . '">
                <input type="hidden" name="reservation_date" value="' . htmlspecialchars($reservationDate) . '">
                <p>Wolne terminy ' . $date->format('d.m.Y') . ' (czas usługi: ' . $duration . ' min)</p>
                <div class="slot-grid">' . $slotOptions . '</div>
                <label>Komentarz (opcjonalnie)<br>
                    <input type="text" name="comment" maxlength="255">
                </label>
                <button type="submit">Zarezerwuj</button>
            </form>
        ';
    }

    // Czy jakakolwiek aktywna rezerwacja pracownika nachodzi na [start, end), takze czesciowo
    private function hasConflict(PDO $pdo, int $employeeId, string $date, string $startTime, string $endTime): bool
    {
        $stmt = $pdo->prepare("
            SELECT 1 FROM reservations
            WHERE employee_id = ? AND reservation_date = ?
              AND status_id <> (SELECT id FROM reservation_statuses WHERE code = 'cancelled')
              AND start_time < ? AND end_time > ?
            LIMIT 1
            FOR UPDATE
        ");
        $stmt->execute([$employeeId, $date, $endTime, $startTime]);
        return (bool)$stmt->fetchColumn();
    }

    private function rejectBooking(PDO $pdo, int $serviceId, int $employeeId, string $reservationDate, string $message): void    {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $this->redirectToBooking($serviceId, $employeeId, $reservationDate, $message);
    }

    private function redirectToBooking(int $serviceId, int $employeeId, string $reservationDate, string $message): void
    {
        setFlash($message);
        header('Location: /rezerwacja?' . http_build_query([
            'service_id' => $serviceId,
            'employee_id' => $employeeId,
            'reservation_date' => $reservationDate,
        ]));
        exit;
    }

    private function availableSlots(PDO $pdo, int $serviceId, int $employeeId, string $date): array
    {
        if (!$this->validDate($date) || $date < date('Y-m-d')) {
            return [];
        }

        $serviceStmt = $pdo->prepare('
            SELECT s.duration
            FROM services s
            JOIN employee_services es ON es.service_id = s.id
            JOIN employees e ON e.id = es.employee_id
            JOIN users u ON u.id = e.user_id
            WHERE s.id = ? AND e.id = ?
              AND s.active = 1 AND e.active = 1 AND u.active = 1
            LIMIT 1
        ');
        $serviceStmt->execute([$serviceId, $employeeId]);
        $duration = $serviceStmt->fetchColumn();
        if ($duration === false) {
            return [];
        }
        $duration = (int)$duration;
        if ($duration <= 0) {
            return [];
        }

        $timeOffStmt = $pdo->prepare('
            SELECT 1 FROM employee_time_off
            WHERE employee_id = ? AND date_from <= ? AND date_to >= ?
            LIMIT 1
        ');
        $timeOffStmt->execute([$employeeId, $date, $date]);
        if ($timeOffStmt->fetchColumn()) {
            return [];
        }

        $availabilityStmt = $pdo->prepare('
            SELECT start_time, end_time
            FROM employee_availability
            WHERE employee_id = ? AND day_of_week = ?
            ORDER BY start_time
        ');
        $availabilityStmt->execute([$employeeId, (int)date('w', strtotime($date))]);
        $availability = $availabilityStmt->fetchAll(PDO::FETCH_ASSOC);
        if ($availability === []) {
            return [];
        }

        $reservationsStmt = $pdo->prepare('
            SELECT reservations.start_time, reservations.end_time
            FROM reservations
            JOIN reservation_statuses rs ON rs.id = reservations.status_id
            WHERE reservations.employee_id = ? AND reservations.reservation_date = ? AND rs.code <> \'cancelled\'
        ');
        $reservationsStmt->execute([$employeeId, $date]);
        $reservations = $reservationsStmt->fetchAll(PDO::FETCH_ASSOC);

        $toMinutes = static function (string $time): int {
            return ((int)substr($time, 0, 2) * 60) + (int)substr($time, 3, 2);
        };
        $busyIntervals = array_map(
            static fn(array $reservation): array => [
                $toMinutes($reservation['start_time']),
                $toMinutes($reservation['end_time']),
            ],
            $reservations
        );

        $slots = [];
        $today = date('Y-m-d');
        $currentMinutes = (int)date('G') * 60 + (int)date('i');
        foreach ($availability as $hours) {
            $shiftStart = $toMinutes($hours['start_time']);
            $shiftEnd = $toMinutes($hours['end_time']);
            for ($start = $shiftStart; $start + $duration <= $shiftEnd; $start += 15) {
                if ($date === $today && $start <= $currentMinutes) {
                    continue;
                }

                $end = $start + $duration;
                $overlapsReservation = false;
                foreach ($busyIntervals as [$busyStart, $busyEnd]) {
                    if ($start < $busyEnd && $end > $busyStart) {
                        $overlapsReservation = true;
                        break;
                    }
                }
                if (!$overlapsReservation) {
                    $slots[sprintf('%02d:%02d:00', intdiv($start, 60), $start % 60)] = true;
                }
            }
        }

        return array_keys($slots);
    }

    private function validDate(string $date): bool
    {
        $parsed = \DateTime::createFromFormat('!Y-m-d', $date);
        return $parsed !== false && $parsed->format('Y-m-d') === $date;
    }
}
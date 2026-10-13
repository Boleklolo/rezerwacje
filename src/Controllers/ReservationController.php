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
            $this->setFlash('Musisz być zalogowany, aby zarządzać rezerwacjami.');
            header('Location: /login');
            exit;
        }
    }

    // Ukazanie formularzy i list

    public function myReservations(): void
    {
        //! Pobieramy rezerwacje tylko dla aktualnie zalogowanego usera
        $userId = (int)$_SESSION['user']['id'];
        $pdo = Database::get();
        
        // Łączenie z tabelami services, employees i users (żeby miec ładne nazwy zamiast samych ID)
        $stmt = $pdo->prepare('
            SELECT 
                r.id, 
                r.reservation_date, 
                r.start_time, 
                r.end_time, 
                rs.label AS status, 
                r.price_at_booking, 
                r.comment,
                s.name AS service_name,
                u.name AS employee_name,
                u.surname AS employee_surname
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

        $listHtml = '';
        if (empty($reservations)) {
            $listHtml = '<p>Brak rezerwacji. Zrób swoją pierwszą!</p>';
        } else {
            $listHtml .= '<ul>';
            foreach ($reservations as $res) {
                $status = htmlspecialchars($res['status']);
                $date = htmlspecialchars($res['reservation_date']);
                $time = htmlspecialchars(substr($res['start_time'], 0, 5)) . ' - ' . htmlspecialchars(substr($res['end_time'], 0, 5));
                $service = htmlspecialchars($res['service_name']);
                $employee = htmlspecialchars($res['employee_name'] . ' ' . $res['employee_surname']);
                $price = htmlspecialchars($res['price_at_booking']);

                $listHtml .= "<li>
                    <strong>{$date} ({$time})</strong> - {$service} u {$employee} | 
                    Cena: {$price} zł | Status: <em>{$status}</em>
                </li>";
            }
            $listHtml .= '</ul>';
        }

        $content = '
            <h1>Moje Rezerwacje</h1>
            ' . $this->flash() . '
            ' . $listHtml . '
            <br>
            <p><a href="/rezerwacja"><button>Nowa rezerwacja</button></a></p>
            <p><a href="/logout">Wyloguj się</a></p>
        ';

        view('Moje Rezerwacje', $content);
    }

    public function form(): void
    {
        $pdo = Database::get();

        // Pobieranie tylko aktywnych usług i pracowników z bazy
        $stmtServices = $pdo->query('SELECT id, name, price, duration FROM services WHERE active = 1');
        $services = $stmtServices->fetchAll(PDO::FETCH_ASSOC);

        $stmtEmployees = $pdo->query('
            SELECT e.id, u.name, u.surname 
            FROM employees e 
            JOIN users u ON e.user_id = u.id 
            WHERE e.active = 1
        ');
        $employees = $stmtEmployees->fetchAll(PDO::FETCH_ASSOC);

        // Generowanie opcji dla selecta z usługami
        $servicesOptions = '';
        foreach ($services as $s) {
             $servicesOptions .= sprintf(
                 '<option value="%d">%s (%d min - %.2f zł)</option>',
                 $s['id'],
                 htmlspecialchars($s['name']),
                 $s['duration'],
                 $s['price']
             );
        }

        // Generowanie opcji dla selecta z pracownikami
        $employeesOptions = '';
        foreach ($employees as $e) {
             $employeesOptions .= sprintf(
                 '<option value="%d">%s %s</option>',
                 $e['id'],
                 htmlspecialchars($e['name']),
                 htmlspecialchars($e['surname'])
             );
        }

        $content = '
            <div class="auth-wrapper">
            <div>
            <h1>Złóż Rezerwację</h1>
            ' . $this->flash() . '
            <form method="post" action="/rezerwacja">
                ' . csrfField() . '
                <label>Usługa<br>
                    <select name="service_id" required>
                        <option value="">-- Wybierz usługę --</option>
                        ' . $servicesOptions . '
                    </select>
                </label><br><br>

                <label>Pracownik<br>
                    <select name="employee_id" required>
                        <option value="">-- Wybierz pracownika --</option>
                        ' . $employeesOptions . '
                    </select>
                </label><br><br>

                <label>Data<br>
                    <input type="date" name="reservation_date" required>
                </label><br><br>

                <label>Godzina rozpoczęcia<br>
                    <input type="time" name="start_time" required>
                </label><br><br>

                <label>Komentarz (opcjonalnie)<br>
                    <input type="text" name="comment">
                </label><br><br>

                <button type="submit">Zarezerwuj</button>
            </form>
            <p><a href="/moje-rezerwacje">Powrót do listy</a></p>
            </div>
            </div>
        ';

        view('Nowa Rezerwacja', $content);
    }

    // PRZETWARZANIE FORMULARZY

    public function store(): void
    {
        validateCsrf();

        $userId          = (int)$_SESSION['user']['id'];
        $serviceId       = (int)($_POST['service_id'] ?? 0);
        $employeeId      = (int)($_POST['employee_id'] ?? 0);
        $reservationDate = trim($_POST['reservation_date'] ?? '');
        $startTime       = trim($_POST['start_time'] ?? '');
        $comment         = trim($_POST['comment'] ?? '');

        // Walidacja po stronie serwera
        if ($serviceId <= 0 || $employeeId <= 0 || $reservationDate === '' || $startTime === '') {
            $this->setFlash('Wypełnij wszystkie wymagane pola.');
            header('Location: /rezerwacja');
            exit;
        }

        // Blokada rezerwacji w przeszłości
        $startTimestamp = strtotime($reservationDate . ' ' . $startTime);
        if ($startTimestamp === false || $startTimestamp < time()) {
            $this->setFlash('Nie można zarezerwować terminu w przeszłości.');
            header('Location: /rezerwacja');
            exit;
        }

        $pdo = Database::get();

        // Pobieranie ceny i trwania usługi (zeby zapisac cenę z momentu rezerwacji)
        $stmtService = $pdo->prepare('SELECT price, duration FROM services WHERE id = ? AND active = 1 LIMIT 1');
        $stmtService->execute([$serviceId]);
        $service = $stmtService->fetch(PDO::FETCH_ASSOC);

        if (!$service) {
            $this->setFlash('Wybrana usługa nie istnieje lub jest nieaktywna.');
            header('Location: /rezerwacja');
            exit;
        }

        // Czy pracownik faktycznie wykonuje wybraną usługę
        $stmtCheck = $pdo->prepare('SELECT 1 FROM employee_services WHERE employee_id = ? AND service_id = ?');
        $stmtCheck->execute([$employeeId, $serviceId]);
        if (!$stmtCheck->fetch()) {
            $this->setFlash('Wybrany pracownik nie wykonuje tej usługi.');
            header('Location: /rezerwacja');
            exit;
        }

        $priceAtBooking    = (float)$service['price'];
        $durationAtBooking = (int)$service['duration'];

        // Obliczanie godziny zakończenia wizyty na podstawie duration z bazy
        $endTimestamp = $startTimestamp + ($durationAtBooking * 60);
        $endTime      = date('H:i:s', $endTimestamp);

        // Czy termin mieści się w godzinach pracy pracownika
        $dayOfWeek = (int)date('w', $startTimestamp);
        $stmtAvail = $pdo->prepare('
            SELECT 1 FROM employee_availability
            WHERE employee_id = ? AND day_of_week = ?
              AND start_time <= ? AND end_time >= ?
        ');
        $stmtAvail->execute([$employeeId, $dayOfWeek, $startTime, $endTime]);
        if (!$stmtAvail->fetch()) {
            $this->setFlash('Pracownik nie pracuje w wybranym terminie.');
            header('Location: /rezerwacja');
            exit;
        }

        // Sprawdzenie kolizji z inną aktywną rezerwacją (pomijamy anulowane, status_id <> 4)
        $stmtConflict = $pdo->prepare('
            SELECT COUNT(*) FROM reservations
            WHERE employee_id = ?
              AND reservation_date = ?
              AND status_id <> 4
              AND start_time < ?
              AND end_time > ?
        ');
        $stmtConflict->execute([$employeeId, $reservationDate, $endTime, $startTime]);
        if ($stmtConflict->fetchColumn() > 0) {
            $this->setFlash('Wybrany termin jest już zajęty.');
            header('Location: /rezerwacja');
            exit;
        }

        // Wstawianie rezerwacji do bazy
        $stmt = $pdo->prepare('
            INSERT INTO reservations 
                (user_id, employee_id, service_id, reservation_date, start_time, end_time, status_id, comment, price_at_booking, duration_at_booking, created_at)
            VALUES 
                (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ');

        $success = $stmt->execute([
            $userId,
            $employeeId,
            $serviceId,
            $reservationDate,
            $startTime,
            $endTime,
            1,
            $comment !== '' ? $comment : null,
            $priceAtBooking,
            $durationAtBooking
        ]);

        if ($success) {
            $this->setFlash('Rezerwacja została pomyślnie złożona!');
            header('Location: /moje-rezerwacje');
        } else {
            $this->setFlash('Wystąpił błąd podczas zapisywania rezerwacji.');
            header('Location: /rezerwacja');
        }
        exit;
    }

    // MALE POMOCNIKI

    private function setFlash(string $message): void
    {
        $_SESSION['flash'] = $message;
    }

    private function flash(): string
    {
        if (empty($_SESSION['flash'])) {
            return '';
        }
        $msg = htmlspecialchars($_SESSION['flash'], ENT_QUOTES, 'UTF-8');
        unset($_SESSION['flash']);
        return '<p style="color:red; font-weight:bold;">' . $msg . '</p>';
    }
}
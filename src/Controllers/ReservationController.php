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
            ' . flash() . '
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
            if ($serviceId === false || $serviceId <= 0 ||
                $employeeId === false || $employeeId <= 0 ||
                !$this->validDate($reservationDate)) {
                $slotsHtml = '<p>Wybierz prawidłową usługę, pracownika i datę.</p>';
            } else {
                $slots = $this->availableSlots($pdo, $serviceId, $employeeId, $reservationDate);
                if ($slots === []) {
                    $slotsHtml = '<p>Brak dostępnych terminów w wybranym dniu. Pracownik może nie pracować, być na urlopie lub mieć już zajęte terminy.</p>';
                } else {
                    $slotOptions = '';
                    foreach ($slots as $slot) {
                        $slotOptions .= '<option value="' . htmlspecialchars($slot) . '">' . htmlspecialchars(substr($slot, 0, 5)) . '</option>';
                    }
                    $slotsHtml = '
                        <form method="post" action="/rezerwacja">
                            ' . csrfField() . '
                            <input type="hidden" name="service_id" value="' . $serviceId . '">
                            <input type="hidden" name="employee_id" value="' . $employeeId . '">
                            <input type="hidden" name="reservation_date" value="' . htmlspecialchars($reservationDate) . '">
                            <label>Dostępna godzina rozpoczęcia<br>
                                <select name="start_time" required>' . $slotOptions . '</select>
                            </label><br><br>
                            <label>Komentarz (opcjonalnie)<br>
                                <input type="text" name="comment" maxlength="255">
                            </label><br><br>
                            <button type="submit">Zarezerwuj</button>
                        </form>
                    ';
                }
            }
        }

        $content = '
            <div class="auth-wrapper">
            <div>
            <h1>Złóż Rezerwację</h1>
            ' . flash() . '
            <form method="get" action="/rezerwacja">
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
                    <input type="date" name="reservation_date" min="' . date('Y-m-d') . '" value="' . htmlspecialchars($reservationDate) . '" required>
                </label><br><br>

                <button type="submit">Pokaż dostępne godziny</button>
            </form>
            ' . $slotsHtml . '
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
        $serviceId = filter_var($_POST['service_id'] ?? 0, FILTER_VALIDATE_INT);
        $employeeId = filter_var($_POST['employee_id'] ?? 0, FILTER_VALIDATE_INT);
        $reservationDate = $_POST['reservation_date'] ?? '';
        $startTime = $_POST['start_time'] ?? '';
        $comment = $_POST['comment'] ?? '';

        // Walidacja po stronie serwera
        if ($serviceId === false || $serviceId <= 0 ||
            $employeeId === false || $employeeId <= 0 ||
            !is_string($reservationDate) || !$this->validDate($reservationDate) ||
            !is_string($startTime) || !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/', $startTime) ||
            !is_string($comment) || mb_strlen($comment) > 255) {
            setFlash('Wypełnij wszystkie wymagane pola.');
            header('Location: /rezerwacja');
            exit;
        }
        $reservationDate = trim($reservationDate);
        $startTime = trim($startTime);
        $comment = trim($comment);

        // Blokada rezerwacji w przeszłości
        $startTimestamp = strtotime($reservationDate . ' ' . $startTime);
        if ($startTimestamp === false || $startTimestamp < time()) {
            setFlash('Nie można zarezerwować terminu w przeszłości.');
            header('Location: /rezerwacja');
            exit;
        }

        $pdo = Database::get();

        // Pobieranie ceny i trwania usługi (zeby zapisac cenę z momentu rezerwacji)
        $stmtService = $pdo->prepare('SELECT price, duration FROM services WHERE id = ? AND active = 1 LIMIT 1');
        $stmtService->execute([$serviceId]);
        $service = $stmtService->fetch(PDO::FETCH_ASSOC);

        if (!$service) {
            setFlash('Wybrana usługa nie istnieje lub jest nieaktywna.');
            header('Location: /rezerwacja');
            exit;
        }

        // Czy pracownik faktycznie wykonuje wybraną usługę
        $stmtCheck = $pdo->prepare('
            SELECT 1
            FROM employee_services es
            JOIN employees e ON e.id = es.employee_id
            JOIN users u ON u.id = e.user_id
            WHERE es.employee_id = ? AND es.service_id = ?
              AND e.active = 1 AND u.active = 1
        ');
        $stmtCheck->execute([$employeeId, $serviceId]);
        if (!$stmtCheck->fetch()) {
            setFlash('Wybrany pracownik nie wykonuje tej usługi lub jest nieaktywny.');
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
            setFlash('Pracownik nie pracuje w wybranym terminie.');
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
            setFlash('Wybrany termin jest już zajęty.');
            header('Location: /rezerwacja');
            exit;
        }

        $stmtTimeOff = $pdo->prepare('
            SELECT 1 FROM employee_time_off
            WHERE employee_id = ? AND date_from <= ? AND date_to >= ?
            LIMIT 1
        ');
        $stmtTimeOff->execute([$employeeId, $reservationDate, $reservationDate]);
        if ($stmtTimeOff->fetchColumn()) {
            setFlash('Pracownik jest niedostępny w tym dniu.');
            header('Location: /rezerwacja?' . http_build_query([
                'service_id' => $serviceId,
                'employee_id' => $employeeId,
                'reservation_date' => $reservationDate,
            ]));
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
            setFlash('Rezerwacja została pomyślnie złożona!', 'success');
            header('Location: /moje-rezerwacje');
        } else {
            setFlash('Wystąpił błąd podczas zapisywania rezerwacji.');
            header('Location: /rezerwacja');
        }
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
            SELECT start_time, end_time
            FROM reservations
            WHERE employee_id = ? AND reservation_date = ? AND status_id <> 4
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
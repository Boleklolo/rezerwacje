<?php
// ./src/Controllers/AdminController.php

namespace App\Controllers;

use App\Core\Database;
use PDO;

class AdminController
{
    public function __construct()
    {
        requireRole('admin');
    }

    // =====================================================================
    // DASHBOARD
    // =====================================================================

    public function dashboard(): void
    {
        $pdo = Database::get();

        $clients   = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'client'")->fetchColumn();
        $employees = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'employee'")->fetchColumn();
        $services  = $pdo->query("SELECT COUNT(*) FROM services WHERE active = 1")->fetchColumn();
        $totalRes  = $pdo->query("SELECT COUNT(*) FROM reservations")->fetchColumn();
        $todayRes  = $pdo->query("SELECT COUNT(*) FROM reservations WHERE reservation_date = CURDATE()")->fetchColumn();

        $content = '
            <h1>Panel administratora</h1>
            ' . flash() . '
            <div class="admin-stats">
                <div class="card"><h2>' . $clients . '</h2><p class="text-muted">Klienci</p></div>
                <div class="card"><h2>' . $employees . '</h2><p class="text-muted">Pracownicy</p></div>
                <div class="card"><h2>' . $services . '</h2><p class="text-muted">Aktywne usługi</p></div>
                <div class="card"><h2>' . $totalRes . '</h2><p class="text-muted">Wszystkie rezerwacje</p></div>
                <div class="card"><h2>' . $todayRes . '</h2><p class="text-muted">Rezerwacje na dziś</p></div>
            </div>
            <div class="admin-nav">
                <a class="btn" href="/admin/kategorie">Kategorie</a>
                <a class="btn" href="/admin/uslugi">Usługi</a>
                <a class="btn" href="/admin/pracownicy">Pracownicy</a>
                <a class="btn" href="/admin/rezerwacje">Rezerwacje</a>
                <a class="btn" href="/admin/uzytkownicy">Użytkownicy</a>
            </div>
        ';
        view('Panel administratora', $content);
    }

    // =====================================================================
    // KATEGORIE
    // =====================================================================

    public function categories(): void
    {
        $pdo = Database::get();
        $rows = $pdo->query('SELECT * FROM service_categories ORDER BY name')->fetchAll(PDO::FETCH_ASSOC);

        $editId = (int)($_GET['edit'] ?? 0);
        $editRow = null;
        if ($editId > 0) {
            foreach ($rows as $r) {
                if ((int)$r['id'] === $editId) { $editRow = $r; break; }
            }
        }

        $rowsHtml = '';
        foreach ($rows as $r) {
            $rowsHtml .= '<tr>
                <td>' . htmlspecialchars($r['name']) . '</td>
                <td>' . htmlspecialchars($r['description'] ?? '') . '</td>
                <td>
                    <a class="btn secondary" href="/admin/kategorie?edit=' . (int)$r['id'] . '">Edytuj</a>
                    <form method="post" action="/admin/kategorie/usun" style="display:inline" onsubmit="return confirm(\'Usunąć kategorię ' . htmlspecialchars(addslashes($r['name'])) . '?\');">
                        ' . csrfField() . '
                        <input type="hidden" name="id" value="' . (int)$r['id'] . '">
                        <button type="submit" class="danger">Usuń</button>
                    </form>
                </td>
            </tr>';
        }

        $content = '
            <h1>Kategorie usług</h1>
            ' . flash() . '
            <div class="card">
                <h2>' . ($editRow ? 'Edytuj kategorię' : 'Nowa kategoria') . '</h2>
                <form method="post" action="/admin/kategorie/zapisz">
                    ' . csrfField() . '
                    <input type="hidden" name="id" value="' . ($editRow ? (int)$editRow['id'] : '') . '">
                    <label>Nazwa<br><input type="text" name="name" value="' . htmlspecialchars($editRow['name'] ?? '') . '" required></label>
                    <label>Opis<br><textarea name="description">' . htmlspecialchars($editRow['description'] ?? '') . '</textarea></label>
                    <button type="submit">' . ($editRow ? 'Zapisz zmiany' : 'Dodaj kategorię') . '</button>
                    ' . ($editRow ? '<a class="btn secondary" href="/admin/kategorie">Anuluj</a>' : '') . '
                </form>
            </div>
            <table>
                <tr><th>Nazwa</th><th>Opis</th><th>Akcje</th></tr>
                ' . ($rowsHtml !== '' ? $rowsHtml : '<tr><td colspan="3">Brak kategorii.</td></tr>') . '
            </table>
            <p class="mt-2"><a href="/admin">Powrót do panelu</a></p>
        ';
        view('Kategorie', $content);
    }

    public function categoryStore(): void
    {
        validateCsrf();
        $id          = (int)($_POST['id'] ?? 0);
        $name        = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? '');

        if ($name === '') {
            setFlash('Nazwa kategorii jest wymagana.');
            header('Location: /admin/kategorie');
            exit;
        }

        $pdo = Database::get();
        if ($id > 0) {
            $stmt = $pdo->prepare('UPDATE service_categories SET name = ?, description = ? WHERE id = ?');
            $stmt->execute([$name, $description !== '' ? $description : null, $id]);
            $this->log('update_category', 'service_categories', $id);
            setFlash('Kategoria zaktualizowana.', 'success');
        } else {
            $stmt = $pdo->prepare('INSERT INTO service_categories (name, description) VALUES (?, ?)');
            $stmt->execute([$name, $description !== '' ? $description : null]);
            $this->log('create_category', 'service_categories', (int)$pdo->lastInsertId());
            setFlash('Kategoria dodana.', 'success');
        }
        header('Location: /admin/kategorie');
        exit;
    }

    public function categoryDelete(): void
    {
        validateCsrf();
        $id = (int)($_POST['id'] ?? 0);
        $pdo = Database::get();

        try {
            $stmt = $pdo->prepare('DELETE FROM service_categories WHERE id = ?');
            $stmt->execute([$id]);
            $this->log('delete_category', 'service_categories', $id);
            setFlash('Kategoria usunięta.', 'success');
        } catch (\PDOException $e) {
            setFlash('Nie można usunąć kategorii, która ma przypisane usługi. Zdezaktywuj usługi albo zmień ich kategorię.');
        }
        header('Location: /admin/kategorie');
        exit;
    }

    // =====================================================================
    // USLUGI
    // =====================================================================

    public function services(): void
    {
        $pdo = Database::get();
        $services = $pdo->query('
            SELECT s.*, c.name AS category_name
            FROM services s
            JOIN service_categories c ON s.category_id = c.id
            ORDER BY c.name, s.name
        ')->fetchAll(PDO::FETCH_ASSOC);

        $categories = $pdo->query('SELECT id, name FROM service_categories ORDER BY name')->fetchAll(PDO::FETCH_ASSOC);

        $editId = (int)($_GET['edit'] ?? 0);
        $editRow = null;
        if ($editId > 0) {
            foreach ($services as $s) {
                if ((int)$s['id'] === $editId) { $editRow = $s; break; }
            }
        }

        $categoryOptions = '';
        foreach ($categories as $c) {
            $selected = ($editRow && (int)$editRow['category_id'] === (int)$c['id']) ? ' selected' : '';
            $categoryOptions .= '<option value="' . (int)$c['id'] . '"' . $selected . '>' . htmlspecialchars($c['name']) . '</option>';
        }

        $rowsHtml = '';
        foreach ($services as $s) {
            $statusLabel = (int)$s['active'] ? '<span class="success" style="padding:0.2rem 0.6rem">aktywna</span>' : '<span class="error" style="padding:0.2rem 0.6rem">nieaktywna</span>';
            $rowsHtml .= '<tr>
                <td>' . htmlspecialchars($s['name']) . '</td>
                <td>' . htmlspecialchars($s['category_name']) . '</td>
                <td>' . (int)$s['duration'] . ' min</td>
                <td>' . number_format((float)$s['price'], 2) . ' zł</td>
                <td>' . $statusLabel . '</td>
                <td>
                    <a class="btn secondary" href="/admin/uslugi?edit=' . (int)$s['id'] . '">Edytuj</a>
                    <form method="post" action="/admin/uslugi/przelacz" style="display:inline">
                        ' . csrfField() . '
                        <input type="hidden" name="id" value="' . (int)$s['id'] . '">
                        <button type="submit" class="secondary">' . ((int)$s['active'] ? 'Dezaktywuj' : 'Aktywuj') . '</button>
                    </form>
                </td>
            </tr>';
        }

        $content = '
            <h1>Usługi</h1>
            ' . flash() . '
            <div class="card">
                <h2>' . ($editRow ? 'Edytuj usługę' : 'Nowa usługa') . '</h2>
                <form method="post" action="/admin/uslugi/zapisz">
                    ' . csrfField() . '
                    <input type="hidden" name="id" value="' . ($editRow ? (int)$editRow['id'] : '') . '">
                    <label>Nazwa<br><input type="text" name="name" value="' . htmlspecialchars($editRow['name'] ?? '') . '" required></label>
                    <label>Opis<br><textarea name="description">' . htmlspecialchars($editRow['description'] ?? '') . '</textarea></label>
                    <label>Kategoria<br><select name="category_id" required>' . $categoryOptions . '</select></label>
                    <label>Czas trwania (min)<br><input type="number" name="duration" min="1" value="' . htmlspecialchars((string)($editRow['duration'] ?? '')) . '" required></label>
                    <label>Cena (zł)<br><input type="number" name="price" step="0.01" min="0" value="' . htmlspecialchars((string)($editRow['price'] ?? '')) . '" required></label>
                    <button type="submit">' . ($editRow ? 'Zapisz zmiany' : 'Dodaj usługę') . '</button>
                    ' . ($editRow ? '<a class="btn secondary" href="/admin/uslugi">Anuluj</a>' : '') . '
                </form>
            </div>
            <table>
                <tr><th>Nazwa</th><th>Kategoria</th><th>Czas</th><th>Cena</th><th>Status</th><th>Akcje</th></tr>
                ' . ($rowsHtml !== '' ? $rowsHtml : '<tr><td colspan="6">Brak usług.</td></tr>') . '
            </table>
            <p class="mt-2"><a href="/admin">Powrót do panelu</a></p>
        ';
        view('Usługi', $content);
    }

    public function serviceStore(): void
    {
        validateCsrf();
        $id          = (int)($_POST['id'] ?? 0);
        $categoryId  = (int)($_POST['category_id'] ?? 0);
        $name        = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $duration    = (int)($_POST['duration'] ?? 0);
        $price       = (float)($_POST['price'] ?? 0);

        if ($name === '' || $categoryId <= 0 || $duration <= 0 || $price < 0) {
            setFlash('Wypełnij poprawnie wszystkie pola usługi.');
            header('Location: /admin/uslugi');
            exit;
        }

        $pdo = Database::get();
        if ($id > 0) {
            $stmt = $pdo->prepare('UPDATE services SET category_id=?, name=?, description=?, duration=?, price=? WHERE id=?');
            $stmt->execute([$categoryId, $name, $description !== '' ? $description : null, $duration, $price, $id]);
            $this->log('update_service', 'services', $id);
            setFlash('Usługa zaktualizowana.', 'success');
        } else {
            $stmt = $pdo->prepare('INSERT INTO services (category_id, name, description, duration, price, active) VALUES (?, ?, ?, ?, ?, 1)');
            $stmt->execute([$categoryId, $name, $description !== '' ? $description : null, $duration, $price]);
            $this->log('create_service', 'services', (int)$pdo->lastInsertId());
            setFlash('Usługa dodana.', 'success');
        }
        header('Location: /admin/uslugi');
        exit;
    }

    public function serviceToggle(): void
    {
        validateCsrf();
        $id = (int)($_POST['id'] ?? 0);
        $pdo = Database::get();
        $stmt = $pdo->prepare('UPDATE services SET active = NOT active WHERE id = ?');
        $stmt->execute([$id]);
        $this->log('toggle_service', 'services', $id);
        setFlash('Status usługi zmieniony.', 'success');
        header('Location: /admin/uslugi');
        exit;
    }

    // =====================================================================
    // PRACOWNICY
    // =====================================================================

    private const DAYS = [0 => 'Niedziela', 1 => 'Poniedziałek', 2 => 'Wtorek', 3 => 'Środa', 4 => 'Czwartek', 5 => 'Piątek', 6 => 'Sobota'];

    public function employees(): void
    {
        $pdo = Database::get();
        $employees = $pdo->query('
            SELECT e.id, e.description, e.active, u.name, u.surname, u.email
            FROM employees e
            JOIN users u ON e.user_id = u.id
            ORDER BY u.surname
        ')->fetchAll(PDO::FETCH_ASSOC);

        $detailId = (int)($_GET['id'] ?? 0);

        if ($detailId > 0) {
            $this->employeeDetail($detailId, $employees);
            return;
        }

        $rowsHtml = '';
        foreach ($employees as $e) {
            $statusLabel = (int)$e['active'] ? '<span class="success" style="padding:0.2rem 0.6rem">aktywny</span>' : '<span class="error" style="padding:0.2rem 0.6rem">nieaktywny</span>';
            $rowsHtml .= '<tr>
                <td>' . htmlspecialchars($e['name'] . ' ' . $e['surname']) . '</td>
                <td>' . htmlspecialchars($e['email']) . '</td>
                <td>' . $statusLabel . '</td>
                <td><a class="btn secondary" href="/admin/pracownicy?id=' . (int)$e['id'] . '">Szczegóły</a></td>
            </tr>';
        }

        $content = '
            <h1>Pracownicy</h1>
            ' . flash() . '
            <table>
                <tr><th>Imię i nazwisko</th><th>E-mail</th><th>Status</th><th>Akcje</th></tr>
                ' . ($rowsHtml !== '' ? $rowsHtml : '<tr><td colspan="4">Brak pracowników.</td></tr>') . '
            </table>
            <p class="mt-2"><a href="/admin">Powrót do panelu</a></p>
        ';
        view('Pracownicy', $content);
    }

    private function employeeDetail(int $employeeId, array $employees): void
    {
        $employee = null;
        foreach ($employees as $e) {
            if ((int)$e['id'] === $employeeId) { $employee = $e; break; }
        }
        if (!$employee) {
            setFlash('Nie znaleziono pracownika.');
            header('Location: /admin/pracownicy');
            exit;
        }

        $pdo = Database::get();

        $allServices = $pdo->query('SELECT id, name FROM services WHERE active = 1 ORDER BY name')->fetchAll(PDO::FETCH_ASSOC);
        $assignedStmt = $pdo->prepare('SELECT service_id FROM employee_services WHERE employee_id = ?');
        $assignedStmt->execute([$employeeId]);
        $assignedIds = array_column($assignedStmt->fetchAll(PDO::FETCH_ASSOC), 'service_id');

        $servicesHtml = '';
        foreach ($allServices as $s) {
            $checked = in_array((int)$s['id'], array_map('intval', $assignedIds), true) ? ' checked' : '';
            $servicesHtml .= '<label style="display:block;font-weight:400">
                <input type="checkbox" name="service_ids[]" value="' . (int)$s['id'] . '"' . $checked . ' style="width:auto;display:inline;margin-right:0.5rem">
                ' . htmlspecialchars($s['name']) . '
            </label>';
        }

        $availStmt = $pdo->prepare('SELECT * FROM employee_availability WHERE employee_id = ? ORDER BY day_of_week, start_time');
        $availStmt->execute([$employeeId]);
        $availRows = $availStmt->fetchAll(PDO::FETCH_ASSOC);

        $availHtml = '';
        foreach ($availRows as $a) {
            $availHtml .= '<tr>
                <td>' . self::DAYS[(int)$a['day_of_week']] . '</td>
                <td>' . substr($a['start_time'], 0, 5) . ' - ' . substr($a['end_time'], 0, 5) . '</td>
                <td>
                    <form method="post" action="/admin/pracownicy/dostepnosc/usun" style="display:inline">
                        ' . csrfField() . '
                        <input type="hidden" name="id" value="' . (int)$a['id'] . '">
                        <input type="hidden" name="employee_id" value="' . $employeeId . '">
                        <button type="submit" class="danger">Usuń</button>
                    </form>
                </td>
            </tr>';
        }

        $dayOptions = '';
        foreach (self::DAYS as $num => $label) {
            $dayOptions .= '<option value="' . $num . '">' . $label . '</option>';
        }

        $timeOffStmt = $pdo->prepare('SELECT * FROM employee_time_off WHERE employee_id = ? ORDER BY date_from DESC');
        $timeOffStmt->execute([$employeeId]);
        $timeOffRows = $timeOffStmt->fetchAll(PDO::FETCH_ASSOC);

        $timeOffHtml = '';
        foreach ($timeOffRows as $t) {
            $timeOffHtml .= '<tr>
                <td>' . $t['date_from'] . ' - ' . $t['date_to'] . '</td>
                <td>' . htmlspecialchars($t['reason'] ?? '') . '</td>
                <td>
                    <form method="post" action="/admin/pracownicy/urlop/usun" style="display:inline">
                        ' . csrfField() . '
                        <input type="hidden" name="id" value="' . (int)$t['id'] . '">
                        <input type="hidden" name="employee_id" value="' . $employeeId . '">
                        <button type="submit" class="danger">Usuń</button>
                    </form>
                </td>
            </tr>';
        }

        $content = '
            <h1>' . htmlspecialchars($employee['name'] . ' ' . $employee['surname']) . '</h1>
            ' . flash() . '

            <div class="card">
                <h2>Dane pracownika</h2>
                <form method="post" action="/admin/pracownicy/zapisz">
                    ' . csrfField() . '
                    <input type="hidden" name="id" value="' . $employeeId . '">
                    <label>Opis / specjalizacja<br><textarea name="description">' . htmlspecialchars($employee['description'] ?? '') . '</textarea></label>
                    <label><input type="checkbox" name="active" value="1"' . ((int)$employee['active'] ? ' checked' : '') . ' style="width:auto;display:inline;margin-right:0.5rem">Aktywny</label><br><br>
                    <button type="submit">Zapisz</button>
                </form>
            </div>

            <div class="card">
                <h2>Przypisane usługi</h2>
                <form method="post" action="/admin/pracownicy/uslugi">
                    ' . csrfField() . '
                    <input type="hidden" name="employee_id" value="' . $employeeId . '">
                    ' . ($servicesHtml !== '' ? $servicesHtml : '<p class="text-muted">Brak aktywnych usług w systemie.</p>') . '
                    <br><button type="submit">Zapisz usługi</button>
                </form>
            </div>

            <div class="card">
                <h2>Dostępność (godziny pracy)</h2>
                <table>
                    <tr><th>Dzień</th><th>Godziny</th><th></th></tr>
                    ' . ($availHtml !== '' ? $availHtml : '<tr><td colspan="3">Brak ustawionej dostępności.</td></tr>') . '
                </table>
                <form method="post" action="/admin/pracownicy/dostepnosc/dodaj" class="mt-2">
                    ' . csrfField() . '
                    <input type="hidden" name="employee_id" value="' . $employeeId . '">
                    <label>Dzień tygodnia<br><select name="day_of_week">' . $dayOptions . '</select></label>
                    <label>Godzina od<br><input type="time" name="start_time" required></label>
                    <label>Godzina do<br><input type="time" name="end_time" required></label>
                    <button type="submit">Dodaj dostępność</button>
                </form>
            </div>

            <div class="card">
                <h2>Urlopy / dni wolne</h2>
                <table>
                    <tr><th>Zakres dat</th><th>Powód</th><th></th></tr>
                    ' . ($timeOffHtml !== '' ? $timeOffHtml : '<tr><td colspan="3">Brak zgłoszonych urlopów.</td></tr>') . '
                </table>
                <form method="post" action="/admin/pracownicy/urlop/dodaj" class="mt-2">
                    ' . csrfField() . '
                    <input type="hidden" name="employee_id" value="' . $employeeId . '">
                    <label>Data od<br><input type="date" name="date_from" required></label>
                    <label>Data do<br><input type="date" name="date_to" required></label>
                    <label>Powód<br><input type="text" name="reason"></label>
                    <button type="submit">Dodaj urlop</button>
                </form>
            </div>

            <p><a href="/admin/pracownicy">Powrót do listy pracowników</a></p>
        ';
        view('Pracownik', $content);
    }

    public function employeeStore(): void
    {
        validateCsrf();
        $id          = (int)($_POST['id'] ?? 0);
        $description = trim($_POST['description'] ?? '');
        $active      = isset($_POST['active']) ? 1 : 0;

        $pdo = Database::get();
        $stmt = $pdo->prepare('UPDATE employees SET description = ?, active = ? WHERE id = ?');
        $stmt->execute([$description !== '' ? $description : null, $active, $id]);
        $this->log('update_employee', 'employees', $id);

        setFlash('Dane pracownika zaktualizowane.', 'success');
        header('Location: /admin/pracownicy?id=' . $id);
        exit;
    }

    public function employeeServicesUpdate(): void
    {
        validateCsrf();
        $employeeId = (int)($_POST['employee_id'] ?? 0);
        $serviceIds = array_map('intval', $_POST['service_ids'] ?? []);

        $pdo = Database::get();
        $pdo->beginTransaction();
        $del = $pdo->prepare('DELETE FROM employee_services WHERE employee_id = ?');
        $del->execute([$employeeId]);

        $ins = $pdo->prepare('INSERT INTO employee_services (employee_id, service_id) VALUES (?, ?)');
        foreach ($serviceIds as $sid) {
            if ($sid > 0) {
                $ins->execute([$employeeId, $sid]);
            }
        }
        $pdo->commit();

        $this->log('update_employee_services', 'employee_services', $employeeId);
        setFlash('Przypisane usługi zaktualizowane.', 'success');
        header('Location: /admin/pracownicy?id=' . $employeeId);
        exit;
    }

    public function availabilityStore(): void
    {
        validateCsrf();
        $employeeId = (int)($_POST['employee_id'] ?? 0);
        $dayOfWeek  = (int)($_POST['day_of_week'] ?? 0);
        $startTime  = $_POST['start_time'] ?? '';
        $endTime    = $_POST['end_time'] ?? '';

        if ($startTime === '' || $endTime === '' || $startTime >= $endTime) {
            setFlash('Nieprawidłowy zakres godzin.');
            header('Location: /admin/pracownicy?id=' . $employeeId);
            exit;
        }

        $pdo = Database::get();
        $stmt = $pdo->prepare('INSERT INTO employee_availability (employee_id, day_of_week, start_time, end_time) VALUES (?, ?, ?, ?)');
        $stmt->execute([$employeeId, $dayOfWeek, $startTime, $endTime]);
        $this->log('add_availability', 'employee_availability', (int)$pdo->lastInsertId());

        setFlash('Dostępność dodana.', 'success');
        header('Location: /admin/pracownicy?id=' . $employeeId);
        exit;
    }

    public function availabilityDelete(): void
    {
        validateCsrf();
        $id         = (int)($_POST['id'] ?? 0);
        $employeeId = (int)($_POST['employee_id'] ?? 0);

        $pdo = Database::get();
        $stmt = $pdo->prepare('DELETE FROM employee_availability WHERE id = ?');
        $stmt->execute([$id]);
        $this->log('delete_availability', 'employee_availability', $id);

        setFlash('Dostępność usunięta.', 'success');
        header('Location: /admin/pracownicy?id=' . $employeeId);
        exit;
    }

    public function timeOffStore(): void
    {
        validateCsrf();
        $employeeId = (int)($_POST['employee_id'] ?? 0);
        $dateFrom   = $_POST['date_from'] ?? '';
        $dateTo     = $_POST['date_to'] ?? '';
        $reason     = trim($_POST['reason'] ?? '');

        if ($dateFrom === '' || $dateTo === '' || $dateFrom > $dateTo) {
            setFlash('Nieprawidłowy zakres dat urlopu.');
            header('Location: /admin/pracownicy?id=' . $employeeId);
            exit;
        }

        $pdo = Database::get();
        $stmt = $pdo->prepare('INSERT INTO employee_time_off (employee_id, date_from, date_to, reason) VALUES (?, ?, ?, ?)');
        $stmt->execute([$employeeId, $dateFrom, $dateTo, $reason !== '' ? $reason : null]);
        $this->log('add_time_off', 'employee_time_off', (int)$pdo->lastInsertId());

        setFlash('Urlop dodany.', 'success');
        header('Location: /admin/pracownicy?id=' . $employeeId);
        exit;
    }

    public function timeOffDelete(): void
    {
        validateCsrf();
        $id         = (int)($_POST['id'] ?? 0);
        $employeeId = (int)($_POST['employee_id'] ?? 0);

        $pdo = Database::get();
        $stmt = $pdo->prepare('DELETE FROM employee_time_off WHERE id = ?');
        $stmt->execute([$id]);
        $this->log('delete_time_off', 'employee_time_off', $id);

        setFlash('Urlop usunięty.', 'success');
        header('Location: /admin/pracownicy?id=' . $employeeId);
        exit;
    }

    // =====================================================================
    // REZERWACJE
    // =====================================================================

    public function reservations(): void
    {
        $pdo = Database::get();

        $filterDate     = trim($_GET['date'] ?? '');
        $filterStatus   = (int)($_GET['status_id'] ?? 0);
        $filterEmployee = (int)($_GET['employee_id'] ?? 0);

        $sql = '
            SELECT r.id, r.reservation_date, r.start_time, r.end_time, r.price_at_booking,
                   rs.id AS status_id, rs.label AS status_label,
                   s.name AS service_name,
                   cu.name AS client_name, cu.surname AS client_surname,
                   eu.name AS employee_name, eu.surname AS employee_surname
            FROM reservations r
            JOIN reservation_statuses rs ON r.status_id = rs.id
            JOIN services s ON r.service_id = s.id
            JOIN users cu ON r.user_id = cu.id
            JOIN employees e ON r.employee_id = e.id
            JOIN users eu ON e.user_id = eu.id
            WHERE 1=1
        ';
        $params = [];

        if ($filterDate !== '') {
            $sql .= ' AND r.reservation_date = ?';
            $params[] = $filterDate;
        }
        if ($filterStatus > 0) {
            $sql .= ' AND rs.id = ?';
            $params[] = $filterStatus;
        }
        if ($filterEmployee > 0) {
            $sql .= ' AND r.employee_id = ?';
            $params[] = $filterEmployee;
        }
        $sql .= ' ORDER BY r.reservation_date DESC, r.start_time DESC LIMIT 100';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $reservations = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $statuses = $pdo->query('SELECT * FROM reservation_statuses ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        $employeesList = $pdo->query('
            SELECT e.id, u.name, u.surname FROM employees e JOIN users u ON e.user_id = u.id ORDER BY u.surname
        ')->fetchAll(PDO::FETCH_ASSOC);

        $statusOptionsFilter = '<option value="0">-- Wszystkie --</option>';
        foreach ($statuses as $s) {
            $sel = $filterStatus === (int)$s['id'] ? ' selected' : '';
            $statusOptionsFilter .= '<option value="' . (int)$s['id'] . '"' . $sel . '>' . htmlspecialchars($s['label']) . '</option>';
        }

        $employeeOptionsFilter = '<option value="0">-- Wszyscy --</option>';
        foreach ($employeesList as $e) {
            $sel = $filterEmployee === (int)$e['id'] ? ' selected' : '';
            $employeeOptionsFilter .= '<option value="' . (int)$e['id'] . '"' . $sel . '>' . htmlspecialchars($e['name'] . ' ' . $e['surname']) . '</option>';
        }

        $rowsHtml = '';
        foreach ($reservations as $r) {
            $statusOptions = '';
            foreach ($statuses as $s) {
                $sel = (int)$r['status_id'] === (int)$s['id'] ? ' selected' : '';
                $statusOptions .= '<option value="' . (int)$s['id'] . '"' . $sel . '>' . htmlspecialchars($s['label']) . '</option>';
            }

            $rowsHtml .= '<tr>
                <td>' . $r['reservation_date'] . '<br>' . substr($r['start_time'], 0, 5) . '-' . substr($r['end_time'], 0, 5) . '</td>
                <td>' . htmlspecialchars($r['client_name'] . ' ' . $r['client_surname']) . '</td>
                <td>' . htmlspecialchars($r['employee_name'] . ' ' . $r['employee_surname']) . '</td>
                <td>' . htmlspecialchars($r['service_name']) . '</td>
                <td>' . number_format((float)$r['price_at_booking'], 2) . ' zł</td>
                <td>
                    <form method="post" action="/admin/rezerwacje/status" style="display:flex;gap:0.4rem;align-items:center">
                        ' . csrfField() . '
                        <input type="hidden" name="id" value="' . (int)$r['id'] . '">
                        <select name="status_id" style="margin-bottom:0;width:auto">' . $statusOptions . '</select>
                        <button type="submit" class="secondary">Zapisz</button>
                    </form>
                </td>
            </tr>';
        }

        $content = '
            <h1>Rezerwacje</h1>
            ' . flash() . '
            <div class="card">
                <form method="get" action="/admin/rezerwacje" style="display:flex;gap:1rem;flex-wrap:wrap;align-items:flex-end">
                    <label>Data<br><input type="date" name="date" value="' . htmlspecialchars($filterDate) . '"></label>
                    <label>Status<br><select name="status_id">' . $statusOptionsFilter . '</select></label>
                    <label>Pracownik<br><select name="employee_id">' . $employeeOptionsFilter . '</select></label>
                    <button type="submit">Filtruj</button>
                    <a class="btn secondary" href="/admin/rezerwacje">Wyczyść</a>
                </form>
            </div>
            <table>
                <tr><th>Termin</th><th>Klient</th><th>Pracownik</th><th>Usługa</th><th>Cena</th><th>Status</th></tr>
                ' . ($rowsHtml !== '' ? $rowsHtml : '<tr><td colspan="6">Brak rezerwacji spełniających kryteria.</td></tr>') . '
            </table>
            <p class="mt-2"><a href="/admin">Powrót do panelu</a></p>
        ';
        view('Rezerwacje', $content);
    }

    public function reservationStatus(): void
    {
        validateCsrf();
        $id          = (int)($_POST['id'] ?? 0);
        $newStatusId = (int)($_POST['status_id'] ?? 0);

        $pdo = Database::get();
        $stmt = $pdo->prepare('SELECT status_id FROM reservations WHERE id = ?');
        $stmt->execute([$id]);
        $oldStatusId = $stmt->fetchColumn();

        if ($oldStatusId === false) {
            setFlash('Nie znaleziono rezerwacji.');
            header('Location: /admin/rezerwacje');
            exit;
        }

        if ((int)$oldStatusId !== $newStatusId) {
            $pdo->beginTransaction();

            $upd = $pdo->prepare('UPDATE reservations SET status_id = ? WHERE id = ?');
            $upd->execute([$newStatusId, $id]);

            $adminId = (int)$_SESSION['user']['id'];
            $hist = $pdo->prepare('INSERT INTO reservation_status_history (reservation_id, old_status_id, new_status_id, changed_by) VALUES (?, ?, ?, ?)');
            $hist->execute([$id, $oldStatusId, $newStatusId, $adminId]);

            $pdo->commit();

            $this->log('change_reservation_status', 'reservations', $id);
            setFlash('Status rezerwacji zaktualizowany.', 'success');
        }

        header('Location: /admin/rezerwacje');
        exit;
    }

    // =====================================================================
    // UZYTKOWNICY
    // =====================================================================

    public function users(): void
    {
        $pdo = Database::get();
        $users = $pdo->query('SELECT id, name, surname, email, role, active FROM users ORDER BY role, surname')->fetchAll(PDO::FETCH_ASSOC);

        $rowsHtml = '';
        foreach ($users as $u) {
            $statusLabel = (int)$u['active'] ? '<span class="success" style="padding:0.2rem 0.6rem">aktywny</span>' : '<span class="error" style="padding:0.2rem 0.6rem">nieaktywny</span>';
            $rowsHtml .= '<tr>
                <td>' . htmlspecialchars($u['name'] . ' ' . $u['surname']) . '</td>
                <td>' . htmlspecialchars($u['email']) . '</td>
                <td>' . htmlspecialchars($u['role']) . '</td>
                <td>' . $statusLabel . '</td>
                <td>
                    <form method="post" action="/admin/uzytkownicy/aktywnosc" style="display:inline">
                        ' . csrfField() . '
                        <input type="hidden" name="id" value="' . (int)$u['id'] . '">
                        <button type="submit" class="secondary">' . ((int)$u['active'] ? 'Dezaktywuj' : 'Aktywuj') . '</button>
                    </form>
                </td>
            </tr>';
        }

        $content = '
            <h1>Użytkownicy</h1>
            ' . flash() . '
            <table>
                <tr><th>Imię i nazwisko</th><th>E-mail</th><th>Rola</th><th>Status</th><th>Akcje</th></tr>
                ' . ($rowsHtml !== '' ? $rowsHtml : '<tr><td colspan="5">Brak użytkowników.</td></tr>') . '
            </table>
            <p class="mt-2"><a href="/admin">Powrót do panelu</a></p>
        ';
        view('Użytkownicy', $content);
    }

    public function userToggle(): void
    {
        validateCsrf();
        $id = (int)($_POST['id'] ?? 0);

        $adminId = (int)$_SESSION['user']['id'];
        if ($id === $adminId) {
            setFlash('Nie możesz dezaktywować własnego konta.');
            header('Location: /admin/uzytkownicy');
            exit;
        }

        $pdo = Database::get();
        $stmt = $pdo->prepare('UPDATE users SET active = NOT active WHERE id = ?');
        $stmt->execute([$id]);
        $this->log('toggle_user', 'users', $id);

        setFlash('Status użytkownika zmieniony.', 'success');
        header('Location: /admin/uzytkownicy');
        exit;
    }

    // =====================================================================
    // POMOCNICZE
    // =====================================================================

    private function log(string $action, string $table, ?int $targetId): void
    {
        $pdo = Database::get();
        $stmt = $pdo->prepare('INSERT INTO admin_logs (admin_id, action, target_table, target_id) VALUES (?, ?, ?, ?)');
        $stmt->execute([(int)$_SESSION['user']['id'], $action, $table, $targetId]);
    }
}

<?php
// ./src/Controllers/AdminController.php

namespace App\Controllers;

use App\Core\Database;
use PDO;

class AdminController
{
    public function __construct()
    {
        if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'admin') {
            setFlash('Brak uprawnień administratora.');
            header('Location: /login');
            exit;
        }
    }

    public function dashboard(): void
    {
        $pdo = Database::get();

        $clients   = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'client'")->fetchColumn();
        $employees = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'employee'")->fetchColumn();
        $services  = $pdo->query("SELECT COUNT(*) FROM services WHERE active = 1")->fetchColumn();
        $totalRes  = $pdo->query("SELECT COUNT(*) FROM reservations")->fetchColumn();
        $todayRes  = $pdo->query("SELECT COUNT(*) FROM reservations WHERE reservation_date = CURDATE()")->fetchColumn();

        $statusStats = $pdo->query('
            SELECT rs.label, COUNT(r.id) AS reservation_count
            FROM reservation_statuses rs
            LEFT JOIN reservations r ON r.status_id = rs.id
            GROUP BY rs.id, rs.label
            ORDER BY rs.id
        ')->fetchAll(PDO::FETCH_ASSOC);
        $maxStatusCount = max(array_map(
            static fn(array $status): int => (int)$status['reservation_count'],
            $statusStats
        ) ?: [0]);

        $statusStatsHtml = '';
        foreach ($statusStats as $status) {
            $count = (int)$status['reservation_count'];
            $width = $maxStatusCount > 0 ? (int)round($count / $maxStatusCount * 100) : 0;
            $label = htmlspecialchars($status['label']);
            $statusStatsHtml .= '
                <div class="admin-chart-row">
                    <div class="admin-chart-label"><span>' . $label . '</span><strong>' . $count . '</strong></div>
                    <div class="admin-chart-track" role="img" aria-label="' . $label . ': ' . $count . ' rezerwacji">
                        <span style="width: ' . $width . '%"></span>
                    </div>
                </div>
            ';
        }

        $popularServices = $pdo->query('
            SELECT s.name, COUNT(r.id) AS reservation_count
            FROM services s
            JOIN reservations r ON r.service_id = s.id
            GROUP BY s.id, s.name
            ORDER BY reservation_count DESC, s.name
            LIMIT 5
        ')->fetchAll(PDO::FETCH_ASSOC);
        $maxServiceCount = max(array_map(
            static fn(array $service): int => (int)$service['reservation_count'],
            $popularServices
        ) ?: [0]);

        $popularServicesHtml = '';
        foreach ($popularServices as $service) {
            $count = (int)$service['reservation_count'];
            $width = $maxServiceCount > 0 ? (int)round($count / $maxServiceCount * 100) : 0;
            $name = htmlspecialchars($service['name']);
            $popularServicesHtml .= '
                <div class="admin-chart-row">
                    <div class="admin-chart-label"><span>' . $name . '</span><strong>' . $count . '</strong></div>
                    <div class="admin-chart-track" role="img" aria-label="' . $name . ': ' . $count . ' rezerwacji">
                        <span style="width: ' . $width . '%"></span>
                    </div>
                </div>
            ';
        }

        $content = '
            <div class="admin-page admin-dashboard">
            <div>
            <h1>Panel administratora</h1>
            ' . flash() . '
            <div class="admin-stats">
                <div class="card"><h2>' . $clients . '</h2><p class="text-muted">Klienci</p></div>
                <div class="card"><h2>' . $employees . '</h2><p class="text-muted">Pracownicy</p></div>
                <div class="card"><h2>' . $services . '</h2><p class="text-muted">Aktywne usługi</p></div>
                <div class="card"><h2>' . $totalRes . '</h2><p class="text-muted">Wszystkie rezerwacje</p></div>
                <div class="card"><h2>' . $todayRes . '</h2><p class="text-muted">Rezerwacje na dziś</p></div>
            </div>
            <section class="admin-dashboard-charts" aria-label="Statystyki rezerwacji">
                <div class="card">
                    <h2>Rezerwacje według statusu</h2>
                    ' . ($statusStatsHtml !== '' ? $statusStatsHtml : '<p class="text-muted">Brak danych.</p>') . '
                </div>
                <div class="card">
                    <h2>Najpopularniejsze usługi</h2>
                    ' . ($popularServicesHtml !== '' ? $popularServicesHtml : '<p class="text-muted">Brak rezerwacji usług.</p>') . '
                </div>
            </section>
            <h2 class="admin-dashboard-title">Zarządzanie</h2>
            <nav class="admin-nav admin-dashboard-nav" aria-label="Zarządzanie panelem">
                <a class="btn" href="/admin/kategorie">Kategorie</a>
                <a class="btn" href="/admin/uslugi">Usługi</a>
                <a class="btn" href="/admin/pracownicy">Pracownicy</a>
                <a class="btn" href="/admin/rezerwacje">Rezerwacje</a>
                <a class="btn" href="/admin/kalendarz">Kalendarz</a>                <a class="btn" href="/admin/uzytkownicy">Użytkownicy</a>
                <a class="btn" href="/admin/urlopy">Urlopy i dni wolne</a>
                <a class="btn" href="/admin/historia">Historia zmian</a>
                <a class="btn" href="/admin/logi">Log administratora</a>
            </nav>
            </div>
            </div>
        ';
        view('Panel administratora', $content);
    }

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
                    <div class="admin-actions">
                        <a class="btn secondary" href="/admin/kategorie?edit=' . (int)$r['id'] . '">Edytuj</a>
                        <form method="post" action="/admin/kategorie/usun" class="admin-inline-form" onsubmit="return confirm(\'Usunąć kategorię ' . htmlspecialchars(addslashes($r['name'])) . '?\');">
                            ' . csrfField() . '
                            <input type="hidden" name="id" value="' . (int)$r['id'] . '">
                            <button type="submit" class="error">Usuń</button>
                        </form>
                    </div>
                </td>
            </tr>';
        }

        $content = '
            <div class="admin-page">
            <div>
            <h1>Kategorie usług</h1>
            ' . flash() . '
            <div class="card">
                <h2>' . ($editRow ? 'Edytuj kategorię' : 'Nowa kategoria') . '</h2>
                <form method="post" action="/admin/kategorie/zapisz">
                    ' . csrfField() . '
                    <input type="hidden" name="id" value="' . ($editRow ? (int)$editRow['id'] : '') . '">
                    <label>Nazwa<br><input type="text" name="name" maxlength="80" value="' . htmlspecialchars($editRow['name'] ?? '') . '" required></label>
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
            </div>
            </div>
        ';
        view('Kategorie', $content);
    }

    public function categoryStore(): void
    {
        validateCsrf();
        $id = filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT);
        $rawName = $_POST['name'] ?? '';
        $rawDescription = $_POST['description'] ?? '';
        if ($id === false || $id < 0 || !is_string($rawName) || !is_string($rawDescription)) {
            setFlash('Wypełnij poprawnie wszystkie pola kategorii.');
            header('Location: /admin/kategorie');
            exit;
        }
        $name = trim($rawName);
        $description = trim($rawDescription);

        if ($name === '' || mb_strlen($name) > 80 || strlen($description) > 65535) {
            setFlash('Nazwa kategorii jest wymagana i nie może przekraczać 80 znaków.');
            header('Location: /admin/kategorie');
            exit;
        }

        $pdo = Database::get();
        try {
            if ($id > 0) {
                $exists = $pdo->prepare('SELECT 1 FROM service_categories WHERE id = ?');
                $exists->execute([$id]);
                if (!$exists->fetchColumn()) {
                    setFlash('Nie znaleziono kategorii do edycji.');
                    header('Location: /admin/kategorie');
                    exit;
                }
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
        } catch (\PDOException $e) {
            if ((string)$e->getCode() === '23000') {
                setFlash('Kategoria o takiej nazwie już istnieje.');
            } else {
                error_log('Admin category save failed: ' . $e->getMessage());
                setFlash('Nie udało się zapisać kategorii. Spróbuj ponownie.');
            }
        }
        header('Location: /admin/kategorie');
        exit;
    }

    public function categoryDelete(): void
    {
        validateCsrf();
        $id = filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT);
        if ($id === false || $id <= 0) {
            setFlash('Nieprawidłowa kategoria.');
            header('Location: /admin/kategorie');
            exit;
        }
        $pdo = Database::get();

        try {
            $stmt = $pdo->prepare('DELETE FROM service_categories WHERE id = ?');
            $stmt->execute([$id]);
            $this->log('delete_category', 'service_categories', $id);
            setFlash('Kategoria usunięta.', 'success');
        } catch (\PDOException $e) {
            if ((string)$e->getCode() === '23000') {
                setFlash('Nie można usunąć kategorii, która ma przypisane usługi.');
            } else {
                error_log('Admin category delete failed: ' . $e->getMessage());
                setFlash('Nie udało się usunąć kategorii. Spróbuj ponownie.');
            }
        }
        header('Location: /admin/kategorie');
        exit;
    }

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
            $statusLabel = (int)$s['active'] ? '<span class="badge on">aktywna</span>' : '<span class="badge off">nieaktywna</span>';
            $rowsHtml .= '<tr>
                <td>' . htmlspecialchars($s['name']) . '</td>
                <td>' . htmlspecialchars($s['category_name']) . '</td>
                <td class="admin-number">' . (int)$s['duration'] . ' min</td>
                <td class="admin-price">' . number_format((float)$s['price'], 2, ',', ' ') . ' zł</td>
                <td>' . $statusLabel . '</td>
                <td>
                    <div class="admin-actions">
                        <a class="btn secondary" href="/admin/uslugi?edit=' . (int)$s['id'] . '">Edytuj</a>
                        <form method="post" action="/admin/uslugi/przelacz" class="admin-inline-form">
                            ' . csrfField() . '
                            <input type="hidden" name="id" value="' . (int)$s['id'] . '">
                            <button type="submit" class="secondary">' . ((int)$s['active'] ? 'Dezaktywuj' : 'Aktywuj') . '</button>
                        </form>
                        <form method="post" action="/admin/uslugi/usun" class="admin-inline-form" onsubmit="return confirm(\'Usunąć usługę? Jeśli ma rezerwacje, można ją tylko dezaktywować.\');">
                            ' . csrfField() . '
                            <input type="hidden" name="id" value="' . (int)$s['id'] . '">
                            <button type="submit" class="error">Usuń</button>
                        </form>
                    </div>
                </td>
            </tr>';
        }

        $content = '
            <div class="admin-page">
            <div>
            <h1>Usługi</h1>
            ' . flash() . '
            <div class="card">
                <h2>' . ($editRow ? 'Edytuj usługę' : 'Nowa usługa') . '</h2>
                <form method="post" action="/admin/uslugi/zapisz">
                    ' . csrfField() . '
                    <input type="hidden" name="id" value="' . ($editRow ? (int)$editRow['id'] : '') . '">
                    <label>Nazwa<br><input type="text" name="name" maxlength="120" value="' . htmlspecialchars($editRow['name'] ?? '') . '" required></label>
                    <label>Opis<br><textarea name="description">' . htmlspecialchars($editRow['description'] ?? '') . '</textarea></label>
                    <label>Kategoria<br><select name="category_id" required>' . $categoryOptions . '</select></label>
                    <label>Czas trwania (min)<br><input type="number" name="duration" min="1" max="65535" value="' . htmlspecialchars((string)($editRow['duration'] ?? '')) . '" required></label>
                    <label>Cena (zł)<br><input type="number" name="price" step="0.01" min="0" max="999999.99" value="' . htmlspecialchars((string)($editRow['price'] ?? '')) . '" required></label>
                    <button type="submit">' . ($editRow ? 'Zapisz zmiany' : 'Dodaj usługę') . '</button>
                    ' . ($editRow ? '<a class="btn secondary" href="/admin/uslugi">Anuluj</a>' : '') . '
                </form>
            </div>
            <table>
                <tr><th>Nazwa</th><th>Kategoria</th><th>Czas</th><th>Cena</th><th>Status</th><th>Akcje</th></tr>
                ' . ($rowsHtml !== '' ? $rowsHtml : '<tr><td colspan="6">Brak usług.</td></tr>') . '
            </table>
            <p class="mt-2"><a href="/admin">Powrót do panelu</a></p>
            </div>
            </div>
        ';
        view('Usługi', $content);
    }

    public function serviceStore(): void
    {
        validateCsrf();
        $id = filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT);
        $categoryId = filter_var($_POST['category_id'] ?? 0, FILTER_VALIDATE_INT);
        $duration = filter_var($_POST['duration'] ?? null, FILTER_VALIDATE_INT);
        $rawName = $_POST['name'] ?? '';
        $rawDescription = $_POST['description'] ?? '';
        $rawPrice = $_POST['price'] ?? '';
        if ($id === false || $id < 0 || $categoryId === false || !is_string($rawName) ||
            !is_string($rawDescription) || !is_string($rawPrice)) {
            setFlash('Wypełnij poprawnie wszystkie pola usługi.');
            header('Location: /admin/uslugi');
            exit;
        }
        $name = trim($rawName);
        $description = trim($rawDescription);
        $rawPrice = trim($rawPrice);
        if ($name === '' || mb_strlen($name) > 120 || strlen($description) > 65535 ||
            $categoryId <= 0 || $duration === false || $duration <= 0 || $duration > 65535 ||
            !preg_match('/^\d{1,6}(?:\.\d{1,2})?$/', $rawPrice)) {
            setFlash('Wypełnij poprawnie nazwę, kategorię, czas trwania i cenę usługi.');
            header('Location: /admin/uslugi');
            exit;
        }
        $price = (float)$rawPrice;

        $pdo = Database::get();
        $categoryExists = $pdo->prepare('SELECT 1 FROM service_categories WHERE id = ?');
        $categoryExists->execute([$categoryId]);
        if (!$categoryExists->fetchColumn()) {
            setFlash('Wybrana kategoria nie istnieje.');
            header('Location: /admin/uslugi');
            exit;
        }

        try {
            if ($id > 0) {
                $serviceExists = $pdo->prepare('SELECT 1 FROM services WHERE id = ?');
                $serviceExists->execute([$id]);
                if (!$serviceExists->fetchColumn()) {
                    setFlash('Nie znaleziono usługi do edycji.');
                    header('Location: /admin/uslugi');
                    exit;
                }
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
        } catch (\PDOException $e) {
            error_log('Admin service save failed: ' . $e->getMessage());
            setFlash('Nie udało się zapisać usługi. Sprawdź kategorię i spróbuj ponownie.');
        }
        header('Location: /admin/uslugi');
        exit;
    }

    public function serviceToggle(): void
    {
        validateCsrf();
        $id = filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT);
        if ($id === false || $id <= 0) {
            setFlash('Nieprawidłowa usługa.');
            header('Location: /admin/uslugi');
            exit;
        }
        $pdo = Database::get();
        $stmt = $pdo->prepare('UPDATE services SET active = NOT active WHERE id = ?');
        $stmt->execute([$id]);
        if ($stmt->rowCount() === 0) {
            setFlash('Nie znaleziono usługi.');
            header('Location: /admin/uslugi');
            exit;
        }
        $this->log('toggle_service', 'services', $id);
        setFlash('Status usługi zmieniony.', 'success');
        header('Location: /admin/uslugi');
        exit;
    }

    public function serviceDelete(): void
    {
        validateCsrf();
        $id = filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT);
        if ($id === false || $id <= 0) {
            setFlash('Nieprawidłowa usługa.');
            header('Location: /admin/uslugi');
            exit;
        }

        $pdo = Database::get();
        try {
            $pdo->beginTransaction();
            $exists = $pdo->prepare('SELECT 1 FROM services WHERE id = ? FOR UPDATE');
            $exists->execute([$id]);
            if (!$exists->fetchColumn()) {
                $pdo->rollBack();
                setFlash('Nie znaleziono usługi.');
                header('Location: /admin/uslugi');
                exit;
            }

            $reservations = $pdo->prepare('SELECT COUNT(*) FROM reservations WHERE service_id = ?');
            $reservations->execute([$id]);
            if ((int)$reservations->fetchColumn() > 0) {
                $pdo->rollBack();
                setFlash('Nie można usunąć usługi z rezerwacjami. Zamiast tego ją dezaktywuj.');
                header('Location: /admin/uslugi');
                exit;
            }

            $assignments = $pdo->prepare('DELETE FROM employee_services WHERE service_id = ?');
            $assignments->execute([$id]);
            $delete = $pdo->prepare('DELETE FROM services WHERE id = ?');
            $delete->execute([$id]);
            if ($delete->rowCount() !== 1) {
                throw new \RuntimeException('Service disappeared during deletion.');
            }
            $this->log('delete_service', 'services', $id);
            $pdo->commit();
        } catch (\RuntimeException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        } catch (\PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Admin service delete failed: ' . $e->getMessage());
            setFlash('Nie udało się usunąć usługi. Jeśli ma rezerwacje, można ją tylko dezaktywować.');
            header('Location: /admin/uslugi');
            exit;
        }

        setFlash('Usługa usunięta.', 'success');
        header('Location: /admin/uslugi');
        exit;
    }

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
            $statusLabel = (int)$e['active'] ? '<span class="badge on">aktywny</span>' : '<span class="badge off">nieaktywny</span>';
            $rowsHtml .= '<tr>
                <td>' . htmlspecialchars($e['name'] . ' ' . $e['surname']) . '</td>
                <td>' . htmlspecialchars($e['email']) . '</td>
                <td>' . $statusLabel . '</td>
                <td><a class="btn secondary" href="/admin/pracownicy?id=' . (int)$e['id'] . '">Szczegóły</a></td>
            </tr>';
        }

        $content = '
            <div class="admin-page">
            <div>
            <h1>Pracownicy</h1>
            ' . flash() . '
            <table>
                <tr><th>Imię i nazwisko</th><th>E-mail</th><th>Status</th><th>Akcje</th></tr>
                ' . ($rowsHtml !== '' ? $rowsHtml : '<tr><td colspan="4">Brak pracowników.</td></tr>') . '
            </table>
            <p class="mt-2"><a href="/admin">Powrót do panelu</a></p>
            </div>
            </div>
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
            $servicesHtml .= '<label class="admin-checkbox-label">
                <input type="checkbox" name="service_ids[]" value="' . (int)$s['id'] . '"' . $checked . '>
                ' . htmlspecialchars($s['name']) . '
            </label>';
        }

        $availStmt = $pdo->prepare('SELECT * FROM employee_availability WHERE employee_id = ? ORDER BY day_of_week, start_time');
        $availStmt->execute([$employeeId]);
        $availRows = $availStmt->fetchAll(PDO::FETCH_ASSOC);

        $availHtml = $this->hoursRows($availRows, '/admin/pracownicy/dostepnosc/usun', $employeeId);

        $breakStmt = $pdo->prepare('SELECT * FROM employee_breaks WHERE employee_id = ? ORDER BY day_of_week, start_time');
        $breakStmt->execute([$employeeId]);
        $breaksHtml = $this->hoursRows($breakStmt->fetchAll(PDO::FETCH_ASSOC), '/admin/pracownicy/przerwy/usun', $employeeId);

        $dayOptions = '';
        foreach (self::DAYS as $num => $label) {
            $dayOptions .= '<option value="' . $num . '">' . $label . '</option>';
        }

        $content = '
            <div class="admin-page">
            <div>
            <h1>' . htmlspecialchars($employee['name'] . ' ' . $employee['surname']) . '</h1>
            ' . flash() . '

            <div class="card">
                <h2>Dane pracownika</h2>
                <form method="post" action="/admin/pracownicy/zapisz">
                    ' . csrfField() . '
                    <input type="hidden" name="id" value="' . $employeeId . '">
                    <label>Opis / specjalizacja<br><textarea name="description">' . htmlspecialchars($employee['description'] ?? '') . '</textarea></label>
                    <label><input type="checkbox" name="active" value="1"' . ((int)$employee['active'] ? ' checked' : '') . '>Aktywny</label>
                    <button type="submit">Zapisz</button>
                </form>
            </div>

            <div class="card">
                <h2>Przypisane usługi</h2>
                <form method="post" action="/admin/pracownicy/uslugi">
                    ' . csrfField() . '
                    <input type="hidden" name="employee_id" value="' . $employeeId . '">
                    ' . ($servicesHtml !== '' ? $servicesHtml : '<p class="text-muted">Brak aktywnych usług.</p>') . '
                    <br><button type="submit">Zapisz usługi</button>
                </form>
            </div>

            <div class="card">
                <h2>Dostępność (godziny pracy)</h2>
                <p><a class="btn secondary" href="/admin/urlopy?employee_id=' . $employeeId . '">Urlopy i dni wolne</a></p>
                <table>
                    <tr><th>Dzień</th><th>Godziny</th><th>Akcje</th></tr>
                    ' . ($availHtml !== '' ? $availHtml : '<tr><td colspan="3">Brak dostępności.</td></tr>') . '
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
                <h2>Przerwy</h2>
                <table>
                    <tr><th>Dzień</th><th>Godziny</th><th>Akcje</th></tr>
                    ' . ($breaksHtml !== '' ? $breaksHtml : '<tr><td colspan="3">Brak przerw.</td></tr>') . '
                </table>
                <form method="post" action="/admin/pracownicy/przerwy/dodaj" class="mt-2">
                    ' . csrfField() . '
                    <input type="hidden" name="employee_id" value="' . $employeeId . '">
                    <label>Dzień tygodnia<br><select name="day_of_week">' . $dayOptions . '</select></label>
                    <label>Godzina od<br><input type="time" name="start_time" required></label>
                    <label>Godzina do<br><input type="time" name="end_time" required></label>
                    <button type="submit">Dodaj przerwę</button>
                </form>
            </div>

            <p><a href="/admin/pracownicy">Powrót do listy pracowników</a></p>
            </div>
            </div>
        ';
        view('Pracownik', $content);
    }

    public function employeeStore(): void
    {
        validateCsrf();
        $id = filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT);
        $rawDescription = $_POST['description'] ?? '';
        if ($id === false || $id <= 0 || !is_string($rawDescription)) {
            setFlash('Nieprawidłowe dane pracownika.');
            header('Location: /admin/pracownicy');
            exit;
        }
        $description = trim($rawDescription);
        if (mb_strlen($description) > 10000) {
            setFlash('Opis pracownika nie może przekraczać 10 000 znaków.');
            header('Location: /admin/pracownicy?id=' . $id);
            exit;
        }
        $active      = isset($_POST['active']) ? 1 : 0;

        $pdo = Database::get();
        $exists = $pdo->prepare('SELECT 1 FROM employees WHERE id = ?');
        $exists->execute([$id]);
        if (!$exists->fetchColumn()) {
            setFlash('Nie znaleziono pracownika.');
            header('Location: /admin/pracownicy');
            exit;
        }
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
        $employeeId = filter_var($_POST['employee_id'] ?? 0, FILTER_VALIDATE_INT);
        $rawServiceIds = $_POST['service_ids'] ?? [];
        if ($employeeId === false || $employeeId <= 0 || !is_array($rawServiceIds)) {
            setFlash('Nieprawidłowe dane przypisanych usług.');
            header('Location: /admin/pracownicy');
            exit;
        }

        $serviceIds = [];
        foreach ($rawServiceIds as $rawServiceId) {
            $serviceId = filter_var($rawServiceId, FILTER_VALIDATE_INT);
            if ($serviceId === false || $serviceId <= 0) {
                setFlash('Lista usług zawiera nieprawidłową pozycję.');
                header('Location: /admin/pracownicy?id=' . $employeeId);
                exit;
            }
            $serviceIds[] = $serviceId;
        }
        $serviceIds = array_values(array_unique($serviceIds));

        $pdo = Database::get();
        $exists = $pdo->prepare('SELECT 1 FROM employees WHERE id = ?');
        $exists->execute([$employeeId]);
        if (!$exists->fetchColumn()) {
            setFlash('Nie znaleziono pracownika.');
            header('Location: /admin/pracownicy');
            exit;
        }
        if ($serviceIds !== []) {
            $placeholders = implode(',', array_fill(0, count($serviceIds), '?'));
            $validServices = $pdo->prepare('SELECT id FROM services WHERE active = 1 AND id IN (' . $placeholders . ')');
            $validServices->execute($serviceIds);
            if (count($validServices->fetchAll(PDO::FETCH_COLUMN)) !== count($serviceIds)) {
                setFlash('Wybierz wyłącznie istniejące, aktywne usługi.');
                header('Location: /admin/pracownicy?id=' . $employeeId);
                exit;
            }
        }

        try {
            $pdo->beginTransaction();
            $del = $pdo->prepare('DELETE FROM employee_services WHERE employee_id = ?');
            $del->execute([$employeeId]);

            $ins = $pdo->prepare('INSERT INTO employee_services (employee_id, service_id) VALUES (?, ?)');
            foreach ($serviceIds as $serviceId) {
                $ins->execute([$employeeId, $serviceId]);
            }
            $this->log('update_employee_services', 'employee_services', $employeeId);
            $pdo->commit();
        } catch (\PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Admin employee services update failed: ' . $e->getMessage());
            setFlash('Nie udało się zaktualizować usług pracownika. Spróbuj ponownie.');
            header('Location: /admin/pracownicy?id=' . $employeeId);
            exit;
        }
        setFlash('Przypisane usługi zaktualizowane.', 'success');
        header('Location: /admin/pracownicy?id=' . $employeeId);
        exit;
    }

    public function availabilityStore(): void
    {
        validateCsrf();
        $employeeId = filter_var($_POST['employee_id'] ?? 0, FILTER_VALIDATE_INT);
        $dayOfWeek = filter_var($_POST['day_of_week'] ?? null, FILTER_VALIDATE_INT);
        $startTime = $_POST['start_time'] ?? '';
        $endTime = $_POST['end_time'] ?? '';

        if ($employeeId === false || $employeeId <= 0 || $dayOfWeek === false ||
            $dayOfWeek < 0 || $dayOfWeek > 6 || !is_string($startTime) || !is_string($endTime) ||
            !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/', $startTime) ||
            !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/', $endTime) || $startTime >= $endTime) {
            setFlash('Nieprawidłowy zakres godzin.');
            header('Location: /admin/pracownicy' . ($employeeId > 0 ? '?id=' . $employeeId : ''));
            exit;
        }

        $pdo = Database::get();
        try {
            $pdo->beginTransaction();
            $employeeLock = $pdo->prepare('SELECT id FROM employees WHERE id = ? FOR UPDATE');
            $employeeLock->execute([$employeeId]);
            if (!$employeeLock->fetchColumn()) {
                $pdo->rollBack();
                setFlash('Nie znaleziono pracownika.');
                header('Location: /admin/pracownicy');
                exit;
            }

            $conflict = $pdo->prepare('
                SELECT 1 FROM employee_availability
                WHERE employee_id = ? AND day_of_week = ?
                  AND start_time < ? AND end_time > ?
                LIMIT 1
                FOR UPDATE
            ');
            $conflict->execute([$employeeId, $dayOfWeek, $endTime, $startTime]);
            if ($conflict->fetchColumn()) {
                $pdo->rollBack();
                setFlash('Ten zakres godzin pokrywa się z już zapisaną dostępnością.');
                header('Location: /admin/pracownicy?id=' . $employeeId);
                exit;
            }

            $stmt = $pdo->prepare('INSERT INTO employee_availability (employee_id, day_of_week, start_time, end_time) VALUES (?, ?, ?, ?)');
            $stmt->execute([$employeeId, $dayOfWeek, $startTime, $endTime]);
            $this->log('add_availability', 'employee_availability', (int)$pdo->lastInsertId());
            $pdo->commit();
        } catch (\PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Admin employee availability creation failed: ' . $e->getMessage());
            setFlash('Nie udało się dodać dostępności pracownika. Spróbuj ponownie.');
            header('Location: /admin/pracownicy?id=' . $employeeId);
            exit;
        }

        setFlash('Dostępność dodana.', 'success');
        header('Location: /admin/pracownicy?id=' . $employeeId);
        exit;
    }

    public function availabilityDelete(): void
    {
        validateCsrf();
        $id = filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT);
        $employeeId = filter_var($_POST['employee_id'] ?? 0, FILTER_VALIDATE_INT);
        if ($id === false || $id <= 0 || $employeeId === false || $employeeId <= 0) {
            setFlash('Nieprawidłowa dostępność pracownika.');
            header('Location: /admin/pracownicy');
            exit;
        }

        $pdo = Database::get();
        try {
            $pdo->beginTransaction();
            $employeeLock = $pdo->prepare('SELECT id FROM employees WHERE id = ? FOR UPDATE');
            $employeeLock->execute([$employeeId]);
            if (!$employeeLock->fetchColumn()) {
                $pdo->rollBack();
                setFlash('Nie znaleziono pracownika.');
                header('Location: /admin/pracownicy');
                exit;
            }

            $availability = $pdo->prepare('
                SELECT day_of_week, start_time, end_time
                FROM employee_availability
                WHERE id = ? AND employee_id = ?
                FOR UPDATE
            ');
            $availability->execute([$id, $employeeId]);
            $hours = $availability->fetch(PDO::FETCH_ASSOC);
            if (!$hours) {
                $pdo->rollBack();
                setFlash('Nie znaleziono dostępności dla tego pracownika.');
                header('Location: /admin/pracownicy?id=' . $employeeId);
                exit;
            }

            $conflict = $pdo->prepare('
                SELECT 1
                FROM reservations r
                JOIN reservation_statuses rs ON rs.id = r.status_id
                WHERE r.employee_id = ? AND r.reservation_date >= CURDATE()
                  AND DAYOFWEEK(r.reservation_date) - 1 = ?
                  AND r.start_time < ? AND r.end_time > ?
                  AND rs.code <> \'cancelled\'
                LIMIT 1
                FOR UPDATE
            ');
            $conflict->execute([$employeeId, (int)$hours['day_of_week'], $hours['end_time'], $hours['start_time']]);
            if ($conflict->fetchColumn()) {
                $pdo->rollBack();
                setFlash('Nie można usunąć dostępności, ponieważ obejmuje ona już zarezerwowaną wizytę.');
                header('Location: /admin/pracownicy?id=' . $employeeId);
                exit;
            }

            $stmt = $pdo->prepare('DELETE FROM employee_availability WHERE id = ? AND employee_id = ?');
            $stmt->execute([$id, $employeeId]);
            $this->log('delete_availability', 'employee_availability', $id);
            $pdo->commit();
        } catch (\PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Admin employee availability deletion failed: ' . $e->getMessage());
            setFlash('Nie udało się usunąć dostępności pracownika. Spróbuj ponownie.');
            header('Location: /admin/pracownicy?id=' . $employeeId);
            exit;
        }

        setFlash('Dostępność usunięta.', 'success');
        header('Location: /admin/pracownicy?id=' . $employeeId);
        exit;
    }

    public function breakStore(): void
    {
        validateCsrf();
        $employeeId = filter_var($_POST['employee_id'] ?? 0, FILTER_VALIDATE_INT);
        $dayOfWeek = filter_var($_POST['day_of_week'] ?? null, FILTER_VALIDATE_INT);
        $startTime = $_POST['start_time'] ?? '';
        $endTime = $_POST['end_time'] ?? '';

        if ($employeeId === false || $employeeId <= 0 || $dayOfWeek === false ||
            $dayOfWeek < 0 || $dayOfWeek > 6 || !$this->validTime($startTime) ||
            !$this->validTime($endTime) || $startTime >= $endTime) {
            setFlash('Nieprawidłowy zakres godzin.');
            header('Location: /admin/pracownicy' . ($employeeId > 0 ? '?id=' . $employeeId : ''));
            exit;
        }

        $pdo = Database::get();
        try {
            $pdo->beginTransaction();
            $employeeLock = $pdo->prepare('SELECT id FROM employees WHERE id = ? FOR UPDATE');
            $employeeLock->execute([$employeeId]);
            if (!$employeeLock->fetchColumn()) {
                $pdo->rollBack();
                setFlash('Nie znaleziono pracownika.');
                header('Location: /admin/pracownicy');
                exit;
            }

            $conflict = $pdo->prepare('
                SELECT 1
                FROM reservations r
                JOIN reservation_statuses rs ON rs.id = r.status_id
                WHERE r.employee_id = ? AND r.reservation_date >= CURDATE()
                  AND DAYOFWEEK(r.reservation_date) - 1 = ?
                  AND r.start_time < ? AND r.end_time > ?
                  AND rs.code <> \'cancelled\'
                LIMIT 1
                FOR UPDATE
            ');
            $conflict->execute([$employeeId, $dayOfWeek, $endTime, $startTime]);
            if ($conflict->fetchColumn()) {
                $pdo->rollBack();
                setFlash('Nie można dodać przerwy, ponieważ obejmuje ona już zarezerwowaną wizytę.');
                header('Location: /admin/pracownicy?id=' . $employeeId);
                exit;
            }

            $stmt = $pdo->prepare('INSERT INTO employee_breaks (employee_id, day_of_week, start_time, end_time) VALUES (?, ?, ?, ?)');
            $stmt->execute([$employeeId, $dayOfWeek, $startTime, $endTime]);
            $this->log('add_break', 'employee_breaks', (int)$pdo->lastInsertId());
            $pdo->commit();
        } catch (\PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Admin employee break creation failed: ' . $e->getMessage());
            setFlash('Nie udało się dodać przerwy. Spróbuj ponownie.');
            header('Location: /admin/pracownicy?id=' . $employeeId);
            exit;
        }

        setFlash('Przerwa dodana.', 'success');
        header('Location: /admin/pracownicy?id=' . $employeeId);
        exit;
    }

    public function breakDelete(): void
    {
        validateCsrf();
        $id = filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT);
        $employeeId = filter_var($_POST['employee_id'] ?? 0, FILTER_VALIDATE_INT);
        if ($id === false || $id <= 0 || $employeeId === false || $employeeId <= 0) {
            setFlash('Nieprawidłowa przerwa pracownika.');
            header('Location: /admin/pracownicy');
            exit;
        }

        $stmt = Database::get()->prepare('DELETE FROM employee_breaks WHERE id = ? AND employee_id = ?');
        $stmt->execute([$id, $employeeId]);
        if ($stmt->rowCount() === 0) {
            setFlash('Nie znaleziono przerwy dla tego pracownika.');
        } else {
            $this->log('delete_break', 'employee_breaks', $id);
            setFlash('Przerwa usunięta.', 'success');
        }
        header('Location: /admin/pracownicy?id=' . $employeeId);
        exit;
    }

    // Wiersze tabeli godzin (dostepnosc i przerwy wygladaja tak samo)
    private function hoursRows(array $rows, string $deleteAction, int $employeeId): string
    {
        $html = '';
        foreach ($rows as $row) {
            $html .= '<tr>
                <td>' . self::DAYS[(int)$row['day_of_week']] . '</td>
                <td>' . substr($row['start_time'], 0, 5) . ' - ' . substr($row['end_time'], 0, 5) . '</td>
                <td>
                    <form method="post" action="' . $deleteAction . '" class="admin-inline-form">
                        ' . csrfField() . '
                        <input type="hidden" name="id" value="' . (int)$row['id'] . '">
                        <input type="hidden" name="employee_id" value="' . $employeeId . '">
                        <button type="submit" class="error">Usuń</button>
                    </form>
                </td>
            </tr>';
        }
        return $html;
    }

    private function validTime(mixed $time): bool
    {
        return is_string($time) && preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/', $time) === 1;
    }

    public function timeOff(): void
    {
        $pdo = Database::get();
        $employeeId = filter_var($_GET['employee_id'] ?? 0, FILTER_VALIDATE_INT);
        if ($employeeId === false || $employeeId < 0) {
            http_response_code(400);
            exit('Nieprawidłowy pracownik.');
        }

        $employees = $pdo->query('
            SELECT e.id, u.name, u.surname
            FROM employees e
            JOIN users u ON e.user_id = u.id
            ORDER BY u.surname, u.name
        ')->fetchAll(PDO::FETCH_ASSOC);
        if ($employeeId > 0 && !in_array($employeeId, array_map('intval', array_column($employees, 'id')), true)) {
            http_response_code(400);
            exit('Nie znaleziono pracownika.');
        }

        $employeeOptions = '<option value="0">Wszyscy pracownicy</option>';
        $addEmployeeOptions = '<option value="">Wybierz pracownika</option>';
        foreach ($employees as $employee) {
            $id = (int)$employee['id'];
            $name = htmlspecialchars($employee['name'] . ' ' . $employee['surname']);
            $selected = $employeeId === $id ? ' selected' : '';
            $employeeOptions .= '<option value="' . $id . '"' . $selected . '>' . $name . '</option>';
            $addEmployeeOptions .= '<option value="' . $id . '"' . ($employeeId === $id ? ' selected' : '') . '>' . $name . '</option>';
        }

        $sql = '
            SELECT t.id, t.employee_id, t.date_from, t.date_to, t.reason, u.name, u.surname
            FROM employee_time_off t
            JOIN employees e ON e.id = t.employee_id
            JOIN users u ON u.id = e.user_id
        ';
        $params = [];
        if ($employeeId > 0) {
            $sql .= ' WHERE t.employee_id = ?';
            $params[] = $employeeId;
        }
        $sql .= ' ORDER BY t.date_from DESC, u.surname, u.name';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $timeOffRows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $rowsHtml = '';
        foreach ($timeOffRows as $row) {
            $rowsHtml .= '<tr>
                <td>' . htmlspecialchars($row['name'] . ' ' . $row['surname']) . '</td>
                <td>' . htmlspecialchars($this->formatDate($row['date_from'])) . '</td>
                <td>' . htmlspecialchars($this->formatDate($row['date_to'])) . '</td>
                <td>' . htmlspecialchars($row['reason'] ?? '') . '</td>
                <td>
                    <form method="post" action="/admin/urlopy/usun" class="admin-inline-form" onsubmit="return confirm(\'Usunąć ten urlop lub dzień wolny?\');">
                        ' . csrfField() . '
                        <input type="hidden" name="id" value="' . (int)$row['id'] . '">
                        <input type="hidden" name="employee_id" value="' . (int)$row['employee_id'] . '">
                        <button type="submit" class="error">Usuń</button>
                    </form>
                </td>
            </tr>';
        }

        $content = '
            <div class="admin-page">
            <div>
            <h1>Urlopy i dni wolne</h1>
            ' . flash() . '
            <div class="card">
                <h2>Dodaj urlop lub dzień wolny</h2>
                <form method="post" action="/admin/urlopy/dodaj">
                    ' . csrfField() . '
                    <label>Pracownik<br><select name="employee_id" required>' . $addEmployeeOptions . '</select></label>
                    <label>Od<br><input type="date" name="date_from" required></label>
                    <label>Do<br><input type="date" name="date_to" required></label>
                    <label>Powód (opcjonalnie)<br><input type="text" name="reason" maxlength="255"></label>
                    <button type="submit">Dodaj</button>
                </form>
            </div>
            <div class="card">
                <form method="get" action="/admin/urlopy" class="admin-filter-form">
                    <label>Pracownik<br><select name="employee_id">' . $employeeOptions . '</select></label>
                    <button type="submit">Filtruj</button>
                    <a class="btn secondary" href="/admin/urlopy">Wyczyść</a>
                </form>
            </div>
            <table>
                <tr><th>Pracownik</th><th>Od</th><th>Do</th><th>Powód</th><th>Akcje</th></tr>
                ' . ($rowsHtml !== '' ? $rowsHtml : '<tr><td colspan="5">Brak zapisanych urlopów i dni wolnych.</td></tr>') . '
            </table>
            <p class="mt-2"><a href="/admin">Powrót do panelu</a></p>
            </div>
            </div>
        ';
        view('Urlopy i dni wolne', $content);
    }

    public function timeOffStore(): void
    {
        validateCsrf();
        $employeeId = filter_var($_POST['employee_id'] ?? 0, FILTER_VALIDATE_INT);
        $dateFrom = $_POST['date_from'] ?? '';
        $dateTo = $_POST['date_to'] ?? '';
        $rawReason = $_POST['reason'] ?? '';
        if ($employeeId === false || $employeeId <= 0 ||
            !is_string($dateFrom) || !is_string($dateTo) || !is_string($rawReason) ||
            !$this->validDate($dateFrom) || !$this->validDate($dateTo) || $dateTo < $dateFrom) {
            setFlash('Podaj pracownika oraz prawidłowy zakres dat.');
            header('Location: /admin/urlopy');
            exit;
        }

        $reason = trim($rawReason);
        if (mb_strlen($reason) > 255) {
            setFlash('Powód nie może przekraczać 255 znaków.');
            header('Location: /admin/urlopy?employee_id=' . $employeeId);
            exit;
        }

        $pdo = Database::get();
        try {
            $pdo->beginTransaction();
            $employeeLock = $pdo->prepare('SELECT id FROM employees WHERE id = ? FOR UPDATE');
            $employeeLock->execute([$employeeId]);
            if (!$employeeLock->fetchColumn()) {
                $pdo->rollBack();
                setFlash('Nie znaleziono pracownika.');
                header('Location: /admin/urlopy');
                exit;
            }

            $existingReservation = $pdo->prepare('
                SELECT 1
                FROM reservations r
                JOIN reservation_statuses rs ON rs.id = r.status_id
                WHERE r.employee_id = ? AND r.reservation_date BETWEEN ? AND ?
                  AND rs.code <> \'cancelled\'
                LIMIT 1
                FOR UPDATE
            ');
            $existingReservation->execute([$employeeId, $dateFrom, $dateTo]);
            if ($existingReservation->fetchColumn()) {
                $pdo->rollBack();
                setFlash('Nie można dodać urlopu, ponieważ w tym terminie są już aktywne rezerwacje.');
                header('Location: /admin/urlopy?employee_id=' . $employeeId);
                exit;
            }

            $stmt = $pdo->prepare('
                INSERT INTO employee_time_off (employee_id, date_from, date_to, reason)
                VALUES (?, ?, ?, ?)
            ');
            $stmt->execute([$employeeId, $dateFrom, $dateTo, $reason !== '' ? $reason : null]);
            $this->log('add_time_off', 'employee_time_off', (int)$pdo->lastInsertId());
            $pdo->commit();
        } catch (\PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Admin employee time off creation failed: ' . $e->getMessage());
            setFlash('Nie udało się dodać urlopu lub dnia wolnego. Spróbuj ponownie.');
            header('Location: /admin/urlopy?employee_id=' . $employeeId);
            exit;
        }

        setFlash('Urlop lub dzień wolny został dodany.', 'success');
        header('Location: /admin/urlopy?employee_id=' . $employeeId);
        exit;
    }

    public function timeOffDelete(): void
    {
        validateCsrf();
        $id = filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT);
        $employeeId = filter_var($_POST['employee_id'] ?? 0, FILTER_VALIDATE_INT);
        if ($id === false || $id <= 0 || $employeeId === false || $employeeId <= 0) {
            setFlash('Nieprawidłowy urlop lub dzień wolny.');
            header('Location: /admin/urlopy');
            exit;
        }

        $pdo = Database::get();
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('DELETE FROM employee_time_off WHERE id = ? AND employee_id = ?');
            $stmt->execute([$id, $employeeId]);
            if ($stmt->rowCount() === 0) {
                $pdo->rollBack();
                setFlash('Nie znaleziono urlopu lub dnia wolnego dla tego pracownika.');
                header('Location: /admin/urlopy?employee_id=' . $employeeId);
                exit;
            }
            $this->log('delete_time_off', 'employee_time_off', $id);
            $pdo->commit();
        } catch (\PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Admin employee time off deletion failed: ' . $e->getMessage());
            setFlash('Nie udało się usunąć urlopu lub dnia wolnego. Spróbuj ponownie.');
            header('Location: /admin/urlopy?employee_id=' . $employeeId);
            exit;
        }

        setFlash('Urlop lub dzień wolny został usunięty.', 'success');
        header('Location: /admin/urlopy?employee_id=' . $employeeId);
        exit;
    }

    public function reservations(): void
    {
        $pdo = Database::get();

        $rawDate = $_GET['date'] ?? '';
        $filterStatus = filter_var($_GET['status_id'] ?? 0, FILTER_VALIDATE_INT);
        $filterEmployee = filter_var($_GET['employee_id'] ?? 0, FILTER_VALIDATE_INT);
        if (!is_string($rawDate) || $filterStatus === false || $filterStatus < 0 ||
            $filterEmployee === false || $filterEmployee < 0) {
            http_response_code(400);
            exit('Nieprawidłowe filtry rezerwacji.');
        }
        $filterDate = trim($rawDate);
        if ($filterDate !== '' && !$this->validDate($filterDate)) {
            http_response_code(400);
            exit('Nieprawidłowa data rezerwacji.');
        }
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
                <td><span class="admin-date">' . htmlspecialchars($this->formatDate($r['reservation_date'])) . '</span><br><span class="admin-time">' . htmlspecialchars(substr($r['start_time'], 0, 5)) . ' - ' . htmlspecialchars(substr($r['end_time'], 0, 5)) . '</span></td>
                <td>' . htmlspecialchars($r['client_name'] . ' ' . $r['client_surname']) . '</td>
                <td>' . htmlspecialchars($r['employee_name'] . ' ' . $r['employee_surname']) . '</td>
                <td>' . htmlspecialchars($r['service_name']) . '</td>
                <td class="admin-price">' . number_format((float)$r['price_at_booking'], 2, ',', ' ') . ' zł</td>
                <td>
                    <form method="post" action="/admin/rezerwacje/status" class="admin-inline-form">
                        ' . csrfField() . '
                        <input type="hidden" name="id" value="' . (int)$r['id'] . '">
                        <select name="status_id">' . $statusOptions . '</select>
                        <button type="submit" class="secondary">Zapisz</button>
                    </form>
                </td>
            </tr>';
        }

        $content = '
            <div class="admin-page">
            <div>
            <h1>Rezerwacje</h1>
            ' . flash() . '
            <div class="card">
                <form method="get" action="/admin/rezerwacje" class="admin-filter-form">
                    <label>Data<br><input type="date" name="date" value="' . htmlspecialchars($filterDate) . '"></label>
                    <label>Status<br><select name="status_id">' . $statusOptionsFilter . '</select></label>
                    <label>Pracownik<br><select name="employee_id">' . $employeeOptionsFilter . '</select></label>
                    <button type="submit">Filtruj</button>
                    <a class="btn secondary" href="/admin/rezerwacje">Wyczyść</a>
                    <a class="btn secondary" href="/admin/rezerwacje/eksport?' . htmlspecialchars(http_build_query([
                        'date' => $filterDate,
                        'status_id' => $filterStatus,
                        'employee_id' => $filterEmployee,
                    ])) . '">Eksport CSV</a>
                </form>
            </div>
            <table>
                <tr><th>Termin</th><th>Klient</th><th>Pracownik</th><th>Usługa</th><th>Cena</th><th>Status</th></tr>
                ' . ($rowsHtml !== '' ? $rowsHtml : '<tr><td colspan="6">Brak rezerwacji.</td></tr>') . '
            </table>
            <p class="mt-2"><a href="/admin">Powrót do panelu</a></p>
            </div>
            </div>
        ';
        view('Rezerwacje', $content);
    }

    public function reservationExport(): void
    {
        $rawDate = $_GET['date'] ?? '';
        $statusId = filter_var($_GET['status_id'] ?? 0, FILTER_VALIDATE_INT);
        $employeeId = filter_var($_GET['employee_id'] ?? 0, FILTER_VALIDATE_INT);
        if (!is_string($rawDate) || $statusId === false || $statusId < 0 ||
            $employeeId === false || $employeeId < 0) {
            http_response_code(400);
            exit('Nieprawidłowe filtry eksportu.');
        }

        $date = trim($rawDate);
        if ($date !== '' && !$this->validDate($date)) {
            http_response_code(400);
            exit('Nieprawidłowa data eksportu.');
        }

        $sql = '
            SELECT r.reservation_date, r.start_time, r.end_time,
                   cu.name AS client_name, cu.surname AS client_surname,
                   cu.email AS client_email,
                   eu.name AS employee_name, eu.surname AS employee_surname,
                   s.name AS service_name, r.price_at_booking, rs.label AS status_label
            FROM reservations r
            JOIN reservation_statuses rs ON rs.id = r.status_id
            JOIN services s ON s.id = r.service_id
            JOIN users cu ON cu.id = r.user_id
            JOIN employees e ON e.id = r.employee_id
            JOIN users eu ON eu.id = e.user_id
            WHERE 1 = 1
        ';
        $params = [];
        if ($date !== '') {
            $sql .= ' AND r.reservation_date = ?';
            $params[] = $date;
        }
        if ($statusId > 0) {
            $sql .= ' AND r.status_id = ?';
            $params[] = $statusId;
        }
        if ($employeeId > 0) {
            $sql .= ' AND r.employee_id = ?';
            $params[] = $employeeId;
        }
        $sql .= ' ORDER BY r.reservation_date DESC, r.start_time DESC';

        $stmt = Database::get()->prepare($sql);
        $stmt->execute($params);

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="rezerwacje-' . date('Y-m-d') . '.csv"');
        header('X-Content-Type-Options: nosniff');
        $output = fopen('php://output', 'wb');
        if ($output === false) {
            throw new \RuntimeException('Unable to open CSV output stream.');
        }

        fwrite($output, "\xEF\xBB\xBF");
        fputcsv($output, [
            'Data',
            'Godzina od',
            'Godzina do',
            'Klient',
            'E-mail klienta',
            'Pracownik',
            'Usługa',
            'Cena (zł)',
            'Status',
        ], ';', '"', '');

        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $text = static function (string $value): string {
                return preg_match('/^[\s]*[=+\-@\t\r]/u', $value) ? "'" . $value : $value;
            };
            fputcsv($output, [
                $row['reservation_date'],
                substr($row['start_time'], 0, 5),
                substr($row['end_time'], 0, 5),
                $text($row['client_name'] . ' ' . $row['client_surname']),
                $text($row['client_email']),
                $text($row['employee_name'] . ' ' . $row['employee_surname']),
                $text($row['service_name']),
                number_format((float)$row['price_at_booking'], 2, ',', ''),
                $text($row['status_label']),
            ], ';', '"', '');
        }

        fclose($output);
    }

    public function reservationHistory(): void
    {
        $pdo = Database::get();
        $page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT);
        if ($page === false || $page < 1) {
            http_response_code(400);
            exit('Nieprawidłowy numer strony.');
        }

        $perPage = 50;
        $totalRows = (int)$pdo->query('SELECT COUNT(*) FROM reservation_status_history')->fetchColumn();
        $totalPages = max(1, (int)ceil($totalRows / $perPage));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;

        $stmt = $pdo->prepare('
            SELECT h.changed_at, h.reservation_id, h.old_status_id, h.new_status_id,
                   old_status.label AS old_status, new_status.label AS new_status,
                   actor.name AS actor_name, actor.surname AS actor_surname,
                   r.reservation_date, r.start_time
            FROM reservation_status_history h
            LEFT JOIN reservation_statuses old_status ON old_status.id = h.old_status_id
            JOIN reservation_statuses new_status ON new_status.id = h.new_status_id
            JOIN users actor ON actor.id = h.changed_by
            LEFT JOIN reservations r ON r.id = h.reservation_id
            ORDER BY h.changed_at DESC, h.id DESC
            LIMIT ? OFFSET ?
        ');
        $stmt->bindValue(1, $perPage, PDO::PARAM_INT);
        $stmt->bindValue(2, $offset, PDO::PARAM_INT);
        $stmt->execute();

        $rowsHtml = '';
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $oldStatus = $row['old_status'] === null ? '—' : htmlspecialchars($row['old_status']);
            $reservation = $row['reservation_date'] === null
                ? 'Rezerwacja #' . (int)$row['reservation_id'] . ' (usunięta)'
                : '#' . (int)$row['reservation_id'] . ' · ' .
                    $this->formatDate($row['reservation_date']) . ' ' . substr($row['start_time'], 0, 5);
            $rowsHtml .= '<tr>
                <td>' . htmlspecialchars($row['changed_at']) . '</td>
                <td>' . htmlspecialchars($reservation) . '</td>
                <td>' . $oldStatus . ' → ' . htmlspecialchars($row['new_status']) . '</td>
                <td>' . htmlspecialchars($row['actor_name'] . ' ' . $row['actor_surname']) . '</td>
            </tr>';
        }

        $pagination = $this->adminPagination('/admin/historia', $page, $totalPages);
        $content = '
            <div class="admin-page"><div>
            <h1>Historia zmian rezerwacji</h1>
            <p>Zmiany statusów rezerwacji zapisane w systemie.</p>
            <table>
                <tr><th>Data zmiany</th><th>Rezerwacja</th><th>Zmiana statusu</th><th>Zmienił(a)</th></tr>
                ' . ($rowsHtml !== '' ? $rowsHtml : '<tr><td colspan="4">Brak zapisanych zmian.</td></tr>') . '
            </table>
            ' . $pagination . '
            <p class="mt-2"><a href="/admin">Powrót do panelu</a></p>
            </div></div>
        ';
        view('Historia zmian rezerwacji', $content);
    }

    public function adminLogs(): void
    {
        $pdo = Database::get();
        $search = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
        if (mb_strlen($search) > 100) {
            http_response_code(400);
            exit('Fraza wyszukiwania jest za długa.');
        }

        $page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT);
        if ($page === false || $page < 1) {
            http_response_code(400);
            exit('Nieprawidłowy numer strony.');
        }

        [$where, $params] = $this->adminLogSearchWhere($search);
        $countStmt = $pdo->prepare(
            'SELECT COUNT(*) FROM admin_logs l JOIN users u ON u.id = l.admin_id ' . $where
        );
        $countStmt->execute($params);
        $totalRows = (int)$countStmt->fetchColumn();
        $perPage = 50;
        $totalPages = max(1, (int)ceil($totalRows / $perPage));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;

        $stmt = $pdo->prepare(
            'SELECT l.created_at, l.action, l.target_table, l.target_id,
                    u.name AS admin_name, u.surname AS admin_surname
             FROM admin_logs l
             JOIN users u ON u.id = l.admin_id ' . $where . '
             ORDER BY l.created_at DESC, l.id DESC
             LIMIT ? OFFSET ?'
        );
        foreach ($params as $index => $param) {
            $stmt->bindValue($index + 1, $param, PDO::PARAM_STR);
        }
        $stmt->bindValue(count($params) + 1, $perPage, PDO::PARAM_INT);
        $stmt->bindValue(count($params) + 2, $offset, PDO::PARAM_INT);
        $stmt->execute();

        $actionLabels = $this->adminLogActionLabels();
        $targetLabels = $this->adminLogTargetLabels();
        $rowsHtml = '';
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $action = $actionLabels[$row['action']] ?? $row['action'];
            $target = $targetLabels[$row['target_table']] ?? $row['target_table'];
            if ($row['target_id'] !== null) {
                $target .= ' #' . (int)$row['target_id'];
            }
            $date = \DateTime::createFromFormat('!Y-m-d H:i:s', $row['created_at']);
            $formattedDate = $date !== false ? $date->format('d.m.Y H:i:s') : $row['created_at'];
            $rowsHtml .= '<tr>
                <td>' . htmlspecialchars($formattedDate) . '</td>
                <td>' . htmlspecialchars($row['admin_name'] . ' ' . $row['admin_surname']) . '</td>
                <td>' . htmlspecialchars($action) . '</td>
                <td>' . htmlspecialchars($target) . '</td>
            </tr>';
        }

        $pagination = $this->adminPagination('/admin/logi', $page, $totalPages, ['q' => $search]);
        $content = '
            <div class="admin-page"><div>
            <h1>Log administratora</h1>
            <p>Historia operacji wykonanych w panelu administracyjnym.</p>
            <form method="get" action="/admin/logi" class="card admin-filter-form">
                <label>Szukaj w logu<br><input type="search" name="q" value="' . htmlspecialchars($search) . '" placeholder="Administrator, operacja, obiekt, numer lub data" maxlength="100"></label>
                <button type="submit">Szukaj</button>
                <a class="btn secondary" href="/admin/logi">Wyczyść</a>
                <a class="btn secondary" href="/admin/logi/eksport?' . htmlspecialchars(http_build_query(['q' => $search])) . '">Pobierz CSV</a>
            </form>
            <p>Wyniki: ' . $totalRows . '</p>
            <table>
                <tr><th>Data i godzina</th><th>Administrator</th><th>Operacja</th><th>Obiekt</th></tr>
                ' . ($rowsHtml !== '' ? $rowsHtml : '<tr><td colspan="4">Brak operacji pasujących do wyszukiwania.</td></tr>') . '
            </table>
            ' . $pagination . '
            <p class="mt-2"><a href="/admin">Powrót do panelu</a></p>
            </div></div>
        ';
        view('Log administratora', $content);
    }

    public function adminLogsExport(): void
    {
        $search = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
        if (mb_strlen($search) > 100) {
            http_response_code(400);
            exit('Fraza wyszukiwania jest za długa.');
        }

        [$where, $params] = $this->adminLogSearchWhere($search);
        $stmt = Database::get()->prepare(
            'SELECT l.created_at, l.action, l.target_table, l.target_id,
                    u.name AS admin_name, u.surname AS admin_surname
             FROM admin_logs l
             JOIN users u ON u.id = l.admin_id ' . $where . '
             ORDER BY l.created_at DESC, l.id DESC'
        );
        $stmt->execute($params);

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="log-administratora-' . date('Y-m-d') . '.csv"');
        header('X-Content-Type-Options: nosniff');
        $output = fopen('php://output', 'wb');
        if ($output === false) {
            throw new \RuntimeException('Nie można otworzyć strumienia eksportu CSV.');
        }

        fwrite($output, "\xEF\xBB\xBF");
        fputcsv($output, ['Data i godzina', 'Administrator', 'Operacja', 'Obiekt'], ';', '"', '');
        $actionLabels = $this->adminLogActionLabels();
        $targetLabels = $this->adminLogTargetLabels();
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $target = $targetLabels[$row['target_table']] ?? $row['target_table'];
            if ($row['target_id'] !== null) {
                $target .= ' #' . (int)$row['target_id'];
            }
            $date = \DateTime::createFromFormat('!Y-m-d H:i:s', $row['created_at']);
            $values = [
                $date !== false ? $date->format('d.m.Y H:i:s') : $row['created_at'],
                $row['admin_name'] . ' ' . $row['admin_surname'],
                $actionLabels[$row['action']] ?? $row['action'],
                $target,
            ];
            foreach ($values as &$value) {
                if (preg_match('/^[\s]*[=+\-@\t\r]/u', $value)) {
                    $value = "'" . $value;
                }
            }
            unset($value);
            fputcsv($output, $values, ';', '"', '');
        }
        fclose($output);
    }

    public function reservationStatus(): void
    {
        validateCsrf();
        $id = filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT);
        $newStatusId = filter_var($_POST['status_id'] ?? 0, FILTER_VALIDATE_INT);
        if ($id === false || $id <= 0 || $newStatusId === false || $newStatusId <= 0) {
            setFlash('Nieprawidłowa rezerwacja lub status.');
            header('Location: /admin/rezerwacje');
            exit;
        }

        $pdo = Database::get();
        $targetStatus = $pdo->prepare('SELECT code FROM reservation_statuses WHERE id = ?');
        $targetStatus->execute([$newStatusId]);
        $newStatusCode = $targetStatus->fetchColumn();
        if ($newStatusCode === false) {
            setFlash('Wybrany status rezerwacji nie istnieje.');
            header('Location: /admin/rezerwacje');
            exit;
        }

        try {
            $employeeQuery = $pdo->prepare('SELECT employee_id FROM reservations WHERE id = ?');
            $employeeQuery->execute([$id]);
            $employeeId = $employeeQuery->fetchColumn();
            if ($employeeId === false) {
                setFlash('Nie znaleziono rezerwacji.');
                header('Location: /admin/rezerwacje');
                exit;
            }

            $pdo->beginTransaction();
            $employeeLock = $pdo->prepare('SELECT id FROM employees WHERE id = ? FOR UPDATE');
            $employeeLock->execute([(int)$employeeId]);
            if (!$employeeLock->fetchColumn()) {
                $pdo->rollBack();
                setFlash('Nie znaleziono pracownika powiązanego z rezerwacją.');
                header('Location: /admin/rezerwacje');
                exit;
            }

            $stmt = $pdo->prepare('
                SELECT r.status_id, old_status.code AS old_status_code,
                       r.reservation_date, r.start_time, r.end_time
                FROM reservations r
                JOIN reservation_statuses old_status ON old_status.id = r.status_id
                WHERE r.id = ? AND r.employee_id = ?
                FOR UPDATE
            ');
            $stmt->execute([$id, (int)$employeeId]);
            $reservation = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$reservation) {
                $pdo->rollBack();
                setFlash('Nie znaleziono rezerwacji.');
                header('Location: /admin/rezerwacje');
                exit;
            }

            if ($reservation['old_status_code'] === 'cancelled' && $newStatusCode !== 'cancelled') {
                $conflict = $pdo->prepare('
                    SELECT 1
                    FROM reservations r
                    JOIN reservation_statuses rs ON rs.id = r.status_id
                    WHERE r.employee_id = ? AND r.reservation_date = ? AND r.id <> ?
                      AND rs.code <> \'cancelled\'
                      AND r.start_time < ? AND r.end_time > ?
                    LIMIT 1
                    FOR UPDATE
                ');
                $conflict->execute([
                    (int)$employeeId,
                    $reservation['reservation_date'],
                    $id,
                    $reservation['end_time'],
                    $reservation['start_time'],
                ]);
                if ($conflict->fetchColumn()) {
                    $pdo->rollBack();
                    setFlash('Nie można przywrócić rezerwacji, ponieważ termin koliduje z inną aktywną wizytą.');
                    header('Location: /admin/rezerwacje');
                    exit;
                }
            }

            if ((int)$reservation['status_id'] !== $newStatusId) {
                $upd = $pdo->prepare('UPDATE reservations SET status_id = ? WHERE id = ?');
                $upd->execute([$newStatusId, $id]);

                $adminId = (int)$_SESSION['user']['id'];
                $hist = $pdo->prepare('INSERT INTO reservation_status_history (reservation_id, old_status_id, new_status_id, changed_by) VALUES (?, ?, ?, ?)');
                $hist->execute([$id, (int)$reservation['status_id'], $newStatusId, $adminId]);
                $this->log('change_reservation_status', 'reservations', $id);
                $pdo->commit();
                setFlash('Status rezerwacji zaktualizowany.', 'success');
            } else {
                $pdo->commit();
                setFlash('Rezerwacja ma już wybrany status.', 'success');
            }
        } catch (\PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Admin reservation status update failed: ' . $e->getMessage());
            setFlash('Nie udało się zmienić statusu rezerwacji. Spróbuj ponownie.');
        }

        header('Location: /admin/rezerwacje');
        exit;
    }

    public function calendar(): void
    {
        $pdo = Database::get(); //pdw pdw
        $employees = $pdo->query('
            SELECT e.id, u.name, u.surname FROM employees e JOIN users u ON e.user_id = u.id ORDER BY u.surname, u.name
        ')->fetchAll(PDO::FETCH_ASSOC);

        $employeeOptions = '<option value="0">-- Wszyscy --</option>';
        foreach ($employees as $e) {
            $employeeOptions .= '<option value="' . (int)$e['id'] . '">' . htmlspecialchars($e['name'] . ' ' . $e['surname']) . '</option>';
        }

        $content = '
            <div class="admin-page">
            <div>
            <h1>Kalendarz rezerwacji</h1>
            ' . flash() . '
            <div class="card">
                <div class="admin-filter-form">
                    <label>Pracownik<br><select id="calendar-employee">' . $employeeOptions . '</select></label>
                </div>
                <div class="admin-calendar-legend">
                    <span style="--dot:#f59e0b">Oczekująca</span>
                    <span style="--dot:#2563eb">Potwierdzona</span>
                    <span style="--dot:#16a34a">Zrealizowana</span>
                    <span style="--dot:#94a3b8">Anulowana</span>
                    <span style="--dot:#fca5a5">Urlop / dzień wolny</span>
                </div>
            </div>
            <div id="admin-calendar" data-events-url="/admin/kalendarz/wydarzenia"></div>
            <div id="calendar-details" class="card" hidden></div>
            <p class="mt-2"><a href="/admin">Powrót do panelu</a></p>
            </div>
            </div>
            <script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.15/index.global.min.js"></script>
            <script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.15/locales/pl.global.min.js"></script>
        ';
        view('Kalendarz', $content);
    }

    public function calendarEvents(): void
    {
        header('Content-Type: application/json; charset=utf-8');

        $rawStart = $_GET['start'] ?? '';
        $rawEnd = $_GET['end'] ?? '';
        $employeeId = filter_var($_GET['employee_id'] ?? 0, FILTER_VALIDATE_INT);
        if (!is_string($rawStart) || !is_string($rawEnd) || $employeeId === false || $employeeId < 0 ||
            !$this->validDate(substr($rawStart, 0, 10)) || !$this->validDate(substr($rawEnd, 0, 10)) ||
            substr($rawEnd, 0, 10) <= substr($rawStart, 0, 10)) {
            http_response_code(400);
            echo json_encode(['error' => 'Nieprawidłowy zakres dat.']);
            return;
        }
        // FullCalendar wysyla pelny znacznik czasu, interesuje nas sama data
        $start = substr($rawStart, 0, 10);
        $end = substr($rawEnd, 0, 10);

        $pdo = Database::get();
        $sql = '
            SELECT r.id, r.employee_id, r.reservation_date, r.start_time, r.end_time, r.price_at_booking,
                   rs.code AS status_code, rs.label AS status_label,
                   s.name AS service_name,
                   cu.name AS client_name, cu.surname AS client_surname,
                   eu.name AS employee_name, eu.surname AS employee_surname
            FROM reservations r
            JOIN reservation_statuses rs ON r.status_id = rs.id
            JOIN services s ON r.service_id = s.id
            JOIN users cu ON r.user_id = cu.id
            JOIN employees e ON r.employee_id = e.id
            JOIN users eu ON e.user_id = eu.id
            WHERE r.reservation_date >= ? AND r.reservation_date < ?
        ';
        $params = [$start, $end];
        if ($employeeId > 0) {
            $sql .= ' AND r.employee_id = ?';
            $params[] = $employeeId;
        }
        $sql .= ' ORDER BY r.reservation_date, r.start_time';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        $colors = ['pending' => '#f59e0b', 'confirmed' => '#2563eb', 'completed' => '#16a34a', 'cancelled' => '#94a3b8'];
        $events = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $events[] = [
                'id' => 'r' . (int)$r['id'],
                'title' => $r['service_name'] . ' - ' . $r['client_surname'],
                'start' => $r['reservation_date'] . 'T' . $r['start_time'],
                'end' => $r['reservation_date'] . 'T' . $r['end_time'],
                'color' => $colors[$r['status_code']] ?? '#64748b',
                'extendedProps' => [
                    'details' => [
                        'Usługa' => $r['service_name'],
                        'Klient' => $r['client_name'] . ' ' . $r['client_surname'],
                        'Pracownik' => $r['employee_name'] . ' ' . $r['employee_surname'],
                        'Termin' => $this->formatDate($r['reservation_date']) . ', ' . substr($r['start_time'], 0, 5) . ' - ' . substr($r['end_time'], 0, 5),
                        'Cena' => number_format((float)$r['price_at_booking'], 2, ',', ' ') . ' zł',
                        'Status' => $r['status_label'],
                    ],
                    'link' => '/admin/rezerwacje?' . http_build_query([
                        'date' => $r['reservation_date'],
                        'employee_id' => (int)$r['employee_id'],
                    ]),
                    'linkLabel' => 'Zmień status w rezerwacjach',
                ],
            ];
        }

        // Urlopy jako wydarzenia calodniowe (date_to wlacznie, w FullCalendar koniec jest wylaczny)
        $sql = '
            SELECT t.id, t.employee_id, t.date_from, t.date_to, t.reason, u.name, u.surname
            FROM employee_time_off t
            JOIN employees e ON e.id = t.employee_id
            JOIN users u ON u.id = e.user_id
            WHERE t.date_from < ? AND t.date_to >= ?
        ';
        $params = [$end, $start];
        if ($employeeId > 0) {
            $sql .= ' AND t.employee_id = ?';
            $params[] = $employeeId;
        }
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $t) {
            $lastDay = \DateTime::createFromFormat('!Y-m-d', $t['date_to']); // JAK MI SIE JUZ NIE HCCE
            $events[] = [
                'id' => 't' . (int)$t['id'],
                'title' => 'Urlop: ' . $t['name'] . ' ' . $t['surname'],
                'start' => $t['date_from'],
                'end' => $lastDay->modify('+1 day')->format('Y-m-d'),
                'allDay' => true,
                'color' => '#fca5a5',
                'textColor' => '#7f1d1d',
                'extendedProps' => [
                    'details' => [
                        'Pracownik' => $t['name'] . ' ' . $t['surname'],
                        'Od' => $this->formatDate($t['date_from']),
                        'Do' => $this->formatDate($t['date_to']),
                        'Powód' => $t['reason'] ?? '-',
                    ],
                    'link' => '/admin/urlopy?employee_id=' . (int)$t['employee_id'],
                    'linkLabel' => 'Zarządzaj urlopami',
                ],
            ];
        }

        echo json_encode($events, JSON_UNESCAPED_UNICODE); // Apollo10 do bazy, lecimy z góry na dół
    }

    public function users(): void
    {
        $pdo = Database::get();
        $search = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
        $page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT);
        if ($page === false || $page < 1) {
            http_response_code(400);
            exit('Nieprawidłowy numer strony.');
        }
        $perPage = 25;

        $where = '';
        $params = [];
        if ($search !== '') {
            $where = ' WHERE name LIKE ? OR surname LIKE ? OR email LIKE ? OR role LIKE ?';
            $term = '%' . $search . '%';
            $params = [$term, $term, $term, $term];
            $roleSearch = match (mb_strtolower($search)) {
                'klient', 'klienci', 'client', 'clients' => 'client',
                'pracownik', 'pracownicy', 'employee', 'employees' => 'employee',
                'administrator', 'administratorzy', 'admin', 'admins' => 'admin',
                default => null,
            };
            if ($roleSearch !== null) { $where = ' WHERE name LIKE ? OR surname LIKE ? OR email LIKE ? OR role LIKE ? OR role = ?'; $params[] = $roleSearch; }
        }

        $countStmt = $pdo->prepare('SELECT COUNT(*) FROM users' . $where);
        $countStmt->execute($params);
        $totalUsers = (int)$countStmt->fetchColumn();
        $totalPages = max(1, (int)ceil($totalUsers / $perPage));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;

        $stmt = $pdo->prepare('SELECT id, name, surname, email, role, active FROM users' . $where . ' ORDER BY role, surname LIMIT ? OFFSET ?');
        foreach ($params as $index => $param) {
            $stmt->bindValue($index + 1, $param, PDO::PARAM_STR);
        }
        $stmt->bindValue(count($params) + 1, $perPage, PDO::PARAM_INT);
        $stmt->bindValue(count($params) + 2, $offset, PDO::PARAM_INT);
        $stmt->execute();
        $users = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $rowsHtml = '';
        foreach ($users as $u) {
            $statusLabel = (int)$u['active'] ? '<span class="badge on">aktywny</span>' : '<span class="badge off">nieaktywny</span>';
            $rowsHtml .= '<tr>
                <td>' . htmlspecialchars($u['name'] . ' ' . $u['surname']) . '</td>
                <td>' . htmlspecialchars($u['email']) . '</td>
                <td>' . htmlspecialchars(['client' => 'Klient', 'employee' => 'Pracownik', 'admin' => 'Administrator'][$u['role']] ?? $u['role']) . '</td>
                <td>' . $statusLabel . '</td>
                <td>
                    <form method="post" action="/admin/uzytkownicy/aktywnosc" class="admin-inline-form">
                        ' . csrfField() . '
                        <input type="hidden" name="id" value="' . (int)$u['id'] . '">
                        <button type="submit" class="secondary">' . ((int)$u['active'] ? 'Dezaktywuj' : 'Aktywuj') . '</button>
                    </form>
                </td>
            </tr>';
        }

        $paginationHtml = '';
        if ($totalPages > 1) {
            $paginationHtml = '
                <div class="admin-nav">
                    ' . ($page > 1 ? '<a class="btn secondary" href="/admin/uzytkownicy?' . htmlspecialchars(http_build_query(['q' => $search, 'page' => $page - 1])) . '">Poprzednia</a>' : '') . '
                    ' . ($page < $totalPages ? '<a class="btn secondary" href="/admin/uzytkownicy?' . htmlspecialchars(http_build_query(['q' => $search, 'page' => $page + 1])) . '">Następna</a>' : '') . '
                </div>
            ';
        }

        $content = '
            <div class="admin-page">
            <div>
            <h1>Użytkownicy</h1>
            ' . flash() . '
            <form method="get" action="/admin/uzytkownicy" class="card admin-filter-form">
                <label>Szukaj użytkownika<br><input type="search" name="q" value="' . htmlspecialchars($search) . '" placeholder="Imię, nazwisko, e-mail lub rola (np. Klient / client)"></label>
                <button type="submit">Szukaj</button>
                <a class="btn secondary" href="/admin/uzytkownicy">Wyczyść</a>
            </form>
            <table>
                <tr><th>Imię i nazwisko</th><th>E-mail</th><th>Rola</th><th>Status</th><th>Akcje</th></tr>
                ' . ($rowsHtml !== '' ? $rowsHtml : '<tr><td colspan="5">Brak użytkowników.</td></tr>') . '
            </table>
            <p>Strona ' . $page . ' z ' . $totalPages . ' (' . $totalUsers . ' użytkowników)</p>
            ' . $paginationHtml . '
            <p class="mt-2"><a href="/admin">Powrót do panelu</a></p>
            </div>
            </div>
        ';
        view('Użytkownicy', $content);
    }

    public function userToggle(): void
    {
        validateCsrf();
        $id = filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT);
        if ($id === false || $id <= 0) {
            setFlash('Nieprawidłowy użytkownik.');
            header('Location: /admin/uzytkownicy');
            exit;
        }

        $adminId = (int)$_SESSION['user']['id'];
        if ($id === $adminId) {
            setFlash('Nie możesz dezaktywować własnego konta.');
            header('Location: /admin/uzytkownicy');
            exit;
        }

        $pdo = Database::get();
        $stmt = $pdo->prepare('UPDATE users SET active = NOT active WHERE id = ?');
        $stmt->execute([$id]);
        if ($stmt->rowCount() === 0) {
            setFlash('Nie znaleziono użytkownika.');
            header('Location: /admin/uzytkownicy');
            exit;
        }
        $this->log('toggle_user', 'users', $id);

        setFlash('Status użytkownika zmieniony.', 'success');
        header('Location: /admin/uzytkownicy');
        exit;
    }

    private function adminLogSearchWhere(string $search): array
    {
        if ($search === '') {
            return ['', []];
        }

        $term = '%' . $search . '%';
        $actionCodes = [];
        foreach ($this->adminLogActionLabels() as $code => $label) {
            if (mb_stripos($label, $search) !== false) {
                $actionCodes[] = $code;
            }
        }
        $targetCodes = [];
        foreach ($this->adminLogTargetLabels() as $code => $label) {
            if (mb_stripos($label, $search) !== false) {
                $targetCodes[] = $code;
            }
        }

        $where = ' WHERE (u.name LIKE ? OR u.surname LIKE ? OR l.action LIKE ? OR l.target_table LIKE ? OR CAST(l.target_id AS CHAR) LIKE ? OR l.created_at LIKE ?';
        $params = [$term, $term, $term, $term, $term, $term];
        $date = \DateTime::createFromFormat('!d.m.Y', $search);
        if ($date !== false && $date->format('d.m.Y') === $search) {
            $where .= ' OR DATE(l.created_at) = ?';
            $params[] = $date->format('Y-m-d');
        }
        if ($actionCodes !== []) {
            $where .= ' OR l.action IN (' . implode(',', array_fill(0, count($actionCodes), '?')) . ')';
            array_push($params, ...$actionCodes);
        }
        if ($targetCodes !== []) {
            $where .= ' OR l.target_table IN (' . implode(',', array_fill(0, count($targetCodes), '?')) . ')';
            array_push($params, ...$targetCodes);
        }
        return [$where . ')', $params];
    }

    private function adminLogActionLabels(): array
    {
        return [
            'create_category' => 'Dodano kategorię',
            'update_category' => 'Zmieniono kategorię',
            'delete_category' => 'Usunięto kategorię',
            'create_service' => 'Dodano usługę',
            'update_service' => 'Zmieniono usługę',
            'toggle_service' => 'Zmieniono aktywność usługi',
            'delete_service' => 'Usunięto usługę',
            'update_employee' => 'Zmieniono dane pracownika',
            'update_employee_services' => 'Zmieniono usługi pracownika',
            'add_availability' => 'Dodano dostępność pracownika',
            'delete_availability' => 'Usunięto dostępność pracownika',
            'add_break' => 'Dodano przerwę pracownika',
            'delete_break' => 'Usunięto przerwę pracownika',
            'add_time_off' => 'Dodano urlop lub dzień wolny',
            'delete_time_off' => 'Usunięto urlop lub dzień wolny',
            'change_reservation_status' => 'Zmieniono status rezerwacji',
            'toggle_user' => 'Zmieniono aktywność użytkownika',
            'confirm_reservation' => 'Potwierdzono rezerwację',
            'cancel_reservation' => 'Anulowano rezerwację',
        ];
    }

    private function adminLogTargetLabels(): array
    {
        return [
            'service_categories' => 'Kategorie usług',
            'services' => 'Usługi',
            'employees' => 'Pracownicy',
            'employee_services' => 'Usługi przypisane pracownikom',
            'employee_availability' => 'Dostępność pracowników',
            'employee_breaks' => 'Przerwy pracowników',
            'employee_time_off' => 'Urlopy i dni wolne',
            'reservations' => 'Rezerwacje',
            'users' => 'Użytkownicy',
        ];
    }

    private function validDate(string $date): bool
    {
        $parsed = \DateTime::createFromFormat('!Y-m-d', $date);
        return $parsed !== false && $parsed->format('Y-m-d') === $date;
    }

    private function formatDate(string $date): string
    {
        $parsed = \DateTime::createFromFormat('!Y-m-d', $date);
        return $parsed !== false ? $parsed->format('d.m.Y') : $date;
    }

    private function adminPagination(string $path, int $page, int $totalPages, array $query = []): string
    {
        if ($totalPages <= 1) {
            return '';
        }

        $links = '<nav class="admin-nav" aria-label="Stronicowanie">';
        if ($page > 1) {
            $links .= '<a class="btn secondary" href="' . $path . '?' . htmlspecialchars(http_build_query(array_merge($query, ['page' => $page - 1]))) . '">Poprzednia</a>';
        }
        $links .= '<span>Strona ' . $page . ' z ' . $totalPages . '</span>';
        if ($page < $totalPages) {
            $links .= '<a class="btn secondary" href="' . $path . '?' . htmlspecialchars(http_build_query(array_merge($query, ['page' => $page + 1]))) . '">Następna</a>';
        }
        $links .= '</nav>';
        return $links;
    }

    private function log(string $action, string $table, ?int $targetId): void
    {
        $pdo = Database::get();
        $stmt = $pdo->prepare('INSERT INTO admin_logs (admin_id, action, target_table, target_id) VALUES (?, ?, ?, ?)');
        $stmt->execute([(int)$_SESSION['user']['id'], $action, $table, $targetId]);
    }
}
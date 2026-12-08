<?php
// ./src/Controllers/ProfileController.php

namespace App\Controllers;

use App\Core\Database;
use PDO;

class ProfileController
{
    public function __construct()
    {
        if (!isset($_SESSION['user'])) {
            setFlash('Musisz być zalogowany, aby zobaczyć swoje konto.');
            header('Location: /login');
            exit;
        }
    }

    private function logActivity(int $userId, string $action, string $description): void
    {
    $pdo = Database::get();

    $stmt = $pdo->prepare(
        'INSERT INTO user_activity (user_id, action, description)
         VALUES (?, ?, ?)'
    );

    $stmt->execute([$userId, $action, $description]);
    }

    public function show(): void
    {
        $userId = (int)$_SESSION['user']['id'];
        $pdo = Database::get();

        $stmt = $pdo->prepare('SELECT name, surname, email, phone FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$userId]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt = $pdo->prepare(
            'SELECT action, description, created_at
             FROM (
                 SELECT action, description, created_at
                 FROM user_activity
                 WHERE user_id = ? AND action <> \'reservation_status_changed\'

                 UNION ALL

                 SELECT
                     \'Zmiana statusu rezerwacji\' AS action,
                     CONCAT(
                         \'Zmieniono status rezerwacji nr \', h.reservation_id,
                         \' z \', COALESCE(old_status.label, \'brak\'),
                         \' na \', new_status.label, \'.\'
                     ) AS description,
                     h.changed_at AS created_at
                 FROM reservation_status_history h
                 LEFT JOIN reservation_statuses old_status ON old_status.id = h.old_status_id
                 JOIN reservation_statuses new_status ON new_status.id = h.new_status_id
                 WHERE h.changed_by = ?
             ) AS activity
             ORDER BY created_at DESC
             LIMIT 20'
        );

        $stmt->execute([$userId, $userId]);
        $activities = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $actionLabels = [
            'reservation_created' => 'Utworzenie rezerwacji',
        ];
        $historyHtml = '';
        foreach ($activities as $activity) {
            $action = $actionLabels[$activity['action']] ?? $activity['action'];
            $historyHtml .= '
                <div class="activity-item">
                    <strong>' . htmlspecialchars($action) . '</strong>
                    <p>' . htmlspecialchars($activity['description']) . '</p>
                    <small>' . date('d.m.Y H:i', strtotime($activity['created_at'])) . '</small>
                </div>
                <hr>
            ';
        }

        $content = '
            <div class="auth-wrapper profile-page">
            <div>
            <h1>Moje konto</h1>
            ' . flash() . '
            <div class="profile-forms">
            <section class="profile-panel">
            <h2>Dane profilu</h2>
            <form method="post" action="/profil">
                ' . csrfField() . '
                <label>Imię<br>
                    <input type="text" name="name" value="' . htmlspecialchars($user['name']) . '" required>
                </label>
                <label>Nazwisko<br>
                    <input type="text" name="surname" value="' . htmlspecialchars($user['surname']) . '" required>
                </label>
                <label>Telefon<br>
                    <input type="text" name="phone" value="' . htmlspecialchars($user['phone'] ?? '') . '">
                </label>
                <p>E-mail: ' . htmlspecialchars($user['email']) . ' (nieedytowalny)</p>
                <button type="submit">Zapisz zmiany</button>
            </form>
            </section>
            <section class="profile-panel">
            <h2>Zmiana hasła</h2>
            <form method="post" action="/profil/haslo">
                ' . csrfField() . '
                <label>Aktualne hasło<br>
                    <input type="password" name="current_password" required>
                </label>
                <label>Nowe hasło<br>
                    <input type="password" name="new_password" required minlength="8" maxlength="200">
                </label>
                <label>Powtórz nowe hasło<br>
                    <input type="password" name="new_password_confirm" required minlength="8" maxlength="200">
                </label>
                <button type="submit">Zmień hasło</button>
            </form>
            </section>
            </div>

            <p><a href="/moje-rezerwacje">Powrót</a></p>
            <hr>
            <h2>Historia operacji</h2>
            <div class="activity-history">
            ' . ($historyHtml !== '' ? $historyHtml : '<p>Brak historii operacji.</p>') . '
            </div>
            </div>
            </div>
        ';
        view('Moje konto', $content);
    }

    public function update(): void
    {
        validateCsrf();

        $nameInput = $_POST['name'] ?? null;
        $surnameInput = $_POST['surname'] ?? null;
        $phoneInput = $_POST['phone'] ?? null;
        if (!is_string($nameInput) || !is_string($surnameInput) || !is_string($phoneInput)) {
            setFlash('Wypełnij formularz poprawnymi danymi.');
            header('Location: /profil');
            exit;
        }

        $userId = (int)$_SESSION['user']['id'];
        $name = trim($nameInput);
        $surname = trim($surnameInput);
        $phone = trim($phoneInput);
        $errors = validateUserFields($name, $surname, $phone);

        if ($errors) {
            setFlash(implode(' ', $errors));
            header('Location: /profil');
            exit;
        }

        $pdo = Database::get();
        $stmt = $pdo->prepare('UPDATE users SET name = ?, surname = ?, phone = ? WHERE id = ?');
        $stmt->execute([$name, $surname, $phone !== '' ? $phone : null, $userId]);
        $this->logActivity(
        $userId,
        'Zmiana danych profilu',
        'Zaktualizowano dane profilu użytkownika.'
        );

        // Odswiezamy dane w sesji, zeby np. naglowek od razu pokazywal nowe imie
        $_SESSION['user']['name']    = $name;
        $_SESSION['user']['surname'] = $surname;

        setFlash('Dane zostały zaktualizowane.', 'success');
        header('Location: /profil');
        exit;
    }

    public function updatePassword(): void
    {
        validateCsrf();

        $userId              = (int)$_SESSION['user']['id'];
        $currentPassword = $_POST['current_password'] ?? null;
        $newPassword = $_POST['new_password'] ?? null;
        $newPasswordConfirm = $_POST['new_password_confirm'] ?? null;

        if (!is_string($currentPassword) || !is_string($newPassword) || !is_string($newPasswordConfirm) ||
            $currentPassword === '' || $newPassword === '' || $newPasswordConfirm === '') {
            setFlash('Wypełnij wszystkie pola.');
            header('Location: /profil');
            exit;
        }

        if ($newPassword !== $newPasswordConfirm) {
            setFlash('Nowe hasła nie są takie same.');
            header('Location: /profil');
            exit;
        }

        $errors = validatePassword($newPassword);

        if ($errors) {
            setFlash(implode(' ', $errors));
            header('Location: /profil');
            exit;
        }

        $pdo = Database::get();
        $stmt = $pdo->prepare('SELECT password FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$userId]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$user || !password_verify($currentPassword, $user['password'])) {
            setFlash('Aktualne hasło jest nieprawidłowe.');
            header('Location: /profil');
            exit;
        }

        if (password_verify($newPassword, $user['password'])) {
            setFlash('Nowe hasło musi różnić się od aktualnego.');
            header('Location: /profil');
            exit;
        }

        $newHash = password_hash($newPassword, PASSWORD_ARGON2ID);
        $stmt = $pdo->prepare('UPDATE users SET password = ? WHERE id = ?');
        $stmt->execute([$newHash, $userId]);
        $this->logActivity(
        $userId,
        'Zmiana hasła',
        'Hasło do konta zostało zmienione.'
        );
        session_regenerate_id(true);
        setFlash('Hasło zostało zmienione.', 'success');
        header('Location: /profil');
        exit;
    }
}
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
            $this->setFlash('Musisz być zalogowany, aby zobaczyć swoje konto.');
            header('Location: /login');
            exit;
        }
    }

    public function show(): void
    {
        $userId = (int)$_SESSION['user']['id'];
        $pdo = Database::get();

        $stmt = $pdo->prepare('SELECT name, surname, email, phone FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$userId]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        $content = '
            <div class="auth-wrapper">
            <div>
            <h1>Moje konto</h1>
            ' . $this->flash() . '
            <form method="post" action="/profil">
                ' . csrfField() . '
                <label>Imię<br>
                    <input type="text" name="name" value="' . htmlspecialchars($user['name']) . '" required>
                </label><br><br>
                <label>Nazwisko<br>
                    <input type="text" name="surname" value="' . htmlspecialchars($user['surname']) . '" required>
                </label><br><br>
                <label>Telefon<br>
                    <input type="text" name="phone" value="' . htmlspecialchars($user['phone'] ?? '') . '">
                </label><br><br>
                <p>E-mail: ' . htmlspecialchars($user['email']) . ' (nieedytowalny)</p>
                <button type="submit">Zapisz zmiany</button>
            </form>

            <hr>

            <h2>Zmiana hasła</h2>
            <form method="post" action="/profil/haslo">
                ' . csrfField() . '
                <label>Aktualne hasło<br>
                    <input type="password" name="current_password" required>
                </label><br><br>
                <label>Nowe hasło<br>
                    <input type="password" name="new_password" required minlength="6">
                </label><br><br>
                <label>Powtórz nowe hasło<br>
                    <input type="password" name="new_password_confirm" required minlength="6">
                </label><br><br>
                <button type="submit">Zmień hasło</button>
            </form>

            <p><a href="/moje-rezerwacje">Powrót</a></p>
            </div>
            </div>
        ';
        view('Moje konto', $content);
    }

    public function update(): void
    {
        validateCsrf();

        $userId  = (int)$_SESSION['user']['id'];
        $name    = trim($_POST['name'] ?? '');
        $surname = trim($_POST['surname'] ?? '');
        $phone   = trim($_POST['phone'] ?? '');

        if ($name === '' || $surname === '') {
            $this->setFlash('Imię i nazwisko są wymagane.');
            header('Location: /profil');
            exit;
        }

        $pdo = Database::get();
        $stmt = $pdo->prepare('UPDATE users SET name = ?, surname = ?, phone = ? WHERE id = ?');
        $stmt->execute([$name, $surname, $phone !== '' ? $phone : null, $userId]);

        // Odswiezamy dane w sesji, zeby np. naglowek od razu pokazywal nowe imie
        $_SESSION['user']['name']    = $name;
        $_SESSION['user']['surname'] = $surname;

        $this->setFlash('Dane zostały zaktualizowane.');
        header('Location: /profil');
        exit;
    }

    public function updatePassword(): void
    {
        validateCsrf();

        $userId              = (int)$_SESSION['user']['id'];
        $currentPassword     = $_POST['current_password'] ?? '';
        $newPassword         = $_POST['new_password'] ?? '';
        $newPasswordConfirm  = $_POST['new_password_confirm'] ?? '';

        if ($currentPassword === '' || $newPassword === '' || $newPasswordConfirm === '') {
            $this->setFlash('Wypełnij wszystkie pola.');
            header('Location: /profil');
            exit;
        }

        if ($newPassword !== $newPasswordConfirm) {
            $this->setFlash('Nowe hasła nie są takie same.');
            header('Location: /profil');
            exit;
        }

        if (strlen($newPassword) < 6) {
            $this->setFlash('Nowe hasło musi mieć co najmniej 6 znaków.');
            header('Location: /profil');
            exit;
        }

        $pdo = Database::get();
        $stmt = $pdo->prepare('SELECT password FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$userId]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$user || !password_verify($currentPassword, $user['password'])) {
            $this->setFlash('Aktualne hasło jest nieprawidłowe.');
            header('Location: /profil');
            exit;
        }

        $newHash = password_hash($newPassword, PASSWORD_ARGON2ID);
        $stmt = $pdo->prepare('UPDATE users SET password = ? WHERE id = ?');
        $stmt->execute([$newHash, $userId]);

        $this->setFlash('Hasło zostało zmienione.');
        header('Location: /profil');
        exit;
    }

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
        return '<p class="error">' . $msg . '</p>';
    }
}
<?php
// ./src/Controllers/AuthController.php

namespace App\Controllers;

use App\Core\Database;
use PDO;

class AuthController
{

    // Ukazanie formularzy


    public function showLogin(): void
    {
        // Jesli jestes zalogowany to nie pokazuj logowania
        if (isset($_SESSION['user'])) {
                $this->redirectByRole($_SESSION['user']['role']);
                return;
        }

        $content = '
            <div class="auth-wrapper">
            <div>
            <h1>Logowanie</h1>
            ' . $this->flash() . '
            <form method="post" action="/login">
                ' . csrfField() . '
                <label>E-mail<br><input type="email" name="email" required></label><br><br>
                <label>Hasło<br><input type="password" name="password" required></label><br><br>
                <button type="submit">Zaloguj</button>
            </form>
            <p><a href="/register">Nie masz konta? Zarejestruj się</a></p>
            </div>
            </div>
        ';
        view('Logowanie', $content); 
    } 

    //!Czyli chodzi o to ze jak normalnie zrobil bys echo to zamiast tego dodajesz content do zmiennej i wyswietlasz ja 
    //!uzywajac funkcji view zeby zaladowalo wszystko

    public function showRegister(): void
    {
        if (isset($_SESSION['user'])) {
            $this->redirectByRole($_SESSION['user']['role']);
            return;
        }

        $content = '
            <div class="auth-wrapper">
            <div>
            <h1>Rejestracja</h1>
            ' . $this->flash() . '
            <form method="post" action="/register">
                ' . csrfField() . '
                <label>Imię<br>
                    <input type="text" name="name" required>
                </label><br><br>
                <label>Nazwisko<br>
                    <input type="text" name="surname" required>
                </label><br><br>
                <label>E-mail<br>
                    <input type="email" name="email" required>
                </label><br><br>
                <label>Telefon<br>
                    <input type="text" name="phone">
                </label><br><br>
                <label>Hasło<br>
                    <input type="password" name="password" required minlength="6">
                </label><br><br>
                <label>Powtórz hasło<br>
                    <input type="password" name="password_confirm" required>
                </label><br><br>
                <button type="submit">Zarejestruj</button>
            </form>
            <p><a href="/login">Masz już konto? Zaloguj się</a></p>
            </div>
            </div>
        ';
        view('Rejestracja', $content);
    }

    // PRZETWARZANIE FORMUALRZY

    public function login(): void
    {
        validateCsrf();

        // Limit prob logowania - blokada po 5 nieudanych probach na 5 minut
        if (!isset($_SESSION['login_attempts'])) {
            $_SESSION['login_attempts']      = 0;
            $_SESSION['login_blocked_until'] = 0;
        }

        if (time() < $_SESSION['login_blocked_until']) {
            $this->setFlash('Zbyt wiele nieudanych prób logowania. Spróbuj ponownie za kilka minut.');
            header('Location: /login');
            exit;
        }

        $email    = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($email === '' || $password === '') {
            $this->setFlash('Podaj e-mail i hasło.');
            header('Location: /login');
            exit;
        }

        $pdo = Database::get();
        $stmt = $pdo->prepare('SELECT id, name, surname, email, password, role, active FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        // Weryfikacja hasla
        if (!$user || !password_verify($password, $user['password'])) {
            $_SESSION['login_attempts']++;
            if ($_SESSION['login_attempts'] >= 5) {
                $_SESSION['login_blocked_until'] = time() + 300;
                $_SESSION['login_attempts']      = 0;
                $this->setFlash('Zbyt wiele nieudanych prób. Konto zablokowane na 5 minut.');
                header('Location: /login');
                exit;
            }
            $this->setFlash('Nieprawidłowy e-mail lub hasło.');
            header('Location: /login');
            exit;
        }

        if (!(int)$user['active']) {
            $this->setFlash('Konto jest nieaktywne.');
            header('Location: /login');
            exit;
        }

        // Udane logowanie - reset licznika
        $_SESSION['login_attempts'] = 0;

        // regeneracja sesji po zalogowaniu - taka magiczna sztuczka
        session_regenerate_id(true);

        // Przechowuj tylko wazne rzeczy ktore nie sa az tak wrazliwe (czyli np nie przechowuj hasla)
        $_SESSION['user'] = [
            'id'      => (int)$user['id'],
            'name'    => $user['name'],
            'surname' => $user['surname'],
            'email'   => $user['email'],
            'role'    => $user['role'],
        ];

        $this->redirectByRole($user['role']);
    }

    public function register(): void
    {
        validateCsrf();

        $name             = trim($_POST['name'] ?? '');
        $surname          = trim($_POST['surname'] ?? '');
        $email            = trim($_POST['email'] ?? '');
        $phone            = trim($_POST['phone'] ?? '');
        $password         = $_POST['password'] ?? '';
        $passwordConfirm  = $_POST['password_confirm'] ?? '';

        // Walidacja po stronie serwera (TAK W PDFIE !!!!!! TUTAJ!!!!)
        if ($name === '' || $surname === '' || $email === '' || $password === '') {
            $this->setFlash('Wypełnij wszystkie wymagane pola.');
            header('Location: /register');
            exit;
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->setFlash('Nieprawidłowy adres e-mail.');
            header('Location: /register');
            exit;
        }

        if ($password !== $passwordConfirm) {
            $this->setFlash('Hasła nie są takie same.');
            header('Location: /register');
            exit;
        }

        if (strlen($password) < 6) {
            $this->setFlash('Hasło musi mieć co najmniej 6 znaków.');
            header('Location: /register');
            exit;
        }

        $pdo = Database::get();

        // unikalny mail (wgl kiedys takie cos pominalem xd)
        $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            $this->setFlash('Ten e-mail jest już zajęty.');
            header('Location: /register');
            exit;
        }

        // Hashowanie hasla - Argon2id, spojnie z danymi testowymi w database.sql
        $hash = password_hash($password, PASSWORD_ARGON2ID);

        $stmt = $pdo->prepare(
            'INSERT INTO users (name, surname, email, phone, password, role, active, created_at)
             VALUES (?, ?, ?, ?, ?, ?, 1, NOW())'
        );
        $stmt->execute([$name, $surname, $email, $phone, $hash, 'client']);

        $this->setFlash('Konto utworzone. Możesz się zalogować.');
        header('Location: /login');
        exit;
    }

    public function logout(): void
    {
        // Unicestwienie sesji
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000,
                $params['path'], $params['domain'],
                $params['secure'], $params['httponly']
            );
        }
        session_destroy();

        header('Location: /login');
        exit;
    }

    // MALE POMOCNIKI

    private function redirectByRole(string $role): void
    {
        //!Te routy trzeba zmienic jezeli kiedys endpointy beda inne
        match ($role) {
            'admin'    => header('Location: /admin'),
            'employee' => header('Location: /moje-rezerwacje'),
            default    => header('Location: /moje-rezerwacje'),
        };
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
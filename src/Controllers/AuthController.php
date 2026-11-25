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
            ' . flash() . '
            <form method="post" action="/login">
                ' . csrfField() . '
                <label>E-mail<br><input type="email" name="email" required></label><br><br>
                <label>Hasło<br><input type="password" name="password" required></label><br><br>
                <button type="submit">Zaloguj</button>
            </form>
            <p>
                <a href="/register">Nie masz konta? Zarejestruj się</a>
                &nbsp;|&nbsp;
                <a href="/password-reset">Zapomniałeś hasła?</a>
            </p>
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
            ' . flash() . '
            <form method="post" action="/register">
                ' . csrfField() . '
                <label>Imię<br>
                    <input type="text" name="name" required maxlength="60">
                </label><br><br>
                <label>Nazwisko<br>
                    <input type="text" name="surname" required maxlength="60">
                </label><br><br>
                <label>E-mail<br>
                    <input type="email" name="email" required maxlength="120">
                </label><br><br>
                <label>Telefon<br>
                    <input type="text" name="phone" maxlength="20">
                </label><br><br>
                <label>Hasło<br>
                    <input type="password" name="password" required minlength="8" maxlength="200">
                </label><br><br>
                <label>Powtórz hasło<br>
                    <input type="password" name="password_confirm" required maxlength="200">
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

        $emailInput = $_POST['email'] ?? null;
        $password = $_POST['password'] ?? null;
        if (!is_string($emailInput) || !is_string($password)) {
            setFlash('Podaj prawidłowy e-mail i hasło.');
            header('Location: /login');
            exit;
        }

        $email = trim($emailInput);

        if ($email === '' || $password === '') {
            setFlash('Podaj e-mail i hasło.');
            header('Location: /login');
            exit;
        }

        $emailKey = mb_strtolower(mb_substr($email, 0, 120));
        $ip       = $_SERVER['REMOTE_ADDR'] ?? '';
        $pdo      = Database::get();

        // Limit prob logowania - blokada po 5 nieudanych probach z jednego e-maila (lub 20 z jednego IP) na 5 minut
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM login_attempts WHERE email = ? AND attempted_at > (NOW() - INTERVAL 5 MINUTE)');
        $stmt->execute([$emailKey]);
        $attemptsByEmail = (int)$stmt->fetchColumn();

        $stmt = $pdo->prepare('SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND attempted_at > (NOW() - INTERVAL 5 MINUTE)');
        $stmt->execute([$ip]);
        $attemptsByIp = (int)$stmt->fetchColumn();

        if ($attemptsByEmail >= 5 || $attemptsByIp >= 20) {
            setFlash('Zbyt wiele nieudanych prób logowania. Spróbuj ponownie za 5 minut.');
            header('Location: /login');
            exit;
        }
        
        $stmt = $pdo->prepare('SELECT id, name, surname, email, password, role, active FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        // Weryfikacja hasla
        if (!$user || !password_verify($password, $user['password'])) {
            $stmt = $pdo->prepare('INSERT INTO login_attempts (email, ip) VALUES (?, ?)');
            $stmt->execute([$emailKey, $ip]);

            if ($attemptsByEmail + 1 >= 5) {
                setFlash('Zbyt wiele nieudanych prób. Logowanie zablokowane na 5 minut.');
            } else {
                setFlash('Nieprawidłowy e-mail lub hasło.');
            }
            header('Location: /login');
            exit;
        }

        // Udane logowanie - reset licznika
        $stmt = $pdo->prepare('DELETE FROM login_attempts WHERE email = ?');
        $stmt->execute([$emailKey]);
        $pdo->exec('DELETE FROM login_attempts WHERE attempted_at < (NOW() - INTERVAL 1 DAY)');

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

        $fields = [
            'name' => $_POST['name'] ?? null,
            'surname' => $_POST['surname'] ?? null,
            'email' => $_POST['email'] ?? null,
            'phone' => $_POST['phone'] ?? null,
            'password' => $_POST['password'] ?? null,
            'password_confirm' => $_POST['password_confirm'] ?? null,
        ];
        foreach ($fields as $value) {
            if (!is_string($value)) {
                setFlash('Wypełnij formularz poprawnymi danymi.');
                header('Location: /register');
                exit;
            }
        }

        $name = trim($fields['name']);
        $surname = trim($fields['surname']);
        $email = trim($fields['email']);
        $phone = trim($fields['phone']);
        $password = $fields['password'];
        $passwordConfirm = $fields['password_confirm'];

        // Walidacja po stronie serwera (TAK W PDFIE !!!!!! TUTAJ!!!!)
        $errors = validateUserFields($name, $surname, $phone, $email);
        $errors = array_merge($errors, validatePassword($password));

        if ($password !== $passwordConfirm) {
            $errors[] = 'Hasła nie są takie same.';
        }

        if ($errors) {
            setFlash(implode(' ', $errors));
            header('Location: /register');
            exit;
        }

        $pdo = Database::get();

        // unikalny mail (wgl kiedys takie cos pominalem xd)
        $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            setFlash('Ten e-mail jest już zajęty.');
            header('Location: /register');
            exit;
        }

        // Hashowanie hasla - Argon2id, spojnie z danymi testowymi w database.sql
        $hash = password_hash($password, PASSWORD_ARGON2ID);

        $stmt = $pdo->prepare(
            'INSERT INTO users (name, surname, email, phone, password, role, active, created_at)
             VALUES (?, ?, ?, ?, ?, ?, 1, NOW())'
        );
        $stmt->execute([$name, $surname, $email, $phone !== '' ? $phone : null, $hash, 'client']);

        setFlash('Konto utworzone. Możesz się zalogować.', 'success');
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
            'employee' => header('Location: /pracownik/rezerwacje'),
            default    => header('Location: /moje-rezerwacje'),
        };
        exit;
    }
}
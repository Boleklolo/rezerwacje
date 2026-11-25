<?php
namespace App\Controllers;

use App\Core\Database;
use PDO;

class PasswordResetController
{
    public function showRequestForm(): void
    {
        $content = '
            <div class="auth-wrapper"><div>
            <h1>Reset hasła</h1>
                ' . flash() . '
            <form method="post" action="/password-reset/request">
                ' . csrfField() . '
                <label>E-mail<br><input type="email" name="email" required></label><br><br>
                <button type="submit">Wyślij link resetujący</button>
            </form>
            </div></div>
        ';
        view('Reset hasła', $content);
    }

    public function request(): void
    {
        validateCsrf();

        $emailInput = $_POST['email'] ?? null;
        if (!is_string($emailInput)) {
            setFlash('Podaj poprawny e-mail.', 'error');
            header('Location: /password-reset');
            exit;
        }

        $email = trim($emailInput);        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            setFlash('Podaj poprawny e-mail', 'error');
            header('Location: /password-reset');
            exit;
        }

        $pdo = Database::get();
        $stmt = $pdo->prepare('SELECT id, name FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user) {
            $stmtDelOld = $pdo->prepare('DELETE FROM password_resets WHERE user_id = ?');
            $stmtDelOld->execute([(int)$user['id']]);

            $token = bin2hex(random_bytes(32));
            $expires = date('Y-m-d H:i:s', time() + 3600);

            $stmtIns = $pdo->prepare('INSERT INTO password_resets (user_id, token, expires_at) VALUES (?, ?, ?)');
            $stmtIns->execute([(int)$user['id'], hash('sha256', $token), $expires]);

            $link = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http')
                . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost')
                . '/password-reset/confirm?token=' . urlencode($token);

            $logDir = dirname(__DIR__, 2) . '/storage/logs';
            @mkdir($logDir, 0755, true);
            error_log(date('[Y-m-d H:i:s] ') . "Password reset link for {$email}: {$link}" . PHP_EOL, 3, $logDir . '/reset.log');
        }

        setFlash('Jeżeli konto istnieje, link do zmiany hasła został wygenerowany.', 'success');
        header('Location: /login');
        exit;
    }

    public function showResetForm(): void
    {
        $token = is_string($_GET['token'] ?? null) ? $_GET['token'] : '';

        $content = '
            <div class="auth-wrapper"><div>
            <h1>Ustaw nowe hasło</h1>
                ' . flash() . '
            <form method="post" action="/password-reset/confirm">
                ' . csrfField() . '
                <input type="hidden" name="token" value="' . htmlspecialchars($token) . '">
                <label>Nowe hasło<br><input type="password" name="password" required minlength="8" maxlength="200"></label><br><br>
                <label>Powtórz hasło<br><input type="password" name="password_confirm" required minlength="8" maxlength="200"></label><br><br>
                <button type="submit">Zapisz</button>
            </form>
            </div></div>
        ';
        view('Nowe hasło', $content);
    }

    public function confirm(): void
    {
        validateCsrf();

        $token = $_POST['token'] ?? null;
        $password = $_POST['password'] ?? null;
        $passwordConfirm = $_POST['password_confirm'] ?? null;

        if (!is_string($token) || !is_string($password) || !is_string($passwordConfirm) || $token === '') {
            setFlash('Brak tokenu resetującego.', 'error');
            header('Location: /password-reset');
            exit;
        }

        $errors = validatePassword($password);

        if ($password !== $passwordConfirm) {
            $errors[] = 'Hasła nie są takie same.';
        }

        if ($errors) {
            setFlash(implode(' ', $errors), 'error');
            header('Location: /password-reset/confirm?token=' . urlencode($token));
            exit;
        }

        $pdo = Database::get();
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('SELECT user_id, expires_at FROM password_resets WHERE token = ? LIMIT 1 FOR UPDATE');
            $stmt->execute([hash('sha256', $token)]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$row || strtotime($row['expires_at']) <= time()) {
                $pdo->rollBack();
                setFlash('Token jest nieprawidłowy lub wygasł.', 'error');
                header('Location: /password-reset');
                exit;
            }

            $newHash = password_hash($password, PASSWORD_ARGON2ID);
            $stmtUp = $pdo->prepare('UPDATE users SET password = ? WHERE id = ?');
            $stmtUp->execute([$newHash, (int)$row['user_id']]);
            $stmtDel = $pdo->prepare('DELETE FROM password_resets WHERE user_id = ?');
            $stmtDel->execute([(int)$row['user_id']]);
            $pdo->commit();
        } catch (\PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Password reset confirmation failed: ' . $e->getMessage());
            setFlash('Nie udało się zmienić hasła. Spróbuj ponownie.', 'error');
            header('Location: /password-reset');
            exit;
        }

        setFlash('Hasło zostało zaktualizowane. Możesz się zalogować.', 'success');
        header('Location: /login');
        exit;
    }
}
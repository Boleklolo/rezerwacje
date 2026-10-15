<?php
// ./src/helpers.php   

function view(string $title, string $content): void
{
    require __DIR__ . '/Views/layout.php'; // Magiczne dolaczenie css
}

function requireLogin(): void
{
    if (!isset($_SESSION['user'])) {
        header('Location: /login');
        exit;
    }
}

function requireRole(string $role): void 
{
    requireLogin();
    if ($_SESSION['user']['role'] !== $role) {
        http_response_code(403);
        exit('Brak dostępu.');
    }
}

function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrfField(): string 
{
    return '<input type="hidden" name="csrf_token" value="' . csrfToken() . '">';
}

function validateCsrf(): void 
{
    $token = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        http_response_code(403);
        exit('Nieprawidłowy token CSRF. Odśwież stronę i spróbuj ponownie.');
    }
}

// MALE POMOCNIKI

function setFlash(string $message, string $type = 'error'): void
{
    $_SESSION['flash'] = ['message' => $message, 'type' => $type];
}

function flash(): string
{
    if (empty($_SESSION['flash'])) {
        return '';
    }
    $data = $_SESSION['flash'];
    unset($_SESSION['flash']);

    if (is_string($data)) {
        $data = ['message' => $data, 'type' => 'error'];
    }

    $class = $data['type'] === 'success' ? 'success' : 'error';
    $msg   = htmlspecialchars($data['message'], ENT_QUOTES, 'UTF-8');
    return '<p class="' . $class . '">' . $msg . '</p>';
}
// WALIDACJA

function validateUserFields(string $name, string $surname, string $phone, ?string $email = null): array
{
    $errors = [];

    if (mb_strlen($name) < 2 || mb_strlen($name) > 60) {
        $errors[] = 'Imię musi mieć od 2 do 60 znaków.';
    }

    if (mb_strlen($surname) < 2 || mb_strlen($surname) > 60) {
        $errors[] = 'Nazwisko musi mieć od 2 do 60 znaków.';
    }

    if ($phone !== '' && !preg_match('/^\+?[0-9 \-]{9,20}$/', $phone)) {
        $errors[] = 'Podaj poprawny numer telefonu.';
    }

    if ($email !== null && (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 120)) {
        $errors[] = 'Podaj poprawny adres e-mail (maksymalnie 120 znaków).';
    }

    return $errors;
}

function validatePassword(string $password): array
{
    $errors = [];

    if (strlen($password) < 8 || strlen($password) > 200) {
        $errors[] = 'Hasło musi mieć od 8 do 200 znaków.';
    }

    if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
        $errors[] = 'Hasło musi zawierać literę i cyfrę.';
    }

    return $errors;
}
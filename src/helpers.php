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
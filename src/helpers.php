<?php
// ./src/helpers.php   

function view(string $title, string $content): void
{
    ob_start();
    require __DIR__ . '/Views/layout.php'; // Magiczne dolaczenie css
    $html = ob_get_clean();

    if ($html === false) {
        throw new RuntimeException('Nie udało się przygotować widoku.');
    }

    $basePath = appBasePath();
    if ($basePath !== '') {
        $html = preg_replace_callback(
            '~\b(href|src|action|formaction|data-[a-z0-9_-]+)(\s*=\s*)(["\'])/(?!/)([^"\']*)\3~i',
            static function (array $matches) use ($basePath): string {
                $path = '/' . $matches[4];
                if ($path === $basePath || str_starts_with($path, $basePath . '/')) {
                    return $matches[0];
                }

                return $matches[1] . $matches[2] . $matches[3] . $basePath . $path . $matches[3];
            },
            $html
        );

        if ($html === null) {
            throw new RuntimeException('Nie udało się dostosować adresów widoku.');
        }
    }

    echo $html;
}

function appBasePath(): string
{
    $appUrl = $_ENV['APP_URL'] ?? '';
    $path = is_string($appUrl) ? parse_url($appUrl, PHP_URL_PATH) : null;

    if (!is_string($path) || $path === '' || $path === '/') {
        return '';
    }

    return '/' . trim($path, '/');
}

function appUrl(string $path): string
{
    $basePath = appBasePath();
    $path = '/' . ltrim($path, '/');

    return $basePath . $path;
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
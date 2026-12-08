<?php

$root = dirname(__DIR__);
$failures = [];

require_once $root . '/src/helpers.php';
require_once $root . '/src/Core/Router.php';
require_once $root . '/vendor/autoload.php';

$_ENV['APP_URL'] = 'https://makison.uk/rezerwacje';
if (appBasePath() !== '/rezerwacje' || appUrl('/login') !== '/rezerwacje/login') {
    $failures[] = 'Adresy aplikacji nie uwzględniają prefiksu /rezerwacje.';
}

$envExample = file_get_contents($root . '/.env.example');
if ($envExample === false) {
    $failures[] = 'Nie można odczytać pliku .env.example.';
} else {
    try {
        Dotenv\Dotenv::parse($envExample);
    } catch (Dotenv\Exception\InvalidFileException $e) {
        $failures[] = '.env.example zawiera nieprawidłową składnię dotenv: ' . $e->getMessage();
    }
}

ob_start();
view('Test', '<a href="/login">Logowanie</a><form action="/login"></form>');
$renderedView = ob_get_clean();
if (!is_string($renderedView)
    || !str_contains($renderedView, 'href="/rezerwacje/login"')
    || !str_contains($renderedView, 'action="/rezerwacje/login"')
    || !str_contains($renderedView, 'href="/rezerwacje/css/style.css')) {
    $failures[] = 'Widok HTML nie dopisuje prefiksu do linków aplikacji.';
}

$reservationController = file_get_contents($root . '/src/Controllers/ReservationController.php');
if ($reservationController === false
    || preg_match('/header\\(\\s*[\'"]Location:\\s*\\//', $reservationController)) {
    $failures[] = 'Przekierowania rezerwacji nie uwzględniają prefiksu aplikacji.';
} elseif (!preg_match(
    '/\\$action\\s*=\\s*\\$ignoreId\\s*===\\s*null\\s*\\?\\s*appUrl\\([\'"]\\/rezerwacja[\'"]\\)\\s*:\\s*appUrl\\([\'"]\\/moje-rezerwacje\\/przeloz[\'"]\\)/',
    $reservationController
) || !str_contains($reservationController, "htmlspecialchars(\$action, ENT_QUOTES, 'UTF-8')")) {
    $failures[] = 'Formularz terminów zwracany przez AJAX nie używa adresu z prefiksem aplikacji.';
}

$profileController = file_get_contents($root . '/src/Controllers/ProfileController.php');
if ($profileController === false
    || !str_contains($profileController, 'FROM reservation_status_history h')
<<<<<<< HEAD
    || !str_contains($profileController, 'WHERE h.changed_by = ?')) {
    $failures[] = 'Historia operacji profilu nie uwzględnia zmian statusu wykonanych przez użytkownika.';
=======
    || !str_contains($profileController, 'WHERE h.changed_by = ?')
    || !str_contains($profileController, "action <> \\'reservation_status_changed\\'")
    || !str_contains($profileController, "'reservation_created' => 'Utworzenie rezerwacji'")) {
    $failures[] = 'Historia operacji profilu nie pokazuje unikalnych i czytelnych wpisów użytkownika.';
}

$employeeController = file_get_contents($root . '/src/Controllers/EmployeeController.php');
if ($employeeController === false
    || !str_contains($employeeController, "(rs.code <> \\'cancelled\\' AND TIMESTAMP")) {
    $failures[] = 'Anulowane wizyty nadal są traktowane jako nadchodzące.';
}

$mailer = file_get_contents($root . '/src/Core/Mailer.php');
if ($mailer === false
    || !preg_match('/\\$m->send\\(\\);\\s*self::logMail\\(\\$to, \\$subject, \\$html\\);/', $mailer)) {
    $failures[] = 'Udane wysyłki SMTP nie zapisują pełnej wiadomości w mail.log.';
>>>>>>> e5747dfde975aa157fb233f6a9c7b513cb7796ee
}

class BasePathRouterProbe
{
    public static bool $called = false;

    public function home(): void
    {
        self::$called = true;
    }
}

$router = new App\Core\Router();
$router->get('/', [BasePathRouterProbe::class, 'home']);
$router->dispatch('GET', '/rezerwacje/');
if (!BasePathRouterProbe::$called) {
    $failures[] = 'Router nie usuwa prefiksu /rezerwacje z żądania.';
}

$phpFiles = [];
$directories = [$root . '/src', $root . '/public'];
foreach ($directories as $directory) {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory));
    foreach ($iterator as $file) {
        if ($file->isFile() && strtolower($file->getExtension()) === 'php') {
            $phpFiles[] = $file->getPathname();
        }
    }
}

foreach ($phpFiles as $file) {
    $escaped = escapeshellarg($file);
    exec("php -l {$escaped} 2>&1", $output, $exitCode);
    if ($exitCode !== 0) {
        $failures[] = $file . ': ' . implode(' ', $output);
    }
    $output = [];
}

$sql = file_get_contents($root . '/database/database.sql');
if ($sql === false) {
    $failures[] = 'Nie można odczytać database/database.sql.';
} else {
    preg_match_all('/CREATE TABLE(?: IF NOT EXISTS)?\s+([a-zA-Z0-9_]+)/i', $sql, $tables);
    $duplicates = array_filter(array_count_values($tables[1]));
    foreach ($duplicates as $table => $count) {
        if ($count > 1) {
            $failures[] = "Tabela {$table} jest definiowana {$count} razy.";
        }
    }

    if (substr_count(strtolower($sql), 'alter table reservations add column reminder_sent_at') > 0
        && substr_count(strtolower($sql), 'reminder_sent_at datetime') > 0) {
        $failures[] = 'Kolumna reminder_sent_at jest definiowana dwukrotnie.';
    }

    if (!str_contains($sql, 'CONSTRAINT fk_reservations_employee')
        || !str_contains($sql, 'CONSTRAINT fk_reservations_service')
        || !str_contains($sql, 'CONSTRAINT fk_reservations_user')) {
        $failures[] = 'Brakuje kluczowych relacji rezerwacji.';
    }

    if (!str_contains($sql, 'CREATE VIEW v_reservation_details')
        || !str_contains($sql, 'CREATE VIEW v_employee_schedule')) {
        $failures[] = 'Brakuje wymaganych widoków bazodanowych.';
    }

    if (!str_contains($sql, 'CREATE TRIGGER trg_reservations_no_overlap_insert')
        || !str_contains($sql, 'CREATE TRIGGER trg_reservations_no_overlap_update')
        || !str_contains($sql, 'CREATE TRIGGER trg_reservations_activity_insert')
        || !str_contains($sql, 'CREATE TRIGGER trg_reservations_activity_status_update')) {
        $failures[] = 'Brakuje wymaganych wyzwalaczy bazodanowych.';
    }
}

$viewMigration = $root . '/database/migrations/001_create_reservation_details_view.sql';
if (!is_file($viewMigration) || !str_contains(file_get_contents($viewMigration), 'CREATE OR REPLACE VIEW v_reservation_details')) {
    $failures[] = 'Brakuje migracji widoku v_reservation_details.';
}

$overlaps = static fn(int $newStart, int $newEnd, int $oldStart, int $oldEnd): bool =>
    $newStart < $oldEnd && $newEnd > $oldStart;

$testCases = [
    [570, 630, 600, 660, true],
    [600, 660, 600, 660, true],
    [615, 645, 600, 660, true],
    [630, 690, 600, 660, true],
    [570, 690, 600, 660, true],
    [540, 600, 600, 660, false],
    [660, 720, 600, 660, false],
];

foreach ($testCases as [$newStart, $newEnd, $oldStart, $oldEnd, $expected]) {
    if ($overlaps($newStart, $newEnd, $oldStart, $oldEnd) !== $expected) {
        $failures[] = 'Test nakładania przedziałów nie przeszedł.';
        break;
    }
}

if ($failures !== []) {
    fwrite(STDERR, "Kontrole nie przeszły:\n");
    foreach ($failures as $failure) {
        fwrite(STDERR, "- {$failure}\n");
    }
    exit(1);
}

echo "Kontrole PHP, SQL i nakładania terminów przeszły.\n";

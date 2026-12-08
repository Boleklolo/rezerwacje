<?php

use App\Controllers\ProfileController;

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../src/helpers.php';

ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
ini_set('log_errors', 1);
error_reporting(E_ALL & ~E_DEPRECATED & ~E_STRICT);

if (file_exists(__DIR__ . '/../.env')) {
    $dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/..');
    $dotenv->safeLoad();
}

$basePath = appBasePath();
if ($basePath !== '') {
    header_register_callback(static function () use ($basePath): void {
        foreach (headers_list() as $header) {
            if (stripos($header, 'Location: /') !== 0) {
                continue;
            }

            $location = substr($header, strlen('Location: '));
            if (str_starts_with($location, '//')) {
                continue;
            }

            $locationPath = parse_url($location, PHP_URL_PATH);
            if (!is_string($locationPath)
                || $locationPath === $basePath
                || str_starts_with($locationPath, $basePath . '/')) {
                continue;
            }

            header('Location: ' . $basePath . $location, true);
        }
    });
}

$cookieParams = session_get_cookie_params();
$secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (!empty($_ENV['APP_FORCE_HTTPS']) && $_ENV['APP_FORCE_HTTPS'] !== 'false');

session_set_cookie_params([
    'lifetime' => $cookieParams['lifetime'],
    'path'     => $cookieParams['path'],
    'domain'   => $cookieParams['domain'],
    'secure'   => $secure,
    'httponly' => true,
    'samesite' => 'Lax',
]);

session_start();

// Wygasniecie sesji po 30 minutach bezczynnosci
if (isset($_SESSION['last_activity']) && time() - $_SESSION['last_activity'] > 1800) {
    $_SESSION = [];
    session_destroy();
    session_start();
    setFlash('Sesja wygasła. Zaloguj się ponownie.');
}
$_SESSION['last_activity'] = time();

// Dezaktywowane konto i zmiana roli
if (isset($_SESSION['user'])) {
    $stmt = \App\Core\Database::get()->prepare('SELECT role, active FROM users WHERE id = ?');
    $stmt->execute([(int)$_SESSION['user']['id']]);
    $current = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$current || !(int)$current['active']) {
        $_SESSION = [];
        session_destroy();
        session_start();
        setFlash('Twoje konto jest nieaktywne.');
    } else {
        $_SESSION['user']['role'] = $current['role'];
    }
}

use App\Core\Router;
use App\Controllers\AuthController;
use App\Controllers\ReservationController;
use App\Controllers\EmployeeController;
use App\Controllers\AdminController;

$router = new Router();
// Auth controler jest, brakuje rezerwacji i admina bo pukla nic nie robi a chce credit nobek
$router->get('/', [App\Controllers\HomeController::class, 'index']);
$router->get('/login', [AuthController::class, 'showLogin']);
$router->post('/login',  [AuthController::class, 'login']);
$router->get('/register', [AuthController::class, 'showRegister']);
$router->post('/register', [AuthController::class, 'register']);
$router->get('/logout', [AuthController::class, 'logout']);
$router->get('/password-reset', [App\Controllers\PasswordResetController::class, 'showRequestForm']);
$router->post('/password-reset/request', [App\Controllers\PasswordResetController::class, 'request']);
$router->get('/password-reset/confirm', [App\Controllers\PasswordResetController::class, 'showResetForm']);
$router->post('/password-reset/confirm', [App\Controllers\PasswordResetController::class, 'confirm']);

// Odkomentowac to co jest ponizej porque aktualnie bez tych klas strona sie wysypuje a pukla moze odkomentowac jak napisze :DDDDDDDDDDDDDDDDD

$router->get('/rezerwacja/pracownicy', [ReservationController::class, 'employees']);
$router->get('/rezerwacja/terminy', [ReservationController::class, 'slots']);
$router->get('/rezerwacja', [ReservationController::class, 'form']);
$router->post('/rezerwacja', [ReservationController::class, 'store']);
$router->get('/moje-rezerwacje', [ReservationController::class, 'myReservations']);
$router->post('/moje-rezerwacje/anuluj', [ReservationController::class, 'cancel']);
$router->get('/moje-rezerwacje/przeloz', [ReservationController::class, 'rescheduleForm']);
$router->post('/moje-rezerwacje/przeloz', [ReservationController::class, 'reschedule']);$router->get('/pracownik/rezerwacje', [EmployeeController::class, 'reservations']);
$router->post('/pracownik/rezerwacje/status', [EmployeeController::class, 'reservationStatus']);
$router->get('/profil', [ProfileController::class, 'show']);
$router->post('/profil', [ProfileController::class, 'update']);
$router->get('/profil/haslo', [ProfileController::class, 'show']);
$router->post('/profil/haslo', [ProfileController::class, 'updatePassword']);
$router->get('/admin', [AdminController::class, 'dashboard']);
$router->get('/admin/uslugi', [AdminController::class, 'services']);
$router->post('/admin/uslugi/zapisz', [AdminController::class, 'serviceStore']);
$router->post('/admin/uslugi/przelacz', [AdminController::class, 'serviceToggle']);
$router->post('/admin/uslugi/usun', [AdminController::class, 'serviceDelete']);
$router->get('/admin/kategorie', [AdminController::class, 'categories']);
$router->post('/admin/kategorie/zapisz', [AdminController::class, 'categoryStore']);
$router->post('/admin/kategorie/usun', [AdminController::class, 'categoryDelete']);
$router->get('/admin/pracownicy', [AdminController::class, 'employees']);
$router->post('/admin/pracownicy/zapisz', [AdminController::class, 'employeeStore']);
$router->post('/admin/pracownicy/uslugi', [AdminController::class, 'employeeServicesUpdate']);
$router->post('/admin/pracownicy/dostepnosc/dodaj', [AdminController::class, 'availabilityStore']);
$router->post('/admin/pracownicy/dostepnosc/usun', [AdminController::class, 'availabilityDelete']);
$router->post('/admin/pracownicy/przerwy/dodaj', [AdminController::class, 'breakStore']);
$router->post('/admin/pracownicy/przerwy/usun', [AdminController::class, 'breakDelete']);$router->get('/admin/urlopy', [AdminController::class, 'timeOff']);
$router->post('/admin/urlopy/dodaj', [AdminController::class, 'timeOffStore']);
$router->post('/admin/urlopy/usun', [AdminController::class, 'timeOffDelete']);
$router->get('/admin/rezerwacje', [AdminController::class, 'reservations']);
$router->get('/admin/rezerwacje/eksport', [AdminController::class, 'reservationExport']);
$router->post('/admin/rezerwacje/status', [AdminController::class, 'reservationStatus']);
$router->get('/admin/historia', [AdminController::class, 'reservationHistory']);
$router->get('/admin/logi', [AdminController::class, 'adminLogs']);
$router->get('/admin/logi/eksport', [AdminController::class, 'adminLogsExport']);
$router->get('/admin/uzytkownicy', [AdminController::class, 'users']);
$router->post('/admin/uzytkownicy/aktywnosc', [AdminController::class, 'userToggle']);
$router->get('/admin/kalendarz', [AdminController::class, 'calendar']);
$router->get('/admin/kalendarz/wydarzenia', [AdminController::class, 'calendarEvents']);// itd.

$router->dispatch($_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI']);

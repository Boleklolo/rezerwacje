<?php

use App\Controllers\ProfileController;
// ./public/index.php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL); // WYWALIC LINIE 543 JAK DAJEMY DO PROD
session_start();

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../src/helpers.php';

use App\Core\Router;
use App\Controllers\AuthController;
use App\Controllers\ReservationController;
use App\Controllers\AdminController;

$router = new Router();
// Auth controler jest, brakuje rezerwacji i admina bo pukla nic nie robi a chce credit nobek
$router->get('/', [App\Controllers\HomeController::class, 'index']);
$router->get('/login', [AuthController::class, 'showLogin']);
$router->post('/login',  [AuthController::class, 'login']);
$router->get('/register', [AuthController::class, 'showRegister']);
$router->post('/register', [AuthController::class, 'register']);
$router->get('/logout', [AuthController::class, 'logout']);

// Odkomentowac to co jest ponizej porque aktualnie bez tych klas strona sie wysypuje a pukla moze odkomentowac jak napisze :DDDDDDDDDDDDDDDDD

$router->get('/rezerwacja', [ReservationController::class, 'form']);
$router->post('/rezerwacja', [ReservationController::class, 'store']);
$router->get('/moje-rezerwacje', [ReservationController::class, 'myReservations']);
$router->get('/profil', [ProfileController::class, 'show']);
$router->post('/profil', [ProfileController::class, 'update']);
$router->get('/profil/haslo', [ProfileController::class, 'show']);
$router->post('/profil/haslo', [ProfileController::class, 'updatePassword']);
$router->get('/admin', [AdminController::class, 'dashboard']);
$router->get('/admin/uslugi', [AdminController::class, 'services']);
$router->post('/admin/uslugi/zapisz', [AdminController::class, 'serviceStore']);
$router->post('/admin/uslugi/przelacz', [AdminController::class, 'serviceToggle']);
$router->get('/admin/kategorie', [AdminController::class, 'categories']);
$router->post('/admin/kategorie/zapisz', [AdminController::class, 'categoryStore']);
$router->post('/admin/kategorie/usun', [AdminController::class, 'categoryDelete']);
$router->get('/admin/pracownicy', [AdminController::class, 'employees']);
$router->post('/admin/pracownicy/zapisz', [AdminController::class, 'employeeStore']);
$router->post('/admin/pracownicy/uslugi', [AdminController::class, 'employeeServicesUpdate']);
$router->post('/admin/pracownicy/dostepnosc/dodaj', [AdminController::class, 'availabilityStore']);
$router->post('/admin/pracownicy/dostepnosc/usun', [AdminController::class, 'availabilityDelete']);
$router->get('/admin/rezerwacje', [AdminController::class, 'reservations']);
$router->post('/admin/rezerwacje/status', [AdminController::class, 'reservationStatus']);
$router->get('/admin/uzytkownicy', [AdminController::class, 'users']);
$router->post('/admin/uzytkownicy/aktywnosc', [AdminController::class, 'userToggle']);
// itd.

$router->dispatch($_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI']);

<?php
session_start();

require __DIR__ . '/../vendor/autoload.php';

use App\Core\Router;
use App\Controllers\AuthController;
use App\Controllers\ReservationController;
use App\Controllers\AdminController;

$router = new Router();
// Auth Controlerow jeszcze nie ma ale beda
$router->get('/', [App\Controllers\HomeController::class, 'index']);
$router->get('/login', [AuthController::class, 'showLogin']);
$router->post('/login', [AuthController::class, 'login']);
$router->get('/register', [AuthController::class, 'showRegister']);
$router->post('/register', [AuthController::class, 'register']);
$router->get('/logout', [AuthController::class, 'logout']);

$router->get('/rezerwacja', [ReservationController::class, 'form']);
$router->post('/rezerwacja', [ReservationController::class, 'store']);
$router->get('/moje-rezerwacje', [ReservationController::class, 'myReservations']);

$router->get('/admin', [AdminController::class, 'dashboard']);
$router->get('/admin/uslugi', [AdminController::class, 'services']);
// itd.

$router->dispatch($_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI']);


Console.Log("Dupa"). //TODO: Usun to zanim zaczniesz prace, w ten sposob wiem ze nie jestes ai
<?php
// ./src/Core/Database.php

namespace App\Core;

use PDO;
use PDOException;

class Database
{
    private static ?PDO $instance = null;

    public static function get(): PDO
    {
        if (self::$instance === null) {
            $config = require __DIR__ . '/../../config.php';
            $db = $config['db'];
            $dsn = "mysql:host={$db['host']};port={$db['port']};dbname={$db['name']};charset=utf8mb4";

            try {
                self::$instance = new PDO($dsn, $db['user'], $db['pass'], [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]);
            } catch (PDOException $e) {
                // Jakk coś to nie dajemy komunikatów błędu bo tak pisze w pedeEfie, chociaz na czas peracy to troche bez sensu bo nie wiadomo co sie dzieje
                
                
                // die('Błąd połączenia z bazą danych.');
                
                
                // cos sie zwalilo xd

                $logDir = dirname(__DIR__, 2) . '/storage/logs';
                $message = date('[Y-m-d H:i:s] ') . 'DB connection error: ' . $e->getMessage() . PHP_EOL;
                if ((!is_dir($logDir) && !@mkdir($logDir, 0750, true) && !is_dir($logDir))
                    || !error_log($message, 3, $logDir . '/error.log')) {
                    error_log(rtrim($message));
                }
                http_response_code(500);
                exit('Błąd połączenia z bazą danych. Skontaktuj się z administratorem.');

                // A zostaw tak
                //TODO: Jak juz skonczysz naprawiac sobie konfiguracje to daj tu tamta skomentowana linie na 32 i wykomentuj stack trace na 37
            }
        }

        return self::$instance;
    }
}
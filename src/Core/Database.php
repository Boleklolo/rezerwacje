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
            $dsn = "mysql:host={$db['host']};dbname={$db['name']};charset=utf8mb4";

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

                error_log($e->getMessage());
                die('Błąd połączenia z bazą danych. Spróbuj ponownie później.'); // juz sie nic nie zwalilo, naprawione, daje komunikat w razie wysypania bazy jak powinno. 

                // A zostaw tak
                //TODO: Jak juz skonczysz naprawiac sobie konfiguracje to daj tu tamta skomentowana linie na 32 i wykomentuj stack trace na 37
            }
        }

        return self::$instance;
    }
}
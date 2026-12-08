<?php
// ./src/Core/Mailer.php

namespace App\Core;

use PDO;
use PHPMailer\PHPMailer\PHPMailer;

class Mailer
{
    public static function baseUrl(): string
    {
        return (require __DIR__ . '/../../config.php')['app_url'];
    }

    public static function send(string $to, string $subject, string $html): bool
    {
        $mail = (require __DIR__ . '/../../config.php')['mail'];

        // Bez SMTP nic nie wychodzi, maile laduja w logu
        if ($mail['host'] === '') {
            return self::logMail($to, $subject, $html);
        }

        try {
            $m = new PHPMailer(true);
            $m->isSMTP();
            $m->Host = $mail['host'];
            $m->Port = $mail['port'];
            $m->SMTPAuth = $mail['user'] !== '';
            $m->Username = $mail['user'];
            $m->Password = $mail['pass'];
            $m->SMTPSecure = $mail['secure'];
            $m->CharSet = 'UTF-8';
            $m->setFrom($mail['from'], $mail['from_name']);
            $m->addAddress($to);
            $m->isHTML(true);
            $m->Subject = $subject;
            $m->Body = $html;
            $m->AltBody = strip_tags(str_replace(['<br>', '</p>'], "\n", $html));
            $m->send();
            self::logMail($to, $subject, $html);
            return true;
        } catch (\Throwable $e) {
            self::logMail($to, $subject, $html);
            self::logError('Mail send failed: ' . $e->getMessage());
            return false;
        }
    }

    // Mail do klienta o rezerwacji, $type: created / rescheduled / confirmed / cancelled / reminder
    public static function reservation(int $reservationId, string $type): bool
    {
        $texts = [
            'created' => ['Rezerwacja złożona', 'Twoja rezerwacja została zapisana i czeka na potwierdzenie przez pracownika.'],
            'rescheduled' => ['Rezerwacja przełożona', 'Termin Twojej rezerwacji został zmieniony i czeka na ponowne potwierdzenie przez pracownika.'],
            'confirmed' => ['Rezerwacja potwierdzona', 'Pracownik potwierdził Twoją rezerwację.'],
            'cancelled' => ['Rezerwacja anulowana', 'Twoja rezerwacja została anulowana.'],
            'reminder' => ['Przypomnienie o wizycie', 'Przypominamy o zbliżającej się wizycie.'],
        ];
        if (!isset($texts[$type])) {
            return false;
        }

        // Blad maila nie moze wywrocic rezerwacji, wiec lapiemy wszystko
        try {
            $stmt = Database::get()->prepare('
                SELECT r.reservation_date, r.start_time, r.end_time, r.price_at_booking,
                       s.name AS service_name,
                       c.name AS client_name, c.email AS client_email,
                       eu.name AS employee_name, eu.surname AS employee_surname
                FROM reservations r
                JOIN services s ON s.id = r.service_id
                JOIN users c ON c.id = r.user_id
                JOIN employees e ON e.id = r.employee_id
                JOIN users eu ON eu.id = e.user_id
                WHERE r.id = ?
            ');
            $stmt->execute([$reservationId]);
            $r = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$r) {
                return false;
            }

            [$subject, $intro] = $texts[$type];
            $date = \DateTime::createFromFormat('!Y-m-d', $r['reservation_date']);
            $html = '<p>Cześć ' . htmlspecialchars($r['client_name']) . ',</p>'
                . '<p>' . $intro . '</p>'
                . '<p>Usługa: ' . htmlspecialchars($r['service_name']) . '<br>'
                . 'Pracownik: ' . htmlspecialchars($r['employee_name'] . ' ' . $r['employee_surname']) . '<br>'
                . 'Termin: ' . $date->format('d.m.Y') . ', ' . substr($r['start_time'], 0, 5) . '-' . substr($r['end_time'], 0, 5) . '<br>'
                . 'Cena: ' . number_format((float)$r['price_at_booking'], 2, ',', ' ') . ' zł</p>';

            return self::send($r['client_email'], $subject, $html);
        } catch (\Throwable $e) {
            self::logError('Reservation mail failed: ' . $e->getMessage());
            return false;
        }
    }

    private static function logError(string $message): void
    {
        $logDir = dirname(__DIR__, 2) . '/storage/logs';
        $line = date('[Y-m-d H:i:s] ') . $message . PHP_EOL;
        if ((!is_dir($logDir) && !@mkdir($logDir, 0750, true) && !is_dir($logDir))
            || !error_log($line, 3, $logDir . '/error.log')) {
            error_log(rtrim($line));
        }
    }

    private static function logMail(string $to, string $subject, string $html): bool
    {
        return self::appendMailLog("Mail do {$to}: {$subject}" . PHP_EOL . $html);
    }

    private static function appendMailLog(string $entry): bool
    {
        $logDir = dirname(__DIR__, 2) . '/storage/logs';
        if (!is_dir($logDir) && !@mkdir($logDir, 0750, true) && !is_dir($logDir)) {
            self::logError('Mail logging failed: cannot create storage/logs.');
            return false;
        }

        $logFile = $logDir . '/mail.log';
        $entry = date('[Y-m-d H:i:s] ') . $entry . PHP_EOL;
        if (@file_put_contents($logFile, $entry, FILE_APPEND | LOCK_EX) === false) {
            self::logError('Mail logging failed: cannot write storage/logs/mail.log.');
            return false;
        }

        if (!@chmod($logFile, 0600)) {
            self::logError('Mail logging warning: cannot restrict storage/logs/mail.log permissions.');
        }

        return true;
    }
}
<?php
// ./bin/reminders.php - odpalac z crona co kilka minut

use App\Core\Database;
use App\Core\Mailer;

require __DIR__ . '/../vendor/autoload.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

if (file_exists(__DIR__ . '/../.env')) {
    Dotenv\Dotenv::createImmutable(__DIR__ . '/..')->safeLoad();
}

$pdo = Database::get();
$due = $pdo->query("
    SELECT r.id
    FROM reservations r
    JOIN reservation_statuses rs ON rs.id = r.status_id
    WHERE rs.code IN ('pending', 'confirmed') AND r.reminder_sent_at IS NULL
      AND TIMESTAMP(r.reservation_date, r.start_time) > NOW()
      AND TIMESTAMP(r.reservation_date, r.start_time) <= NOW() + INTERVAL 24 HOUR
")->fetchAll(PDO::FETCH_COLUMN);

$mark = $pdo->prepare('UPDATE reservations SET reminder_sent_at = NOW() WHERE id = ? AND reminder_sent_at IS NULL');
$unmark = $pdo->prepare('UPDATE reservations SET reminder_sent_at = NULL WHERE id = ?');
$sent = 0;
foreach ($due as $id) {
    // Najpierw oznaczamy, zeby dwa nakladajace sie uruchomienia nie wyslaly tego samego
    $mark->execute([(int)$id]);
    if ($mark->rowCount() !== 1) {
        continue;
    }
    if (Mailer::reservation((int)$id, 'reminder')) {
        $sent++;
    } else {
        $unmark->execute([(int)$id]);
    }
}

echo "Wyslano przypomnien: {$sent}" . PHP_EOL;
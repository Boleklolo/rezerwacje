<?php

$root = dirname(__DIR__);
$failures = [];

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

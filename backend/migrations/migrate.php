<?php
declare(strict_types=1);

// Forward-only migration runner. Applies every *.sql file in this directory
// in alphabetical order. Each file must be idempotent (IF NOT EXISTS etc.).

$dbPath = __DIR__ . '/../db/notes.sqlite';
if (!is_dir(dirname($dbPath))) {
    mkdir(dirname($dbPath), 0775, true);
}

$pdo = new PDO('sqlite:' . $dbPath, null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);
$pdo->exec('PRAGMA foreign_keys = ON');

$files = glob(__DIR__ . '/*.sql') ?: [];
sort($files);

foreach ($files as $file) {
    $sql = file_get_contents($file);
    if ($sql === false) {
        fwrite(STDERR, "Failed to read {$file}\n");
        exit(1);
    }
    $pdo->exec($sql);
    echo 'Applied: ' . basename($file) . PHP_EOL;
}

echo 'Migrations complete.' . PHP_EOL;

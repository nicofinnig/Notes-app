<?php
declare(strict_types=1);

// Dev seed. Creates admin/alice/bob and a couple of sample notes (one of
// which alice shares with bob).

$dbPath = __DIR__ . '/../db/notes.sqlite';
$pdo = new PDO('sqlite:' . $dbPath, null, null, [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$pdo->exec('PRAGMA foreign_keys = ON');

$users = [
    ['admin', 'admin',    'admin'],
    ['alice', 'alice123', 'user'],
    ['bob',   'bob123',   'user'],
];

$insertUser = $pdo->prepare(
    'INSERT OR IGNORE INTO users (username, password_hash, role) VALUES (:u, :p, :r)'
);

foreach ($users as [$username, $password, $role]) {
    $insertUser->execute([
        ':u' => $username,
        ':p' => password_hash($password, PASSWORD_DEFAULT),
        ':r' => $role,
    ]);
}

$alice = $pdo->query("SELECT id FROM users WHERE username = 'alice'")->fetch();
$bob   = $pdo->query("SELECT id FROM users WHERE username = 'bob'")->fetch();

if ($alice && $bob) {
    $hasNotes = (int) $pdo
        ->query("SELECT COUNT(*) FROM notes WHERE user_id = {$alice['id']}")
        ->fetchColumn();

    if ($hasNotes === 0) {
        $insertNote = $pdo->prepare(
            'INSERT INTO notes (user_id, title, content) VALUES (:uid, :t, :c)'
        );

        $insertNote->execute([
            ':uid' => $alice['id'],
            ':t'   => 'Alice private note',
            ':c'   => 'Only Alice can see this.',
        ]);

        $insertNote->execute([
            ':uid' => $alice['id'],
            ':t'   => 'Shared with Bob',
            ':c'   => 'Alice shares this note with Bob.',
        ]);
        $sharedNoteId = (int) $pdo->lastInsertId();

        $pdo->prepare('INSERT INTO note_shares (note_id, shared_with_user_id) VALUES (:nid, :uid)')
            ->execute([':nid' => $sharedNoteId, ':uid' => $bob['id']]);

        $insertNote->execute([
            ':uid' => $bob['id'],
            ':t'   => 'Bob first note',
            ':c'   => 'Hello from Bob.',
        ]);
    }
}

echo 'Seed complete.' . PHP_EOL;
echo 'Logins: admin/admin, alice/alice123, bob/bob123' . PHP_EOL;

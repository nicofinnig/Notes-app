<?php
declare(strict_types=1);

/**
 * Admin user CRUD. Every route here is gated by requireAdmin().
 *
 * Two lockout protections worth knowing about:
 *   1. The last admin can't demote themselves to 'user'.
 *   2. The last admin can't be deleted (and admins can't delete themselves
 *      regardless of role count).
 *
 * Without these you can trivially lock the system out of admin access.
 */

// GET /api/users. List every user (admin).
function listUsers(): void
{
    requireAdmin();
    $rows = db()
        ->query('SELECT id, username, role, created_at FROM users ORDER BY username ASC')
        ->fetchAll();
    jsonOut(['users' => $rows]);
}

// POST /api/users. Create a user (admin).
function createUser(): void
{
    requireAdmin();
    $body     = jsonIn();
    $username = trim((string) ($body['username'] ?? ''));
    $password = (string) ($body['password'] ?? '');
    $role     = (string) ($body['role'] ?? 'user');

    if ($username === '' || $password === '') {
        jsonErr('Username and password are required', 400);
    }
    if (!in_array($role, ['admin', 'user'], true)) {
        jsonErr('Invalid role', 400);
    }
    if (strlen($password) < 4) {
        jsonErr('Password must be at least 4 characters', 400);
    }

    try {
        // Insert new user with hashed password.
        $stmt = db()->prepare('INSERT INTO users (username, password_hash, role) VALUES (:u, :p, :r)');
        $stmt->execute([
            ':u' => $username,
            ':p' => password_hash($password, PASSWORD_DEFAULT),
            ':r' => $role,
        ]);
        $id = (int) db()->lastInsertId();
    } catch (PDOException $e) {
        // Sniff the message for the SQLite UNIQUE violation. Not the prettiest
        // but it avoids a SELECT-then-INSERT race that would otherwise need
        // a transaction to fix.
        if (str_contains($e->getMessage(), 'UNIQUE')) {
            jsonErr('Username already taken', 409);
        }
        jsonErr('Failed to create user', 500);
    }

    jsonOut(['user' => findUser($id)], 201);
}

// PUT /api/users/:id. Update username / password / role (admin).
function updateUser(int $id): void
{
    $sessionId = requireAdmin();
    $existing  = findUser($id);
    if ($existing === null) {
        jsonErr('User not found', 404);
    }

    $body     = jsonIn();
    $username = isset($body['username']) ? trim((string) $body['username']) : null;
    $password = isset($body['password']) ? (string) $body['password'] : null;
    $role     = isset($body['role']) ? (string) $body['role'] : null;

    if ($username === '') {
        jsonErr('Username cannot be empty', 400);
    }
    if ($password !== null && strlen($password) < 4) {
        jsonErr('Password must be at least 4 characters', 400);
    }
    if ($role !== null && !in_array($role, ['admin', 'user'], true)) {
        jsonErr('Invalid role', 400);
    }

    // Lockout guard: don't let the last remaining admin demote themselves.
    if ($id === $sessionId && $role === 'user' && $existing['role'] === 'admin' && adminCount() <= 1) {
        jsonErr('Cannot demote the only remaining admin', 400);
    }

    $sets   = [];
    $params = [':id' => $id];
    if ($username !== null) {
        $sets[]      = 'username = :u';
        $params[':u'] = $username;
    }
    if ($password !== null) {
        $sets[]      = 'password_hash = :p';
        $params[':p'] = password_hash($password, PASSWORD_DEFAULT);
    }
    if ($role !== null) {
        $sets[]      = 'role = :r';
        $params[':r'] = $role;
    }

    if ($sets !== []) {
        try {
            // Dynamic UPDATE. Only the columns the caller actually provided.
            $stmt = db()->prepare('UPDATE users SET ' . implode(', ', $sets) . ' WHERE id = :id');
            $stmt->execute($params);
        } catch (PDOException $e) {
            if (str_contains($e->getMessage(), 'UNIQUE')) {
                jsonErr('Username already taken', 409);
            }
            jsonErr('Failed to update user', 500);
        }
    }

    jsonOut(['user' => findUser($id)]);
}

// DELETE /api/users/:id. Delete a user (admin).
function deleteUser(int $id): void
{
    $sessionId = requireAdmin();
    $existing  = findUser($id);
    if ($existing === null) {
        jsonErr('User not found', 404);
    }
    // Self-delete is always blocked. 
    if ($id === $sessionId) {
        jsonErr('You cannot delete your own account', 400);
    }
    // Same lockout logic as in update. Never lose the last admin.
    if ($existing['role'] === 'admin' && adminCount() <= 1) {
        jsonErr('Cannot delete the only remaining admin', 400);
    }

    // CASCADE drops the user's notes and shares.
    $stmt = db()->prepare('DELETE FROM users WHERE id = :id');
    $stmt->execute([':id' => $id]);
    noContent();
}

// Fetch a user by id (no password_hash), or null.
function findUser(int $id): ?array
{
    // User row without password_hash. 
    $stmt = db()->prepare('SELECT id, username, role, created_at FROM users WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch();
    return $row ?: null;
}

// Count of admin users.
function adminCount(): int
{
    return (int) db()->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();
}

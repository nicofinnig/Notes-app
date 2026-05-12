<?php
declare(strict_types=1);

/**
 * Auth helpers + login/logout/me routes.
 *
 * Session shape: $_SESSION['user_id'] (int) and $_SESSION['role'] (string).
 * 
 */

// -----------------------------------------------------------------------------
// Session helpers. Used by every protected route.
// -----------------------------------------------------------------------------

// Session user id, or null.
function currentUserId(): ?int
{
    return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
}

// Session role, or null.
function currentRole(): ?string
{
    return $_SESSION['role'] ?? null;
}

// Session user id, or 401.
function requireUser(): int
{
    $id = currentUserId();
    if ($id === null) {
        jsonErr('Unauthorized', 401);
    }
    return $id;
}

// Session user id if admin, otherwise 401 / 403.
function requireAdmin(): int
{
    $id = requireUser();
    if (currentRole() !== 'admin') {
        jsonErr('Forbidden', 403);
    }
    return $id;
}

// -----------------------------------------------------------------------------
// Routes
// -----------------------------------------------------------------------------

// POST /api/login. Verify credentials, start session.
function login(): void
{
    $body     = jsonIn();
    $username = trim((string) ($body['username'] ?? ''));
    $password = (string) ($body['password'] ?? '');

    if ($username === '' || $password === '') {
        jsonErr('Username and password are required', 400);
    }

    // Look up user by username (need password_hash for verify).
    $stmt = db()->prepare('SELECT id, username, password_hash, role FROM users WHERE username = :u');
    $stmt->execute([':u' => $username]);
    $user = $stmt->fetch();

    // Same generic message for unknown user vs bad password. No username
    // enumeration. password_verify is constant-time on the hash comparison.
    if (!$user || !password_verify($password, $user['password_hash'])) {
        jsonErr('Invalid username or password', 401);
    }

    // Rotate the session id on privilege change to prevent session fixation.
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['role']    = $user['role'];

    jsonOut([
        'user' => [
            'id'       => (int) $user['id'],
            'username' => $user['username'],
            'role'     => $user['role'],
        ],
    ]);
}

// POST /api/logout. Destroy session, expire cookie.
function logout(): void
{
    $_SESSION = [];
    // Expire the cookie. session_destroy() doesn't do this for us, and if we leave
    // the cookie hanging around the client might keep sending it and cause confusion.
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires'  => time() - 42000,
            'path'     => $p['path'],
            'domain'   => $p['domain'],
            'secure'   => $p['secure'],
            'httponly' => $p['httponly'],
            'samesite' => $p['samesite'] ?? 'Lax',
        ]);
    }
    session_destroy();
    noContent();
}

// GET /api/me. Current session user.
function me(): void
{
    $id   = requireUser();
    // Reload the session user from the DB.
    $stmt = db()->prepare('SELECT id, username, role, created_at FROM users WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $user = $stmt->fetch();

    // Session at a user that no longer exists, or some other weird state. Kill the session and return 401.
    if (!$user) {
        $_SESSION = [];
        session_destroy();
        jsonErr('Unauthorized', 401);
    }

    jsonOut(['user' => $user]);
}

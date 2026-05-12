<?php
declare(strict_types=1);

/**
 * Front controller. Handles bootstrap,
 * defines the helpers used by every route handler, and dispatches
 * the request against a small regex route table.
 * Flat and simple. For an app this size, a class-based approach would be overkill.
 */

// Tiny .env loader (KEY=VALUE per line). No vlucas/phpdotenv
// because there's nothing else from Composer in this project.
$envPath = __DIR__ . '/../config/.env';
if (is_file($envPath)) {
    foreach (file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }
        [$k, $v] = explode('=', $line, 2);
        $_ENV[trim($k)] = trim(trim($v), "\"'");
    }
}

$env = static fn (string $k, string $default = ''): string => $_ENV[$k] ?? $default;

// CORS 
$origin = $env('CORS_ORIGIN', 'http://localhost:5173');
header('Access-Control-Allow-Origin: ' . $origin);
header('Access-Control-Allow-Credentials: true');
header('Access-Control-Allow-Headers: Content-Type');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Vary: Origin');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// Session HTTP-only cookie. The cookie is regenerated on
// successful login to mitigate session fixation.
session_name($env('SESSION_NAME', 'notes_session'));
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

// Database (SQLite). The path is configurable via env, but defaults to a file in db/.
$dbPath = __DIR__ . '/../' . $env('DB_PATH', 'db/notes.sqlite');
if (!is_dir(dirname($dbPath))) {
    mkdir(dirname($dbPath), 0775, true);
}

try {
    // SQLite connection. null, null = no user/password
    $pdo = new PDO('sqlite:' . $dbPath, null, null, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION, // throw on errors
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,       // rows as assoc arrays
        PDO::ATTR_EMULATE_PREPARES   => false,                  // real prepared statements
    ]);
    // SQLite: foreign keys are OFF by default. Turn them on per connection so
    // that ON DELETE CASCADE on notes / note_shares actually works.
    $pdo->exec('PRAGMA foreign_keys = ON');
} catch (Throwable) {
    // If the DB won't open, return a 500 with a JSON error. 
    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Database unavailable']);
    exit;
}

// Helpers used by every route handler.

// PDO accessor for route handlers.
function db(): PDO
{
    /** @var PDO $pdo */
    global $pdo;
    return $pdo;
}

// JSON response 
function jsonOut(mixed $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// JSON error response
function jsonErr(string $message, int $status = 400): never
{
    jsonOut(['error' => $message], $status);
}

// 204 No Content. 
function noContent(): never
{
    http_response_code(204);
    exit;
}

// Decoded JSON request body, [] if empty / invalid.
function jsonIn(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || $raw === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

// Route handlers, grouped by resource.
require __DIR__ . '/../src/auth.php';
require __DIR__ . '/../src/users.php';
require __DIR__ . '/../src/notes.php';


// Routing. Plain regex table. First match wins. Numeric path segments are
// captured and passed to the handler as ints (see array_map below).
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path   = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

$routes = [
    ['POST',   '#^/api/login$#',                    'login'],
    ['POST',   '#^/api/logout$#',                   'logout'],
    ['GET',    '#^/api/me$#',                       'me'],

    ['GET',    '#^/api/users$#',                    'listUsers'],
    ['POST',   '#^/api/users$#',                    'createUser'],
    ['PUT',    '#^/api/users/(\d+)$#',              'updateUser'],
    ['DELETE', '#^/api/users/(\d+)$#',              'deleteUser'],

    ['GET',    '#^/api/notes$#',                    'listNotes'],
    ['POST',   '#^/api/notes$#',                    'createNote'],
    ['GET',    '#^/api/notes/(\d+)$#',              'getNote'],
    ['PUT',    '#^/api/notes/(\d+)$#',              'updateNote'],
    ['DELETE', '#^/api/notes/(\d+)$#',              'deleteNote'],

    ['GET',    '#^/api/notes/(\d+)/shares$#',       'listShares'],
    ['POST',   '#^/api/notes/(\d+)/shares$#',       'addShare'],
    ['POST',   '#^/api/notes/(\d+)/shares/all$#',   'shareWithAll'],
    ['DELETE', '#^/api/notes/(\d+)/shares/(\d+)$#', 'removeShare'],
];

try {
    foreach ($routes as [$m, $pattern, $handler]) {
        if ($method === $m && preg_match($pattern, $path, $matches)) {
            // The first match is the full URL; drop it, keep just the captures.
            array_shift($matches);
            $handler(...array_map('intval', $matches));
            exit;
        }
    }
    jsonErr('Not found', 404);
} catch (Throwable $e) {
    // Surface the real message in dev so it shows up in the browser; clamp
    // to a generic 500 in any other environment so we don't leak stack info.
    if ($env('APP_ENV') === 'development') {
        jsonErr('Server error: ' . $e->getMessage(), 500);
    }
    jsonErr('Server error', 500);
}

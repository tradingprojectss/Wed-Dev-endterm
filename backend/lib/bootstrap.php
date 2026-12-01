<?php
declare(strict_types=1);

/**
 * bootstrap.php — included by every API endpoint.
 * Sets up: error handling, session, JSON helpers, PDO, authentication and CSRF checks.
 */

$GLOBALS['config'] = require __DIR__ . '/../config/config.php';

ini_set('display_errors', '0');            // never leak PHP errors to the client
error_reporting(E_ALL);

require_once __DIR__ . '/validation.php';

/* ---------------------------------------------------------------- JSON */

function json_out(array $data, int $status = 200): never
{
    http_response_code($status);
    echo json_encode(
        $data,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_PARTIAL_OUTPUT_ON_ERROR
    );
    exit;
}

/** Error response: {ok:false, error:"...", fields:{field:"message"}} */
function fail(string $message, int $status = 400, array $fields = []): never
{
    $out = ['ok' => false, 'error' => $message];
    if ($fields) {
        $out['fields'] = $fields;
    }
    json_out($out, $status);
}

/* ------------------------------------------------------- error handling */

set_exception_handler(function (Throwable $e): void {
    error_log('[unihub] ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
    }
    $msg = $GLOBALS['config']['debug'] ? $e->getMessage() : 'Internal server error. Please try again later.';
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => $msg]);
    exit;
});

/* -------------------------------------------------------------- session */

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

session_name('UNIHUBSESSID');
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'httponly' => true,                                   // JS cannot read the cookie
    'samesite' => 'Lax',
    'secure'   => !empty($_SERVER['HTTPS']),
]);
session_start();

/* ------------------------------------------------------------------ PDO */

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $c = $GLOBALS['config']['db'];
        $dsn = "mysql:host={$c['host']};port={$c['port']};dbname={$c['name']};charset={$c['charset']}";
        try {
            $pdo = new PDO($dsn, $c['user'], $c['pass'], [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,    // real prepared statements
            ]);
        } catch (PDOException $e) {
            error_log('[unihub] DB connection failed: ' . $e->getMessage());
            fail('Database is not available right now. Please try again later.', 503);
        }
    }
    return $pdo;
}

/** Run a prepared statement and return it. */
function q(string $sql, array $params = []): PDOStatement
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

/* -------------------------------------------------------------- request */

function method(): string
{
    return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
}

function allow(array $methods): void
{
    if (!in_array(method(), $methods, true)) {
        header('Allow: ' . implode(', ', $methods));
        fail('Method not allowed', 405);
    }
    if (!in_array(method(), ['GET', 'HEAD'], true)) {
        verify_csrf();
    }
}

/** Request body as an array (JSON body, or form fields). */
function body(): array
{
    static $data = null;
    if ($data !== null) {
        return $data;
    }
    $type = $_SERVER['CONTENT_TYPE'] ?? '';
    if (stripos($type, 'application/json') !== false) {
        $raw = file_get_contents('php://input');
        if ($raw === '' || $raw === false) {
            return $data = [];
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            fail('Invalid JSON in request body', 400);
        }
        return $data = $decoded;
    }
    return $data = $_POST;
}

/* ----------------------------------------------------------------- CSRF */

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function verify_csrf(): void
{
    $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (empty($_SESSION['csrf']) || !is_string($sent) || !hash_equals($_SESSION['csrf'], $sent)) {
        fail('Invalid or missing CSRF token. Reload the page and try again.', 403);
    }
}

/* ------------------------------------------------------------- auth/RBAC */

function current_user(): ?array
{
    static $user = false;
    if ($user !== false) {
        return $user;
    }
    $id = $_SESSION['user_id'] ?? null;
    if (!$id) {
        return $user = null;
    }
    $row = q(
        'SELECT u.id, u.first_name, u.last_name, u.email, u.phone, u.dob, u.avatar, u.created_at, r.name AS role
           FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ?',
        [$id]
    )->fetch();
    if (!$row) {                         // account was deleted while logged in
        $_SESSION = [];
        return $user = null;
    }
    return $user = $row;
}

function require_login(): array
{
    $u = current_user();
    if (!$u) {
        fail('Please log in to continue.', 401);
    }
    return $u;
}

/** Role check is done on the server for every protected operation. */
function require_admin(): array
{
    $u = require_login();
    if ($u['role'] !== 'admin') {
        fail('You do not have permission to do this.', 403);
    }
    return $u;
}

function audit(?int $userId, string $action, string $entity, ?int $entityId): void
{
    q('INSERT INTO audit_log (user_id, action, entity, entity_id) VALUES (?, ?, ?, ?)', [$userId, $action, $entity, $entityId]);
}

/** Active = takes a seat. */
const ACTIVE_STATUSES = "('pending','confirmed')";

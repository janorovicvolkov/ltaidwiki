<?php

declare(strict_types=1);

use Dotenv\Dotenv;
use Ltaidwiki\WikimediaOAuthServer;

require_once dirname(__DIR__) . '/vendor/autoload.php';

Dotenv::createImmutable(dirname(__DIR__))->safeLoad();

if (session_status() !== PHP_SESSION_ACTIVE) {
    $isSecure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_name('ltaidwiki_session');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $isSecure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function appEnv(string $name, string $default = ''): string
{
    foreach ([
        $_ENV[$name] ?? null,
        $_SERVER[$name] ?? null,
        getenv($name) !== false ? getenv($name) : null,
    ] as $value) {
        if (is_string($value) && $value !== '') {
            return $value;
        }
    }

    return $default;
}

function db(): PDO
{
    static $pdo;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $credentialsFile = appEnv('DB_CREDENTIALS_FILE', (getenv('HOME') ?: '') . '/replica.my.cnf');
    $toolforgeCredentials = is_file($credentialsFile)
        ? (parse_ini_file($credentialsFile, true, INI_SCANNER_RAW)['client'] ?? [])
        : [];
    $username = appEnv('DB_USER', (string) ($toolforgeCredentials['user'] ?? ''));
    $password = appEnv('DB_PASSWORD', (string) ($toolforgeCredentials['password'] ?? ''));
    $host = appEnv('DB_HOST', '127.0.0.1');
    $port = appEnv('DB_PORT', '3306');
    $database = appEnv('DB_NAME', 'ltaidwiki');

    $pdo = new PDO(
        "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );

    return $pdo;
}

function oauthServer(): WikimediaOAuthServer
{
    $key = appEnv('WIKIMEDIA_CONSUMER_KEY');
    $secret = appEnv('WIKIMEDIA_CONSUMER_SECRET');
    $callback = appEnv('WIKIMEDIA_CALLBACK_URL');

    if ($key === '' || $secret === '' || $callback === '') {
        throw new RuntimeException('Wikimedia OAuth credentials are not configured.');
    }

    return new WikimediaOAuthServer([
        'identifier' => $key,
        'secret' => $secret,
        'callback_uri' => $callback,
    ]);
}

function redirect(string $location): never
{
    header('Location: ' . $location, true, 303);
    exit;
}

function route(array $query = []): string
{
    return $query === [] ? '/' : '/?' . http_build_query($query);
}

function csrfToken(): string
{
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function verifyCsrfToken(): void
{
    $token = $_POST['csrf_token'] ?? '';

    if (!is_string($token) || !hash_equals(csrfToken(), $token)) {
        http_response_code(400);
        exit('Permintaan tidak valid. Muat ulang halaman dan coba lagi.');
    }
}

function flash(string $message, string $kind = 'success'): void
{
    $_SESSION['flash'] = ['message' => $message, 'kind' => $kind];
}

function takeFlash(): ?array
{
    $message = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);

    return is_array($message) ? $message : null;
}

function currentUser(): ?array
{
    if (!isset($_SESSION['user_id'])) {
        return null;
    }

    $statement = db()->prepare(
        'SELECT users.id, users.username, authorized_users.role FROM users INNER JOIN authorized_users ON LOWER(authorized_users.username) = LOWER(users.username) WHERE users.id = :id'
    );
    $statement->execute(['id' => $_SESSION['user_id']]);
    $user = $statement->fetch();

    return $user ?: null;
}

function requireRole(array $user, array $roles): void
{
    if (!in_array($user['role'], $roles, true)) {
        http_response_code(403);
        exit('Akses tidak diizinkan.');
    }
}

<?php
declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('log_errors', '1');

session_name('hello_riders');
session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Lax',
    'secure' => ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https',
]);
session_start();

function db(): mysqli
{
    static $connection = null;
    if ($connection === null) {
        $connection = new mysqli(
            getenv('DB_HOST') ?: 'localhost',
            getenv('DB_USER') ?: 'root',
            getenv('DB_PASSWORD') ?: '',
            getenv('DB_NAME') ?: 'userinfo'
        );
        $connection->set_charset('utf8mb4');
    }
    return $connection;
}

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES);
}

function text_input(string $key): string
{
    $value = $_POST[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}

function redirect(string $path): never
{
    header("Location: $path");
    exit;
}

function csrf_token(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function csrf_valid(mixed $token): bool
{
    return is_string($token) && hash_equals(csrf_token(), $token);
}

function current_user(): ?array
{
    if (!isset($_SESSION['user_id'])) {
        return null;
    }
    return db()->execute_query(
        'SELECT id, name FROM users WHERE id = ?',
        [$_SESSION['user_id']]
    )->fetch_assoc();
}

function log_in(int $userId): never
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = $userId;
    redirect('dashboard.php');
}

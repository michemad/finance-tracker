<?php
// Funzioni comuni: configurazione, database, autenticazione, risposte JSON.
declare(strict_types=1);

const FT_COOKIE = 'ft_auth';

function ft_config(): array
{
    static $cfg = null;
    if ($cfg === null) {
        $cfg = require __DIR__ . '/../config.php';
        date_default_timezone_set($cfg['timezone'] ?? 'Europe/Rome');
    }
    return $cfg;
}

function ft_db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $c = ft_config();
        $pdo = new PDO($c['db_dsn'], $c['db_user'] ?: null, $c['db_pass'] ?: null, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        if (ft_driver() === 'sqlite') {
            $pdo->exec('PRAGMA foreign_keys = ON');
        }
    }
    return $pdo;
}

function ft_driver(): string
{
    return str_starts_with(ft_config()['db_dsn'], 'sqlite:') ? 'sqlite' : 'mysql';
}

/** Nome tabella con prefisso, es. t('transactions') => ft_transactions */
function t(string $name): string
{
    $p = preg_replace('/[^a-zA-Z0-9_]/', '', ft_config()['table_prefix'] ?? 'ft_');
    return $p . $name;
}

function ft_json($data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function ft_error(string $msg, int $status = 400): void
{
    ft_json(['error' => $msg], $status);
}

function ft_body(): array
{
    $raw = file_get_contents('php://input');
    $data = json_decode($raw ?: '[]', true);
    return is_array($data) ? $data : [];
}

function ft_is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
        || (($_SERVER['SERVER_PORT'] ?? '') === '443');
}

function ft_cookie_path(): string
{
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    return $dir === '' ? '/' : $dir . '/';
}

function ft_set_cookie(string $value, int $expires): void
{
    setcookie(FT_COOKIE, $value, [
        'expires'  => $expires,
        'path'     => ft_cookie_path(),
        'secure'   => ft_is_https(),
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
}

function ft_client_ip(): string
{
    return substr($_SERVER['REMOTE_ADDR'] ?? 'unknown', 0, 45);
}

// ------------------------------------------------------------------
// Autenticazione: un token casuale salvato in un cookie httpOnly;
// nel DB salviamo solo il suo hash SHA-256.
// ------------------------------------------------------------------

function ft_is_authenticated(): bool
{
    $token = $_COOKIE[FT_COOKIE] ?? '';
    if (!is_string($token) || strlen($token) !== 64) {
        return false;
    }
    $st = ft_db()->prepare('SELECT 1 FROM ' . t('tokens') . ' WHERE token_hash = ? AND expires_at > ?');
    $st->execute([hash('sha256', $token), date('Y-m-d H:i:s')]);
    return (bool) $st->fetchColumn();
}

function ft_require_auth(): void
{
    if (!ft_is_authenticated()) {
        ft_error('Non autenticato', 401);
    }
}

function ft_login(string $password): void
{
    $db = ft_db();
    $ip = ft_client_ip();
    $since = date('Y-m-d H:i:s', time() - 15 * 60);

    // Max 8 tentativi falliti ogni 15 minuti per IP
    $st = $db->prepare('SELECT COUNT(*) FROM ' . t('login_attempts') . ' WHERE ip = ? AND attempted_at > ?');
    $st->execute([$ip, $since]);
    if ((int) $st->fetchColumn() >= 8) {
        ft_error('Troppi tentativi. Riprova tra qualche minuto.', 429);
    }

    $hash = ft_config()['password_hash'] ?? '';
    if ($hash === '' || !password_verify($password, $hash)) {
        $db->prepare('INSERT INTO ' . t('login_attempts') . ' (ip, attempted_at) VALUES (?, ?)')
           ->execute([$ip, date('Y-m-d H:i:s')]);
        usleep(800000);
        ft_error('Password errata', 401);
    }

    // Pulizia vecchi tentativi e token scaduti
    $db->prepare('DELETE FROM ' . t('login_attempts') . ' WHERE attempted_at < ?')->execute([$since]);
    $db->prepare('DELETE FROM ' . t('tokens') . ' WHERE expires_at < ?')->execute([date('Y-m-d H:i:s')]);

    $days = (int) (ft_config()['remember_days'] ?? 365);
    $expires = time() + $days * 86400;
    $token = bin2hex(random_bytes(32));
    $db->prepare('INSERT INTO ' . t('tokens') . ' (token_hash, created_at, expires_at) VALUES (?, ?, ?)')
       ->execute([hash('sha256', $token), date('Y-m-d H:i:s'), date('Y-m-d H:i:s', $expires)]);
    ft_set_cookie($token, $expires);
}

function ft_logout(): void
{
    $token = $_COOKIE[FT_COOKIE] ?? '';
    if (is_string($token) && $token !== '') {
        ft_db()->prepare('DELETE FROM ' . t('tokens') . ' WHERE token_hash = ?')->execute([hash('sha256', $token)]);
    }
    ft_set_cookie('', time() - 3600);
}

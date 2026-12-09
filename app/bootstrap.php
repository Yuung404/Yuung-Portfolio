<?php
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));
mb_internal_encoding('UTF-8');
date_default_timezone_set('Europe/Paris');
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
@mkdir(APP_ROOT . '/storage/logs', 0750, true);
ini_set('error_log', APP_ROOT . '/storage/logs/app.log');
// Masque la version de PHP (en-tête X-Powered-By)
ini_set('expose_php', '0');
header_remove('X-Powered-By');

/* ---------- configuration (hors du dossier public si possible) ---------- */
function cfg(string $key, $default = null)
{
    static $c = null;
    if ($c === null) {
        $cands = array_filter([
            getenv('PORTFOLIO_CONFIG') ?: null,
            dirname(APP_ROOT) . '/config.php',
            APP_ROOT . '/app/config.local.php',
        ]);
        $c = [];
        foreach ($cands as $f) {
            if (is_file($f)) { $c = require $f; break; }
        }
    }
    return $c[$key] ?? $default;
}
function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https' && cfg('ip_header') !== null);
}

/* ---------- petits utilitaires ---------- */
function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function now(): string { return date('Y-m-d H:i:s'); }
function client_ip(): string
{
    $h = cfg('ip_header');
    $ip = ($h && !empty($_SERVER[$h])) ? trim(explode(',', $_SERVER[$h])[0]) : ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
}
function redirect(string $url, int $code = 303): never
{
    // Redirection uniquement vers un chemin du site (pas de redirection ouverte)
    if (!preg_match('#^/(?!/)[A-Za-z0-9_\-./?=&%]*$#', $url)) { $url = '/'; }
    header('Location: ' . $url, true, $code);
    exit;
}

/* ---------- base de données ---------- */
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . cfg('db_host', 'localhost') . (cfg('db_port') ? ';port=' . (int)cfg('db_port') : '') . ';dbname=' . cfg('db_name', '') . ';charset=utf8mb4';
        $pdo = new PDO($dsn, cfg('db_user', ''), cfg('db_pass', ''), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }
    return $pdo;
}
function q(string $sql, array $p = []): PDOStatement { $s = db()->prepare($sql); $s->execute($p); return $s; }

/* ---------- en-têtes de sécurité ---------- */
function security_headers(bool $admin = false): void
{
    header_remove('X-Powered-By');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=(), interest-cohort=()');
    header('Cross-Origin-Opener-Policy: same-origin');
    header('Cross-Origin-Resource-Policy: same-origin');
    if (is_https()) { header('Strict-Transport-Security: max-age=31536000'); }
    if ($admin) {
        header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self' data:; "
            . "font-src 'self'; connect-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'; object-src 'none'");
        header('Cache-Control: no-store, max-age=0');
        header('X-Robots-Tag: noindex, nofollow');
    } else {
        header("Content-Security-Policy: default-src 'none'; script-src 'self'; "
            . "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://cdn.jsdelivr.net; "
            . "font-src https://fonts.gstatic.com https://cdn.jsdelivr.net; img-src 'self' data:; "
            . "connect-src 'self' https://raw.githubusercontent.com; frame-src 'self'; form-action 'self'; "
            . "frame-ancestors 'none'; base-uri 'none'; object-src 'none'");
    }
}

/* ---------- session ---------- */
function session_boot(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) { return; }
    $dir = APP_ROOT . '/storage/sessions';
    @mkdir($dir, 0700, true);
    if (is_writable($dir)) { session_save_path($dir); }
    $secure = is_https();
    session_name($secure ? '__Host-pfsid' : 'pfsid');
    session_set_cookie_params([
        'lifetime' => 0, 'path' => '/', 'secure' => $secure, 'httponly' => true, 'samesite' => 'Strict',
    ]);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.gc_maxlifetime', '28800');
    session_start();
}

/* ---------- CSRF ---------- */
function csrf_token(): string
{
    session_boot();
    if (empty($_SESSION['csrf'])) { $_SESSION['csrf'] = bin2hex(random_bytes(32)); }
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">'; }
function csrf_check(): void
{
    session_boot();
    $ok = isset($_POST['_csrf'], $_SESSION['csrf']) && is_string($_POST['_csrf']) && hash_equals($_SESSION['csrf'], $_POST['_csrf']);
    // Contrôle complémentaire : une requête venue d'un autre site est refusée
    $site = $_SERVER['HTTP_SEC_FETCH_SITE'] ?? '';
    if ($site !== '' && !in_array($site, ['same-origin', 'none'], true)) { $ok = false; }
    if (!$ok) { http_response_code(400); exit('Requête refusée (jeton de sécurité invalide). Recharge la page et réessaie.'); }
}

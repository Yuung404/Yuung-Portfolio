<?php
declare(strict_types=1);

const LOCK_MAX_IP = 5;          // échecs par adresse IP
const LOCK_MAX_USER = 10;       // échecs par identifiant (attaque répartie)
const LOCK_WINDOW = 900;        // 15 minutes
const IDLE_TIMEOUT = 1800;      // 30 minutes sans action
const ABS_TIMEOUT = 28800;      // 8 heures au plus
const PASSWORD_MIN = 12;

function audit(string $action, string $detail = '', ?array $who = null): void
{
    $who = $who ?? current_admin();
    try {
        q('INSERT INTO audit_log (at, admin_id, username, action, detail, ip) VALUES (?,?,?,?,?,?)',
            [now(), $who['id'] ?? null, $who['username'] ?? '', $action, mb_substr($detail, 0, 500), client_ip()]);
    } catch (Throwable $e) { error_log('audit: ' . $e->getMessage()); }
}

/* ---------- mots de passe ---------- */
function password_error(string $pw, string $username = ''): ?string
{
    if (mb_strlen($pw) < PASSWORD_MIN) { return 'Le mot de passe doit faire au moins ' . PASSWORD_MIN . ' caractères.'; }
    if (mb_strlen($pw) > 200) { return 'Mot de passe trop long.'; }
    if ($username !== '' && stripos($pw, $username) !== false) { return 'Le mot de passe ne doit pas contenir l\'identifiant.'; }
    $classes = (preg_match('/[a-z]/', $pw) ? 1 : 0) + (preg_match('/[A-Z]/', $pw) ? 1 : 0)
        + (preg_match('/\d/', $pw) ? 1 : 0) + (preg_match('/[^a-zA-Z0-9]/', $pw) ? 1 : 0);
    if ($classes < 3 && mb_strlen($pw) < 20) { return 'Mélange au moins 3 types de caractères (minuscules, majuscules, chiffres, symboles) ou fais au moins 20 caractères.'; }
    if (preg_match('/^(.)\1+$/', $pw)) { return 'Mot de passe trop simple.'; }
    return null;
}
function hash_password(string $pw): string
{
    $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
    return password_hash($pw, $algo);
}
function dummy_hash(): string
{
    static $h = null;
    return $h ??= hash_password('dummy-password-for-timing');
}

/* ---------- 2FA (TOTP, RFC 6238) ---------- */
function b32_encode(string $bin): string
{
    $a = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'; $bits = ''; $out = '';
    foreach (str_split($bin) as $c) { $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT); }
    foreach (str_split($bits, 5) as $chunk) { $out .= $a[bindec(str_pad($chunk, 5, '0'))]; }
    return $out;
}
function b32_decode(string $s): string
{
    $a = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'; $bits = '';
    foreach (str_split(strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $s))) as $c) {
        $bits .= str_pad(decbin(strpos($a, $c)), 5, '0', STR_PAD_LEFT);
    }
    $out = '';
    foreach (str_split($bits, 8) as $byte) { if (strlen($byte) === 8) { $out .= chr(bindec($byte)); } }
    return $out;
}
function totp_code(string $secretBin, int $counter): string
{
    $h = hash_hmac('sha1', pack('N*', 0, $counter), $secretBin, true);
    $o = ord($h[19]) & 0x0f;
    $v = ((ord($h[$o]) & 0x7f) << 24) | (ord($h[$o + 1]) << 16) | (ord($h[$o + 2]) << 8) | ord($h[$o + 3]);
    return str_pad((string)($v % 1000000), 6, '0', STR_PAD_LEFT);
}
function totp_verify(string $secretB32, string $code, ?int $now = null): bool
{
    $code = preg_replace('/\s+/', '', $code);
    if (!preg_match('/^\d{6}$/', $code)) { return false; }
    $bin = b32_decode($secretB32);
    $t = intdiv($now ?? time(), 30);
    for ($i = -1; $i <= 1; $i++) {
        if (hash_equals(totp_code($bin, $t + $i), $code)) { return true; }
    }
    return false;
}
function secret_box(string $plain): string
{
    $key = base64_decode((string)cfg('app_key', ''), true);
    if ($key === false || strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) { throw new RuntimeException('app_key invalide'); }
    $n = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    return base64_encode($n . sodium_crypto_secretbox($plain, $n, $key));
}
function secret_open(string $boxed): ?string
{
    $key = base64_decode((string)cfg('app_key', ''), true);
    $raw = base64_decode($boxed, true);
    if ($key === false || $raw === false || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) { return null; }
    $p = sodium_crypto_secretbox_open(substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $key);
    return $p === false ? null : $p;
}

/* ---------- verrouillage ---------- */
function locked_out(string $username): bool
{
    $since = date('Y-m-d H:i:s', time() - LOCK_WINDOW);
    $ip = (int)q('SELECT COUNT(*) FROM login_attempts WHERE ip=? AND at>=?', [client_ip(), $since])->fetchColumn();
    $us = (int)q('SELECT COUNT(*) FROM login_attempts WHERE username=? AND at>=?', [mb_substr($username, 0, 40), $since])->fetchColumn();
    return $ip >= LOCK_MAX_IP || $us >= LOCK_MAX_USER;
}
function record_failure(string $username): void
{
    q('INSERT INTO login_attempts (ip, username, at) VALUES (?,?,?)', [client_ip(), mb_substr($username, 0, 40), now()]);
    q('DELETE FROM login_attempts WHERE at < ?', [date('Y-m-d H:i:s', time() - 86400)]);
}

/**
 * Étape 1 : identifiant + mot de passe. Retourne 'ok' | '2fa' | 'locked' | 'fail'.
 * Le message affiché est le même pour « compte inconnu » et « mauvais mot de passe ».
 */
function login_step1(string $username, string $password): string
{
    session_boot();
    if (locked_out($username)) { audit('login_locked', $username, ['username' => $username]); return 'locked'; }
    $u = q('SELECT * FROM admins WHERE username=?', [$username])->fetch();
    $hash = $u['password_hash'] ?? dummy_hash();      // même durée de calcul si le compte n'existe pas
    $good = password_verify($password, $hash) && $u && (int)$u['active'] === 1;
    if (!$good) { record_failure($username); audit('login_fail', $username, ['username' => $username]); return 'fail'; }
    if (password_needs_rehash($u['password_hash'], defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT)) {
        q('UPDATE admins SET password_hash=? WHERE id=?', [hash_password($password), $u['id']]);
    }
    if ($u['totp_secret']) {
        session_regenerate_id(true);
        $_SESSION['pre2fa'] = ['id' => (int)$u['id'], 'at' => time()];
        return '2fa';
    }
    login_finish($u);
    return 'ok';
}
function login_step2(string $code): string
{
    session_boot();
    $p = $_SESSION['pre2fa'] ?? null;
    if (!$p || time() - $p['at'] > 300) { unset($_SESSION['pre2fa']); return 'expired'; }
    $u = q('SELECT * FROM admins WHERE id=? AND active=1', [$p['id']])->fetch();
    if (!$u) { return 'expired'; }
    if (locked_out($u['username'])) { return 'locked'; }
    $secret = secret_open((string)$u['totp_secret']);
    if ($secret !== null && totp_verify($secret, $code)) { unset($_SESSION['pre2fa']); login_finish($u); return 'ok'; }
    record_failure($u['username']);
    audit('login_2fa_fail', $u['username'], $u);
    return 'fail';
}
function login_finish(array $u): void
{
    session_regenerate_id(true);
    $_SESSION['admin_id'] = (int)$u['id'];
    $_SESSION['login_at'] = time();
    $_SESSION['last'] = time();
    $_SESSION['ua'] = hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? '');
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    q('DELETE FROM login_attempts WHERE ip=?', [client_ip()]);
    q('UPDATE admins SET last_login_at=?, last_login_ip=? WHERE id=?', [now(), client_ip(), $u['id']]);
    audit('login_ok', '', $u);
}

/* ---------- session admin ---------- */
function current_admin(): ?array
{
    static $cache = [];
    if (session_status() !== PHP_SESSION_ACTIVE) {
        if (empty($_COOKIE[is_https() ? '__Host-pfsid' : 'pfsid'])) { return null; }
        session_boot();
    }
    $id = $_SESSION['admin_id'] ?? null;
    if (!$id) { return null; }
    if (time() - ($_SESSION['last'] ?? 0) > IDLE_TIMEOUT || time() - ($_SESSION['login_at'] ?? 0) > ABS_TIMEOUT
        || !hash_equals($_SESSION['ua'] ?? '', hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? ''))) {
        $_SESSION = [];
        return null;
    }
    $_SESSION['last'] = time();
    if (!isset($cache[$id])) {
        $u = q('SELECT id, username, role, active, must_change_password, totp_secret FROM admins WHERE id=?', [$id])->fetch();
        if (!$u || !(int)$u['active']) { $_SESSION = []; return null; }   // compte désactivé : la session tombe aussitôt
        $cache[$id] = $u;
    }
    return $cache[$id];
}
function require_admin(?string $role = null): array
{
    $u = current_admin();
    if (!$u) { redirect('/admin/login'); }
    if ($role === 'super_admin' && $u['role'] !== 'super_admin') { http_response_code(403); exit('Accès refusé.'); }
    return $u;
}
function logout(): void
{
    session_boot();
    $u = current_admin();
    if ($u) { audit('logout', '', $u); }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => $p['path'], 'secure' => $p['secure'], 'httponly' => true, 'samesite' => 'Strict']);
    }
    session_destroy();
}
function admins_count(): int { return (int)q('SELECT COUNT(*) FROM admins')->fetchColumn(); }
function valid_username(string $u): bool { return (bool)preg_match('/^[A-Za-z0-9._-]{3,40}$/', $u); }

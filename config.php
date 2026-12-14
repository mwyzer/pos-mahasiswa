<?php
// ====== Konfigurasi Aplikasi ======
const APP_ENV   = 'local'; // 'local' => tautan reset ditampilkan & dicatat ke storage/mail.log
const APP_NAME  = 'Login App';
const MAIL_FROM = 'no-reply@login-app.local';

// ====== Konfigurasi Database ======
const DB_HOST = 'localhost';
const DB_NAME = 'login_app';
const DB_USER = 'root';
const DB_PASS = '';

// ====== Batas waktu sesi ======
const SESSION_IDLE_TIMEOUT     = 1800;  // 30 menit tanpa aktivitas
const SESSION_ABSOLUTE_TIMEOUT = 28800; // 8 jam total sejak login
const SESSION_REGENERATE_EVERY = 900;   // regenerasi session id tiap 15 menit

// ====== Remember me ======
const REMEMBER_COOKIE = 'remember_me';
const REMEMBER_TTL    = 2592000; // 30 hari (detik)

// ====== Reset password ======
const RESET_TTL = 3600; // 1 jam (detik)

// ====== Session aman ======
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// ====== Koneksi PDO ======
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO(
            'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
            DB_USER,
            DB_PASS,
            [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]
        );
    }
    return $pdo;
}

// ====== Helper umum ======
function e(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

function redirect(string $path): void
{
    header('Location: ' . $path);
    exit;
}

function is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    return (int)($_SERVER['SERVER_PORT'] ?? 0) === 443;
}

function base_url(string $path = ''): string
{
    $scheme = is_https() ? 'https' : 'http';
    $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $dir    = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    return $scheme . '://' . $host . $dir . '/' . ltrim($path, '/');
}

function validate_password(string $password): ?string
{
    if (strlen($password) < 8) {
        return 'Password minimal 8 karakter.';
    }
    if (strlen($password) > 72) {
        return 'Password maksimal 72 karakter.';
    }
    if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
        return 'Password harus mengandung huruf dan angka.';
    }
    return null;
}

// ====== CSRF ======
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_check(?string $token): bool
{
    return !empty($_SESSION['csrf']) && is_string($token) && hash_equals($_SESSION['csrf'], $token);
}

// ====== Sesi & autentikasi ======
function login_user(array $user, bool $remember = false): void
{
    session_regenerate_id(true);
    $now = time();
    $_SESSION['user_id']       = (int)$user['id'];
    $_SESSION['user_name']     = $user['name'];
    $_SESSION['login_time']    = $now;
    $_SESSION['last_activity'] = $now;
    $_SESSION['last_regen']    = $now;
    unset($_SESSION['csrf']); // token CSRF baru setelah login

    if ($remember) {
        issue_remember_token((int)$user['id']);
    }
}

function forget_session(): void
{
    $_SESSION = [];
    session_regenerate_id(true);
    unset($_SESSION['csrf']);
}

function require_login(): void
{
    if (empty($_SESSION['user_id']) && !attempt_remember_login()) {
        redirect('login.php');
    }
}

// ====== Remember me ======
function set_remember_cookie(string $value, int $expires): void
{
    setcookie(REMEMBER_COOKIE, $value, [
        'expires'  => $expires,
        'path'     => '/',
        'secure'   => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function clear_remember_cookie(): void
{
    set_remember_cookie('', time() - 3600);
}

function issue_remember_token(int $userId): void
{
    $selector  = bin2hex(random_bytes(9));  // 18 karakter hex
    $validator = bin2hex(random_bytes(32)); // 64 karakter hex
    $expires   = time() + REMEMBER_TTL;

    $sql = 'INSERT INTO remember_tokens (selector, validator_hash, user_id, expires_at)
            VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL ' . (int)REMEMBER_TTL . ' SECOND))';
    db()->prepare($sql)->execute([$selector, hash('sha256', $validator), $userId]);

    db()->prepare('DELETE FROM remember_tokens WHERE expires_at < NOW()')->execute();

    set_remember_cookie($selector . ':' . $validator, $expires);
}

function attempt_remember_login(): bool
{
    if (!empty($_SESSION['user_id'])) {
        return true;
    }

    $raw = $_COOKIE[REMEMBER_COOKIE] ?? '';
    if (!is_string($raw) || $raw === '') {
        return false;
    }

    $parts = explode(':', $raw, 2);
    if (count($parts) !== 2) {
        clear_remember_cookie();
        return false;
    }
    [$selector, $validator] = $parts;

    if (!preg_match('/^[a-f0-9]{18}$/', $selector) || !preg_match('/^[a-f0-9]{64}$/', $validator)) {
        clear_remember_cookie();
        return false;
    }

    $stmt = db()->prepare(
        'SELECT rt.id, rt.user_id, rt.validator_hash, u.name
           FROM remember_tokens rt
           JOIN users u ON u.id = rt.user_id
          WHERE rt.selector = ? AND rt.expires_at > NOW()
          LIMIT 1'
    );
    $stmt->execute([$selector]);
    $row = $stmt->fetch();

    if (!$row) {
        clear_remember_cookie();
        return false;
    }

    // Validator tidak cocok => kemungkinan token dicuri, cabut semua token user.
    if (!hash_equals($row['validator_hash'], hash('sha256', $validator))) {
        db()->prepare('DELETE FROM remember_tokens WHERE user_id = ?')->execute([$row['user_id']]);
        clear_remember_cookie();
        return false;
    }

    // Rotasi token setiap kali dipakai.
    db()->prepare('DELETE FROM remember_tokens WHERE id = ?')->execute([$row['id']]);

    session_regenerate_id(true);
    $now = time();
    $_SESSION['user_id']       = (int)$row['user_id'];
    $_SESSION['user_name']     = $row['name'];
    $_SESSION['login_time']    = $now;
    $_SESSION['last_activity'] = $now;
    $_SESSION['last_regen']    = $now;
    unset($_SESSION['csrf']);

    issue_remember_token((int)$row['user_id']);
    return true;
}

function revoke_remember_cookie(): void
{
    $raw = $_COOKIE[REMEMBER_COOKIE] ?? '';
    if (is_string($raw) && $raw !== '') {
        $selector = explode(':', $raw, 2)[0];
        if (preg_match('/^[a-f0-9]{18}$/', $selector)) {
            db()->prepare('DELETE FROM remember_tokens WHERE selector = ?')->execute([$selector]);
        }
    }
    clear_remember_cookie();
}

// ====== Timeout sesi ======
function enforce_session_security(): void
{
    if (empty($_SESSION['user_id'])) {
        return;
    }

    $now     = time();
    $lastSeen = (int)($_SESSION['last_activity'] ?? $now);
    $loginAt  = (int)($_SESSION['login_time'] ?? $now);

    // Batas absolut: wajib login ulang, cabut remember-me.
    if ($now - $loginAt > SESSION_ABSOLUTE_TIMEOUT) {
        revoke_remember_cookie();
        forget_session();
        return;
    }

    // Idle timeout: coba pulihkan lewat remember-me.
    if ($now - $lastSeen > SESSION_IDLE_TIMEOUT) {
        forget_session();
        attempt_remember_login();
        return;
    }

    if (empty($_SESSION['last_regen']) || $now - $_SESSION['last_regen'] > SESSION_REGENERATE_EVERY) {
        session_regenerate_id(true);
        $_SESSION['last_regen'] = $now;
    }

    $_SESSION['last_activity'] = $now;
}

// ====== Email ======
function send_mail(string $to, string $subject, string $message): bool
{
    $headers = [
        'From: ' . MAIL_FROM,
        'Reply-To: ' . MAIL_FROM,
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
    ];

    $ok = false;
    if (function_exists('mail')) {
        $ok = @mail($to, $subject, $message, implode("\r\n", $headers));
    }

    if (APP_ENV === 'local') {
        $dir = __DIR__ . '/storage';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        @file_put_contents(
            $dir . '/mail.log',
            '[' . date('c') . "] To: {$to}\nSubject: {$subject}\n\n{$message}\n" . str_repeat('-', 60) . "\n",
            FILE_APPEND
        );
    }

    return $ok;
}

// ====== Jalankan pemeriksaan sesi setiap request ======
enforce_session_security();

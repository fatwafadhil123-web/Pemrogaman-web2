<?php
// Cek sesi, role, dan CSRF. Di-include paling atas tiap halaman.
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/functions.php';

function sudah_login(): bool
{
    return !empty($_SESSION['user']);
}

function user(): array
{
    return $_SESSION['user'] ?? [];
}

function wajib_login(): void
{
    if (!sudah_login()) redirect('login.php');
}

function boleh_akses(string $modul): bool
{
    static $cache = null;
    if (!sudah_login()) return false;
    if ($cache === null) {
        $st = db()->prepare('SELECT modul, boleh_akses FROM role_akses WHERE id_role = ?');
        $st->execute([user()['id_role']]);
        $cache = $st->fetchAll(PDO::FETCH_KEY_PAIR);
    }
    return !empty($cache[$modul]);
}

function wajib_akses(string $modul): void
{
    wajib_login();
    if (!boleh_akses($modul)) {
        http_response_code(403);
        echo '<!DOCTYPE html><meta charset="utf-8"><title>Akses ditolak</title>'
           . '<body style="font-family:sans-serif;text-align:center;padding:64px">'
           . '<h1>403 - Akses ditolak</h1><p>Role lu nggak punya akses ke halaman ini.</p>'
           . '<p><a href="dashboard.php">Ke Dashboard</a> | <a href="logout.php">Keluar</a></p></body>';
        exit;
    }
}

// CSRF untuk semua form POST
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . csrf_token() . '">';
}

function csrf_valid(): bool
{
    return isset($_POST['csrf'], $_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $_POST['csrf']);
}
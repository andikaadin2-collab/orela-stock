<?php

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$action = $_REQUEST['action'] ?? ($_SERVER['REQUEST_METHOD'] === 'POST' ? 'login' : '');

switch ($action) {
    case 'login':
        handleLogin($pdo);
        break;

    case 'logout':
        handleLogout();
        break;

    default:
        redirect('views/auth/login.php');
        break;
}

/**
 * Memproses autentikasi login pengguna (POST).
 */
function handleLogin(PDO $pdo): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        redirect('views/auth/login.php');
    }

    // 1. Validasi token CSRF
    $postedToken = $_POST['csrf_token'] ?? '';
    if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $postedToken)) {
        $_SESSION['flash_error'] = 'Sesi formulir tidak valid (CSRF token tidak cocok). Silakan muat ulang halaman.';
        redirect('views/auth/login.php');
    }

    // 2. Ambil input form
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    $_SESSION['old_username'] = $username;

    if ($username === '' || $password === '') {
        $_SESSION['flash_error'] = 'Username dan kata sandi wajib diisi.';
        redirect('views/auth/login.php');
    }

    try {
        // 3. Cari pengguna di tabel `user`
        $stmt = $pdo->prepare(
            'SELECT id_user, username, password, nama_lengkap, role, status_aktif
             FROM user
             WHERE username = :username
             LIMIT 1'
        );
        $stmt->execute([':username' => $username]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$user) {
            $_SESSION['flash_error'] = 'Username atau kata sandi salah.';
            redirect('views/auth/login.php');
        }

        // 4. Pastikan akun berstatus aktif (status_aktif = 1)
        if ((int) $user['status_aktif'] !== 1) {
            $_SESSION['flash_error'] = 'Akun Anda berstatus nonaktif. Silakan hubungi Admin / Kepala Gudang.';
            redirect('views/auth/login.php');
        }

        // 5. Verifikasi hash kata sandi
        if (!password_verify($password, $user['password'])) {
            $_SESSION['flash_error'] = 'Username atau kata sandi salah.';
            redirect('views/auth/login.php');
        }

        // 6. Regenerasi ID sesi untuk mencegah session fixation & simpan data user
        session_regenerate_id(true);

        $_SESSION['user'] = [
            'id_user'      => (int) $user['id_user'],
            'username'     => $user['username'],
            'nama_lengkap' => $user['nama_lengkap'],
            'role'         => $user['role'],
        ];

        // Bersihkan flash/input sementara & perbarui CSRF token
        unset($_SESSION['flash_error'], $_SESSION['old_username']);
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

        redirect('views/laporan/dashboard.php');
    } catch (PDOException $e) {
        $_SESSION['flash_error'] = 'Terjadi kesalahan koneksi database saat memproses login.';
        redirect('views/auth/login.php');
    }
}

/**
 * Menghapus sesi pengguna dan mengarahkan kembali ke halaman login.
 */
function handleLogout(): void
{
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }

    session_destroy();

    // Mulai sesi baru khusus untuk menampilkan notifikasi logout di halaman login
    session_start();
    session_regenerate_id(true);
    $_SESSION['flash_success'] = 'Anda telah berhasil keluar dari sistem.';

    redirect('views/auth/login.php');
}
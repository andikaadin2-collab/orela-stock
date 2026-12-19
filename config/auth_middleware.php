<?php

require_once __DIR__ . '/app.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Memastikan pengguna sudah login sebelum mengakses halaman.
 * Jika sesi pengguna kosong, arahkan ke halaman login.
 */
function require_login(): void
{
    if (empty($_SESSION['user']['id_user'])) {
        redirect('views/auth/login.php');
        exit;
    }
}

/**
 * Memastikan pengguna sudah login dan memiliki peran (role) yang diizinkan.
 * Jika peran tidak sesuai, kirim status HTTP 403 dan tampilkan halaman error 403.
 *
 * @param array $allowed_roles Daftar role yang diizinkan (misal: ['ADMIN_GUDANG', 'STAF_GUDANG'])
 */
function require_role(array $allowed_roles): void
{
    require_login();

    $currentRole = $_SESSION['user']['role'] ?? '';

    if (!in_array($currentRole, $allowed_roles, true)) {
        http_response_code(403);

        $forbiddenView = __DIR__ . '/../views/errors/403.php';
        if (file_exists($forbiddenView)) {
            require $forbiddenView;
        } else {
            echo '<h1>403 Forbidden</h1><p>Anda tidak memiliki izin untuk mengakses halaman ini.</p>';
        }
        exit;
    }
}
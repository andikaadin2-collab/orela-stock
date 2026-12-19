<?php

// Zona waktu operasional PT Orela Shipyard (WIB)
date_default_timezone_set('Asia/Jakarta');

if (!defined('APP_NAME')) {
    define('APP_NAME', 'ORELA-STOCK');
}

/**
 * Deteksi otomatis BASE_URL berdasarkan protokol, HTTP_HOST,
 * dan posisi folder proyek relatif terhadap DOCUMENT_ROOT.
 */
if (!defined('BASE_URL')) {
    // 1. Deteksi protokol (mendukung HTTPS langsung maupun reverse proxy / Live Share)
    $isHttps = (
        (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443)
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https')
    );
    $protocol = $isHttps ? 'https' : 'http';

    // 2. Ambil host beserta port jika ada (misal: orela-stock.test atau localhost:8080)
    $host = $_SERVER['HTTP_HOST'] ?? ($_SERVER['SERVER_NAME'] ?? 'localhost');

    // 3. Normalisasi path absolut root proyek & DOCUMENT_ROOT (kompatibel Windows & Linux)
    $projectRoot = str_replace('\\', '/', realpath(__DIR__ . '/..') ?: dirname(__DIR__));
    $projectRoot = rtrim($projectRoot, '/');

    $docRoot = '';
    if (!empty($_SERVER['DOCUMENT_ROOT'])) {
        $docRoot = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT']) ?: $_SERVER['DOCUMENT_ROOT']);
        $docRoot = rtrim($docRoot, '/');
    }

    // 4. Hitung path folder proyek relatif terhadap DOCUMENT_ROOT
    $basePath = '';
    if ($docRoot !== '' && stripos($projectRoot, $docRoot) === 0) {
        $relative = substr($projectRoot, strlen($docRoot));
        // Pastikan batas direktori valid (mencegah kecocokan parsial seperti /www vs /www2)
        if ($relative === '' || $relative[0] === '/') {
            $trimmedRelative = trim($relative, '/');
            if ($trimmedRelative !== '') {
                $basePath = '/' . $trimmedRelative;
            }
        }
    }

    define('BASE_URL', rtrim($protocol . '://' . $host . $basePath, '/'));
}

/**
 * Menghasilkan URL lengkap berdasarkan BASE_URL.
 *
 * @param string $path Path relatif dari root proyek (misal: 'views/auth/login.php')
 * @return string
 */
if (!function_exists('base_url')) {
    function base_url(string $path = ''): string
    {
        $cleanPath = ltrim($path, '/');
        return $cleanPath === '' ? BASE_URL : BASE_URL . '/' . $cleanPath;
    }
}

/**
 * Mengalihkan (redirect) pengguna ke path relatif proyek atau URL eksternal.
 *
 * @param string $path Path tujuan
 * @return void
 */
if (!function_exists('redirect')) {
    function redirect(string $path): void
    {
        if (preg_match('#^https?://#i', $path)) {
            $targetUrl = $path;
        } else {
            $targetUrl = base_url($path);
        }

        header('Location: ' . $targetUrl);
        exit;
    }
}
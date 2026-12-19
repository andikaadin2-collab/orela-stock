<?php
require_once __DIR__ . '/../../config/app.php';

if (!headers_sent()) {
    http_response_code(404);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>404 Halaman Tidak Ditemukan — <?= htmlspecialchars(APP_NAME) ?></title>
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/style.css">
    <style>
        .error-page-wrapper {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1.5rem;
            background-color: var(--bg-body, #f1f5f9);
            font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
        }
        .error-card {
            width: 100%;
            max-width: 480px;
            background: var(--bg-card, #ffffff);
            border: 1px solid var(--border-color, #cbd5e1);
            border-top: 5px solid var(--primary-color, #0f2942);
            border-radius: 12px;
            padding: 2.5rem 2rem;
            text-align: center;
            box-shadow: 0 10px 25px rgba(15, 41, 66, 0.08);
        }
        .error-code {
            font-size: 4.25rem;
            font-weight: 800;
            line-height: 1;
            color: var(--primary-color, #0f2942);
            margin-bottom: 0.75rem;
            letter-spacing: -0.02em;
        }
        .error-title {
            font-size: 1.4rem;
            font-weight: 700;
            color: var(--primary-color, #0f2942);
            margin: 0 0 0.65rem;
        }
        .error-message {
            font-size: 0.95rem;
            color: var(--text-muted, #475569);
            line-height: 1.6;
            margin: 0 0 1.75rem;
        }
        .error-btn-back {
            display: inline-block;
            background-color: var(--primary-color, #0f2942);
            color: #ffffff;
            text-decoration: none;
            font-weight: 600;
            font-size: 0.92rem;
            padding: 0.7rem 1.5rem;
            border-radius: 8px;
            transition: background-color 0.2s ease;
        }
        .error-btn-back:hover {
            background-color: var(--primary-hover, #1e3a5f);
            color: #ffffff;
        }
    </style>
</head>
<body>
    <main class="error-page-wrapper">
        <div class="error-card">
            <div class="error-code">404</div>
            <h1 class="error-title">Halaman Tidak Ditemukan</h1>
            <p class="error-message">
                Maaf, halaman yang Anda cari tidak ditemukan atau alamat URL yang dimasukkan tidak tersedia.
            </p>

            <a href="<?= BASE_URL ?>/index.php" class="btn btn-primary error-btn-back">
                Kembali ke Beranda
            </a>
        </div>
    </main>
</body>
</html>
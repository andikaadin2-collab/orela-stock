<?php

require_once __DIR__ . '/../../config/app.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Jika sudah login, langsung arahkan ke dashboard
if (!empty($_SESSION['user']['id_user'])) {
    redirect('views/laporan/dashboard.php');
}

// Buat CSRF token jika belum tersedia
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Ambil flash message & input lama lalu hapus dari sesi
$flashError   = $_SESSION['flash_error'] ?? null;
$flashSuccess = $_SESSION['flash_success'] ?? null;
$oldUsername  = $_SESSION['old_username'] ?? '';

unset($_SESSION['flash_error'], $_SESSION['flash_success'], $_SESSION['old_username']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login Sistem — <?= htmlspecialchars(APP_NAME) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/style.css">
    <style>
        body {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, #0f2942 0%, #1e3a5f 100%);
            font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
            padding: 1.5rem;
        }
        .login-card {
            width: 100%;
            max-width: 430px;
            border: none;
            border-radius: 14px;
            box-shadow: 0 18px 40px rgba(0, 0, 0, 0.25);
            overflow: hidden;
            background-color: #ffffff;
        }
        .login-header {
            background-color: #0b1f33;
            color: #ffffff;
            padding: 1.75rem 2rem;
            text-align: center;
            border-bottom: 3px solid #0ea5e9;
        }
        .login-brand-icon {
            width: 52px;
            height: 52px;
            border-radius: 12px;
            background-color: rgba(14, 165, 233, 0.16);
            color: #38bdf8;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1.65rem;
            margin-bottom: 0.75rem;
        }
        .btn-login {
            background-color: #0f2942;
            border-color: #0f2942;
            color: #ffffff;
            font-weight: 600;
            padding: 0.65rem 1rem;
        }
        .btn-login:hover {
            background-color: #1e3a5f;
            border-color: #1e3a5f;
            color: #ffffff;
        }
    </style>
</head>
<body>

<main class="login-card">
    <div class="login-header">
        <div class="login-brand-icon">
            <i class="bi bi-box-seam-fill"></i>
        </div>
        <h1 class="h4 fw-bold mb-1"><?= htmlspecialchars(APP_NAME) ?></h1>
        <p class="small text-info-emphasis text-light opacity-75 mb-0">
            Sistem Informasi Manajemen Inventaris — PT Orela Shipyard
        </p>
    </div>

    <div class="p-4">
        <?php if ($flashError !== null): ?>
            <div class="alert alert-danger d-flex align-items-center gap-2 small py-2" role="alert">
                <i class="bi bi-exclamation-triangle-fill flex-shrink-0"></i>
                <div><?= htmlspecialchars($flashError) ?></div>
            </div>
        <?php endif; ?>

        <?php if ($flashSuccess !== null): ?>
            <div class="alert alert-success d-flex align-items-center gap-2 small py-2" role="alert">
                <i class="bi bi-check-circle-fill flex-shrink-0"></i>
                <div><?= htmlspecialchars($flashSuccess) ?></div>
            </div>
        <?php endif; ?>

        <form method="POST" action="<?= base_url('controllers/AuthController.php?action=login') ?>" autocomplete="off">
            <input type="hidden" name="action" value="login">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

            <div class="mb-3">
                <label for="username" class="form-label fw-semibold small">Username</label>
                <div class="input-group">
                    <span class="input-group-text bg-light text-muted">
                        <i class="bi bi-person-fill"></i>
                    </span>
                    <input type="text"
                           class="form-control"
                           id="username"
                           name="username"
                           placeholder="Masukkan username"
                           value="<?= htmlspecialchars($oldUsername) ?>"
                           required
                           autofocus>
                </div>
            </div>

            <div class="mb-4">
                <label for="password" class="form-label fw-semibold small">Kata Sandi</label>
                <div class="input-group">
                    <span class="input-group-text bg-light text-muted">
                        <i class="bi bi-lock-fill"></i>
                    </span>
                    <input type="password"
                           class="form-control"
                           id="password"
                           name="password"
                           placeholder="Masukkan kata sandi"
                           required>
                    <button class="btn btn-outline-secondary" type="button" id="togglePassword" title="Tampilkan/Sembunyikan Sandi">
                        <i class="bi bi-eye"></i>
                    </button>
                </div>
            </div>

            <div class="d-grid">
                <button type="submit" class="btn btn-login">
                    <i class="bi bi-box-arrow-in-right me-1"></i> Masuk ke Sistem
                </button>
            </div>
        </form>
    </div>

    <div class="px-4 py-3 bg-light border-top text-center">
        <small class="text-muted">Akses terbatas untuk personel gudang &amp; pengadaan terdaftar.</small>
    </div>
</main>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const passInput = document.getElementById('password');
    const toggleBtn = document.getElementById('togglePassword');

    toggleBtn.addEventListener('click', function () {
        const isHidden = passInput.type === 'password';
        passInput.type = isHidden ? 'text' : 'password';
        toggleBtn.innerHTML = isHidden ? '<i class="bi bi-eye-slash"></i>' : '<i class="bi bi-eye"></i>';
    });
});
</script>
</body>
</html>
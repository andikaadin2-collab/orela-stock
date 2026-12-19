<?php
// Proteksi halaman: wajib login sebelum mengakses dashboard
require_once __DIR__ . '/../../config/auth_middleware.php';
require_login();

// Fallback helper label_role() jika belum didefinisikan di config/app.php atau header.php
if (!function_exists('label_role')) {
    function label_role(string $role): string
    {
        return match ($role) {
            'ADMIN_GUDANG' => 'Admin / Kepala Gudang',
            'STAF_GUDANG'  => 'Staf Gudang / Storekeeper',
            'PURCHASING'   => 'Staf Pengadaan / Purchasing',
            default        => $role,
        };
    }
}

$namaLengkap = $_SESSION['user']['nama_lengkap'] ?? 'Pengguna';
$role        = $_SESSION['user']['role'] ?? '';

$pageTitle = 'Dashboard Utama';
require_once __DIR__ . '/../layouts/header.php';
?>

<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-lg-8 col-md-10">
            <div class="card border-0 shadow-sm rounded-3">
                <div class="card-body p-4 p-md-5 text-center">
                    <div class="mb-3">
                        <span class="d-inline-flex align-items-center justify-content-center rounded-circle bg-primary bg-opacity-10 text-primary"
                              style="width: 64px; height: 64px; font-size: 1.75rem;">
                            <i class="bi bi-person-check-fill"></i>
                        </span>
                    </div>

                    <p class="text-uppercase text-muted fw-semibold small mb-1">
                        Selamat Datang di <?= htmlspecialchars(APP_NAME) ?>
                    </p>

                    <h1 class="h3 fw-bold text-dark mb-2">
                        <?= htmlspecialchars($namaLengkap) ?>
                    </h1>

                    <div class="mb-4">
                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-3 py-2 fs-6 fw-semibold">
                            <i class="bi bi-shield-check me-1"></i>
                            <?= htmlspecialchars(label_role($role)) ?>
                        </span>
                    </div>

                    <p class="text-muted mb-4 mx-auto" style="max-width: 520px;">
                        Sesi login Anda aktif. Gunakan pintasan di bawah ini untuk mengelola profil akun atau mendaftarkan pengguna baru ke dalam sistem.
                    </p>

                    <div class="d-flex flex-wrap justify-content-center gap-3">
                        <a href="../auth/register.php" class="btn btn-primary px-4 py-2 fw-semibold">
                            <i class="bi bi-person-plus-fill me-1"></i> Registrasi User
                        </a>
                        <a href="../auth/profil.php" class="btn btn-outline-secondary px-4 py-2 fw-semibold">
                            <i class="bi bi-person-circle me-1"></i> Profil
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../layouts/footer.php'; ?>
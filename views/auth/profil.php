<?php
// 1. Proteksi halaman: wajib login
require_once __DIR__ . '/../../config/auth_middleware.php';
require_login();

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/password_helper.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Inisialisasi CSRF token jika belum ada
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$userId = (int) $_SESSION['user']['id_user'];

// 2. Ambil data terbaru user dari database (termasuk no_hp dan hash password saat ini)
$stmtUser = $pdo->prepare(
    'SELECT id_user, nama_lengkap, username, no_hp, role, status_aktif, password
     FROM user
     WHERE id_user = :id_user
     LIMIT 1'
);
$stmtUser->execute([':id_user' => $userId]);
$userData = $stmtUser->fetch(PDO::FETCH_ASSOC);

if (!$userData) {
    redirect('controllers/AuthController.php?action=logout');
}

// Sinkronkan kembali data dasar di sesi agar selalu mutakhir
$_SESSION['user']['username']     = $userData['username'];
$_SESSION['user']['nama_lengkap'] = $userData['nama_lengkap'];
$_SESSION['user']['role']         = $userData['role'];

$errors = [];
$successMessage = null;

// 3. Proses form ubah kata sandi sebelum memuat header.php
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedToken     = $_POST['csrf_token'] ?? '';
    $currentPassword = $_POST['current_password'] ?? '';
    $newPassword     = $_POST['new_password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    // Validasi CSRF token
    if (!hash_equals($_SESSION['csrf_token'], $postedToken)) {
        $errors[] = 'Sesi formulir tidak valid (CSRF token tidak cocok). Silakan muat ulang halaman.';
    }

    // Validasi input wajib
    if ($currentPassword === '') {
        $errors[] = 'Kata sandi lama wajib diisi.';
    } elseif (!password_verify($currentPassword, $userData['password'])) {
        $errors[] = 'Kata sandi lama yang Anda masukkan tidak sesuai.';
    }

    if ($newPassword === '') {
        $errors[] = 'Kata sandi baru wajib diisi.';
    } else {
        // Cek kekuatan kata sandi baru menggunakan helper kebijakan keamanan
        $strengthErrors = validate_strong_password(
            $newPassword,
            (string) $userData['username'],
            (string) ($userData['no_hp'] ?? '')
        );
        if (!empty($strengthErrors)) {
            $errors = array_merge($errors, $strengthErrors);
        }

        if ($currentPassword !== '' && hash_equals($currentPassword, $newPassword)) {
            $errors[] = 'Kata sandi baru tidak boleh sama dengan kata sandi lama.';
        }
    }

    if ($newPassword !== $confirmPassword) {
        $errors[] = 'Konfirmasi kata sandi baru tidak cocok.';
    }

    // Simpan hash kata sandi baru ke tabel `user`
    if (empty($errors)) {
        try {
            $newHash = password_hash($newPassword, PASSWORD_BCRYPT);

            $stmtUpdate = $pdo->prepare(
                'UPDATE user SET password = :password WHERE id_user = :id_user'
            );
            $stmtUpdate->execute([
                ':password' => $newHash,
                ':id_user'  => $userId,
            ]);

            // Perbarui hash di variabel lokal & regenerasi token sesi
            $userData['password'] = $newHash;
            session_regenerate_id(true);
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

            $successMessage = 'Kata sandi Anda berhasil diperbarui.';
        } catch (PDOException $e) {
            $errors[] = 'Terjadi kesalahan database saat memperbarui kata sandi.';
        }
    }
}

// Mapping label peran agar lebih informatif di tampilan
$roleLabels = [
    'ADMIN_GUDANG' => 'Admin / Kepala Gudang',
    'STAF_GUDANG'  => 'Staf Gudang / Storekeeper',
    'PURCHASING'   => 'Staf Pengadaan / Purchasing',
];
$roleDisplay = $roleLabels[$userData['role']] ?? $userData['role'];

$pageTitle = 'Profil Pengguna';
require_once __DIR__ . '/../layouts/header.php';
?>

<div class="container py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
        <div>
            <h1 class="h4 fw-bold mb-1 text-dark">
                <i class="bi bi-person-circle text-primary me-2"></i>Profil Akun Pengguna
            </h1>
            <p class="text-muted small mb-0">
                Informasi identitas akun aktif dan pengaturan keamanan kata sandi Anda pada sistem ORELA-STOCK.
            </p>
        </div>
        <a href="<?= base_url('views/laporan/dashboard.php') ?>" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i> Kembali ke Dashboard
        </a>
    </div>

    <div class="row g-4">
        <!-- Kolom Kiri: Informasi Data User -->
        <div class="col-lg-5">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white border-bottom py-3">
                    <h2 class="h6 fw-bold mb-0 text-dark">
                        <i class="bi bi-person-vcard-fill text-primary me-2"></i>Informasi Akun
                    </h2>
                </div>
                <div class="card-body p-4">
                    <div class="d-flex align-items-center gap-3 pb-3 mb-3 border-bottom">
                        <div class="rounded-circle bg-primary bg-opacity-10 text-primary d-flex align-items-center justify-content-center fw-bold fs-4"
                             style="width: 56px; height: 56px;">
                            <?= htmlspecialchars(mb_strtoupper(mb_substr($userData['nama_lengkap'], 0, 1, 'UTF-8'), 'UTF-8')) ?>
                        </div>
                        <div>
                            <div class="fw-bold fs-5 text-dark"><?= htmlspecialchars($userData['nama_lengkap']) ?></div>
                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle">
                                <?= htmlspecialchars($roleDisplay) ?>
                            </span>
                        </div>
                    </div>

                    <dl class="row mb-0 small">
                        <dt class="col-sm-4 text-muted mb-2">Nama Lengkap</dt>
                        <dd class="col-sm-8 fw-semibold text-dark mb-2">
                            <?= htmlspecialchars($userData['nama_lengkap']) ?>
                        </dd>

                        <dt class="col-sm-4 text-muted mb-2">Username</dt>
                        <dd class="col-sm-8 mb-2">
                            <code><?= htmlspecialchars($userData['username']) ?></code>
                        </dd>

                        <dt class="col-sm-4 text-muted mb-2">Nomor HP</dt>
                        <dd class="col-sm-8 text-dark mb-2">
                            <?= htmlspecialchars($userData['no_hp'] ?: '-') ?>
                        </dd>

                        <dt class="col-sm-4 text-muted mb-2">Peran (Role)</dt>
                        <dd class="col-sm-8 mb-2">
                            <span class="badge bg-dark"><?= htmlspecialchars($userData['role']) ?></span>
                            <span class="text-muted ms-1">(<?= htmlspecialchars($roleDisplay) ?>)</span>
                        </dd>

                        <dt class="col-sm-4 text-muted mb-0">Status Akun</dt>
                        <dd class="col-sm-8 mb-0">
                            <?php if ((int) $userData['status_aktif'] === 1): ?>
                                <span class="badge bg-success">Aktif</span>
                            <?php else: ?>
                                <span class="badge bg-secondary">Nonaktif</span>
                            <?php endif; ?>
                        </dd>
                    </dl>
                </div>
            </div>
        </div>

        <!-- Kolom Kanan: Form Ubah Kata Sandi -->
        <div class="col-lg-7">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white border-bottom py-3">
                    <h2 class="h6 fw-bold mb-0 text-dark">
                        <i class="bi bi-shield-lock-fill text-primary me-2"></i>Ubah Kata Sandi
                    </h2>
                </div>
                <div class="card-body p-4">
                    <?php if ($successMessage !== null): ?>
                        <div class="alert alert-success d-flex align-items-center gap-2 small" role="alert">
                            <i class="bi bi-check-circle-fill flex-shrink-0"></i>
                            <div><?= htmlspecialchars($successMessage) ?></div>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($errors)): ?>
                        <div class="alert alert-danger small" role="alert">
                            <div class="fw-semibold mb-1">
                                <i class="bi bi-exclamation-triangle-fill me-1"></i>Gagal memperbarui kata sandi:
                            </div>
                            <ul class="mb-0 ps-3">
                                <?php foreach ($errors as $err): ?>
                                    <li><?= htmlspecialchars($err) ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="" autocomplete="off">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

                        <div class="mb-3">
                            <label for="current_password" class="form-label fw-semibold small">
                                Kata Sandi Lama <span class="text-danger">*</span>
                            </label>
                            <div class="input-group">
                                <input type="password"
                                       class="form-control"
                                       id="current_password"
                                       name="current_password"
                                       placeholder="Masukkan kata sandi saat ini"
                                       required>
                                <button class="btn btn-outline-secondary toggle-pwd" type="button" data-target="current_password" title="Tampilkan/Sembunyikan">
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="new_password" class="form-label fw-semibold small">
                                Kata Sandi Baru <span class="text-danger">*</span>
                            </label>
                            <div class="input-group">
                                <input type="password"
                                       class="form-control"
                                       id="new_password"
                                       name="new_password"
                                       placeholder="Minimal 8 karakter kombinasi"
                                       required>
                                <button class="btn btn-outline-secondary toggle-pwd" type="button" data-target="new_password" title="Tampilkan/Sembunyikan">
                                    <i class="bi bi-eye"></i>
                                </button>
                                <button class="btn btn-outline-primary" type="button" id="btnGenerateNewPwd" title="Buat Rekomendasi Sandi Kuat">
                                    <i class="bi bi-magic me-1"></i> Acak
                                </button>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="confirm_password" class="form-label fw-semibold small">
                                Konfirmasi Kata Sandi Baru <span class="text-danger">*</span>
                            </label>
                            <div class="input-group">
                                <input type="password"
                                       class="form-control"
                                       id="confirm_password"
                                       name="confirm_password"
                                       placeholder="Ulangi kata sandi baru"
                                       required>
                                <button class="btn btn-outline-secondary toggle-pwd" type="button" data-target="confirm_password" title="Tampilkan/Sembunyikan">
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>
                        </div>

                        <div class="alert alert-light border small text-muted mb-4">
                            <div class="fw-semibold text-dark mb-1">
                                <i class="bi bi-info-circle-fill text-primary me-1"></i>Ketentuan Kata Sandi Baru:
                            </div>
                            <ul class="mb-0 ps-3">
                                <li>Minimal <strong>8 karakter</strong> dengan kombinasi huruf besar, huruf kecil, angka, dan simbol khusus (<code>@ # $ % _ * \ /</code>).</li>
                                <li>Tidak mengandung pola berurutan atau urutan keyboard (seperti <code>1234</code>, <code>abcd</code>, atau <code>qwerty</code>).</li>
                                <li>Tidak mengandung <strong>username</strong> atau <strong>nomor HP</strong> Anda.</li>
                            </ul>
                        </div>

                        <div class="d-flex justify-content-end gap-2">
                            <button type="reset" class="btn btn-light border">Reset</button>
                            <button type="submit" class="btn btn-primary fw-semibold px-4">
                                <i class="bi bi-check2-circle me-1"></i> Simpan Kata Sandi Baru
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    // Toggle tampilkan/sembunyikan per input password
    document.querySelectorAll('.toggle-pwd').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const target = document.getElementById(this.getAttribute('data-target'));
            if (!target) return;
            const isHidden = target.type === 'password';
            target.type = isHidden ? 'text' : 'password';
            this.innerHTML = isHidden ? '<i class="bi bi-eye-slash"></i>' : '<i class="bi bi-eye"></i>';
        });
    });

    // Generator kata sandi acak sesuai aturan validate_strong_password()
    const btnGen = document.getElementById('btnGenerateNewPwd');
    if (btnGen) {
        btnGen.addEventListener('click', function () {
            const upper   = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
            const lower   = 'abcdefghijkmnopqrstuvwxyz';
            const digits  = '23456789';
            const symbols = '@#$%_*/';
            const all     = upper + lower + digits + symbols;

            const pick = (pool) => pool[Math.floor(Math.random() * pool.length)];
            const chars = [
                pick(upper), pick(upper),
                pick(lower), pick(lower),
                pick(digits), pick(digits),
                pick(symbols), pick(symbols)
            ];

            while (chars.length < 12) {
                chars.push(pick(all));
            }

            for (let i = chars.length - 1; i > 0; i--) {
                const j = Math.floor(Math.random() * (i + 1));
                [chars[i], chars[j]] = [chars[j], chars[i]];
            }

            const generated = chars.join('');
            const newPwdInput = document.getElementById('new_password');
            const confirmPwdInput = document.getElementById('confirm_password');

            newPwdInput.value = generated;
            confirmPwdInput.value = generated;
            newPwdInput.type = 'text';
            confirmPwdInput.type = 'text';
        });
    }
});
</script>

<?php require_once __DIR__ . '/../layouts/footer.php'; ?>
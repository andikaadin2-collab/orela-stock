<?php
// Kunci halaman: hanya ADMIN_GUDANG (Kepala Gudang) yang boleh membuat akun pengguna baru
require_once __DIR__ . '/../../config/auth_middleware.php';
require_role(['ADMIN_GUDANG']);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/password_helper.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Inisialisasi CSRF Token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/**
 * Fallback validator kebijakan sandi jika nama fungsi di password_helper.php berbeda
 */
function cekKebijakanSandi(string $password): array
{
    if (function_exists('validate_strong_password')) {
        return validate_strong_password($password);
    }
    if (function_exists('validasi_password_kuat')) {
        return validasi_password_kuat($password);
    }

    $errors = [];
    if (strlen($password) < 10) {
        $errors[] = 'Kata sandi minimal 10 karakter.';
    }
    if (!preg_match('/[A-Z]/', $password)) {
        $errors[] = 'Kata sandi wajib mengandung minimal 1 huruf kapital.';
    }
    if (!preg_match('/[a-z]/', $password)) {
        $errors[] = 'Kata sandi wajib mengandung minimal 1 huruf kecil.';
    }
    if (!preg_match('/[0-9]/', $password)) {
        $errors[] = 'Kata sandi wajib mengandung minimal 1 angka.';
    }
    if (!preg_match('/[\W_]/', $password)) {
        $errors[] = 'Kata sandi wajib mengandung minimal 1 simbol/karakter khusus.';
    }
    if (preg_match('/(1234|2345|3456|4567|5678|6789|abcd|qwerty|password|orela)/i', $password)) {
        $errors[] = 'Kata sandi tidak boleh mengandung pola berurutan atau kata umum.';
    }

    return $errors;
}

/**
 * Helper untuk membuat kode unik otomatis berbasis urutan ID user berikutnya
 * apabila Admin mengosongkan kolom kode/nomor registrasi sub-peran.
 */
function generateKodeUnikSubPeran(PDO $pdo, string $table, string $column, string $prefix): string
{
    $stmt = $pdo->query("SELECT COALESCE(MAX(id_user), 0) + 1 AS next_num FROM user");
    $nextNum = (int) $stmt->fetchColumn();

    do {
        $candidate = sprintf('%s-%03d', $prefix, $nextNum);
        $check = $pdo->prepare("SELECT COUNT(*) FROM {$table} WHERE {$column} = :kode");
        $check->execute([':kode' => $candidate]);
        $exists = (int) $check->fetchColumn() > 0;
        $nextNum++;
    } while ($exists);

    return $candidate;
}

// Ambil pratinjau kode otomatis berikutnya untuk ditampilkan di form
$previewKodeAdmin = generateKodeUnikSubPeran($pdo, 'admin_gudang', 'kode_kepala_gudang', 'KPG');
$previewNoRegStaf = generateKodeUnikSubPeran($pdo, 'staf_gudang', 'no_reg_storekeeper', 'SKP');

$errors = [];
$successData = null;

// Nilai default / sticky form
$old = [
    'nama_lengkap'        => '',
    'username'            => '',
    'no_hp'               => '',
    'role'                => 'STAF_GUDANG',
    'status_aktif'        => '1',
    // Sub-peran ADMIN_GUDANG
    'kode_kepala_gudang'  => '',
    'area_tanggung_jawab' => 'Gudang Utama & Pengendalian Stok',
    // Sub-peran STAF_GUDANG
    'no_reg_storekeeper'  => '',
    // Sub-peran PURCHASING
    'spesialisasi_vendor' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validasi CSRF
    $postedToken = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'], $postedToken)) {
        $errors[] = 'Sesi formulir tidak valid (CSRF token mismatch). Silakan muat ulang halaman.';
    }

    // Ambil dan sanitasi input utama
    $old['nama_lengkap']        = trim($_POST['nama_lengkap'] ?? '');
    $old['username']            = trim($_POST['username'] ?? '');
    $old['no_hp']               = trim($_POST['no_hp'] ?? '');
    $old['role']                = strtoupper(trim($_POST['role'] ?? ''));
    $old['status_aktif']        = isset($_POST['status_aktif']) && $_POST['status_aktif'] === '0' ? '0' : '1';

    // Ambil input sub-peran
    $old['kode_kepala_gudang']  = strtoupper(trim($_POST['kode_kepala_gudang'] ?? ''));
    $old['area_tanggung_jawab'] = trim($_POST['area_tanggung_jawab'] ?? '');
    $old['no_reg_storekeeper']  = strtoupper(trim($_POST['no_reg_storekeeper'] ?? ''));
    $old['spesialisasi_vendor'] = trim($_POST['spesialisasi_vendor'] ?? '');

    $password        = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    // Validasi field utama tabel `user`
    if ($old['nama_lengkap'] === '') {
        $errors[] = 'Nama lengkap wajib diisi.';
    }
    if ($old['username'] === '' || !preg_match('/^[a-zA-Z0-9._-]{4,30}$/', $old['username'])) {
        $errors[] = 'Username harus 4–30 karakter (huruf, angka, titik, garis bawah, atau tanda hubung).';
    }
    if ($old['no_hp'] === '' || !preg_match('/^[0-9+\-\s]{8,20}$/', $old['no_hp'])) {
        $errors[] = 'Nomor HP tidak valid (8–20 digit angka).';
    }

    $allowedRoles = ['ADMIN_GUDANG', 'STAF_GUDANG', 'PURCHASING'];
    if (!in_array($old['role'], $allowedRoles, true)) {
        $errors[] = 'Peran pengguna tidak valid.';
    }

    // Validasi kata sandi & konfirmasi
    $passwordErrors = cekKebijakanSandi($password);
    if (!empty($passwordErrors)) {
        $errors = array_merge($errors, $passwordErrors);
    }
    if ($password !== $confirmPassword) {
        $errors[] = 'Konfirmasi kata sandi tidak cocok.';
    }

    // Validasi atribut spesifik per sub-peran
    if ($old['role'] === 'ADMIN_GUDANG') {
        if ($old['area_tanggung_jawab'] === '') {
            $errors[] = 'Area tanggung jawab wajib diisi untuk peran Admin / Kepala Gudang.';
        }
    } elseif ($old['role'] === 'PURCHASING') {
        if ($old['spesialisasi_vendor'] === '') {
            $errors[] = 'Spesialisasi vendor wajib diisi untuk peran Purchasing.';
        }
    }

    // Cek keunikan username dan kode sub-peran sebelum transaksi
    if (empty($errors)) {
        $stmtCheckUser = $pdo->prepare('SELECT COUNT(*) FROM user WHERE username = :username');
        $stmtCheckUser->execute([':username' => $old['username']]);
        if ((int) $stmtCheckUser->fetchColumn() > 0) {
            $errors[] = 'Username "' . htmlspecialchars($old['username']) . '" sudah terdaftar. Gunakan username lain.';
        }

        if ($old['role'] === 'ADMIN_GUDANG' && $old['kode_kepala_gudang'] !== '') {
            $stmtCheckKode = $pdo->prepare('SELECT COUNT(*) FROM admin_gudang WHERE kode_kepala_gudang = :kode');
            $stmtCheckKode->execute([':kode' => $old['kode_kepala_gudang']]);
            if ((int) $stmtCheckKode->fetchColumn() > 0) {
                $errors[] = 'Kode Kepala Gudang "' . htmlspecialchars($old['kode_kepala_gudang']) . '" sudah digunakan.';
            }
        } elseif ($old['role'] === 'STAF_GUDANG' && $old['no_reg_storekeeper'] !== '') {
            $stmtCheckReg = $pdo->prepare('SELECT COUNT(*) FROM staf_gudang WHERE no_reg_storekeeper = :noreg');
            $stmtCheckReg->execute([':noreg' => $old['no_reg_storekeeper']]);
            if ((int) $stmtCheckReg->fetchColumn() > 0) {
                $errors[] = 'No. Registrasi Storekeeper "' . htmlspecialchars($old['no_reg_storekeeper']) . '" sudah digunakan.';
            }
        }
    }

    // Eksekusi penyimpanan dalam satu transaksi database atomik
    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            $hashedPassword = password_hash($password, PASSWORD_BCRYPT);

            // 1. Insert ke tabel induk `user` (termasuk kolom wajib `role`)
            $stmtUser = $pdo->prepare(
                'INSERT INTO user (username, password, nama_lengkap, no_hp, role, status_aktif)
                 VALUES (:username, :password, :nama_lengkap, :no_hp, :role, :status_aktif)'
            );
            $stmtUser->execute([
                ':username'     => $old['username'],
                ':password'     => $hashedPassword,
                ':nama_lengkap' => $old['nama_lengkap'],
                ':no_hp'        => $old['no_hp'],
                ':role'         => $old['role'],
                ':status_aktif' => (int) $old['status_aktif'],
            ]);

            $newUserId = (int) $pdo->lastInsertId();
            $subRoleIdentifier = '';

            // 2. Insert otomatis ke tabel sub-peran sesuai skema database/orela_stock.sql
            if ($old['role'] === 'ADMIN_GUDANG') {
                $kodeKepalaGudang = $old['kode_kepala_gudang'] !== ''
                    ? $old['kode_kepala_gudang']
                    : generateKodeUnikSubPeran($pdo, 'admin_gudang', 'kode_kepala_gudang', 'KPG');

                $stmtAdmin = $pdo->prepare(
                    'INSERT INTO admin_gudang (id_user, kode_kepala_gudang, area_tanggung_jawab)
                     VALUES (:id_user, :kode_kepala_gudang, :area_tanggung_jawab)'
                );
                $stmtAdmin->execute([
                    ':id_user'             => $newUserId,
                    ':kode_kepala_gudang'  => $kodeKepalaGudang,
                    ':area_tanggung_jawab' => $old['area_tanggung_jawab'],
                ]);
                $subRoleIdentifier = 'Kode Kepala Gudang: ' . $kodeKepalaGudang . ' | Area: ' . $old['area_tanggung_jawab'];

            } elseif ($old['role'] === 'STAF_GUDANG') {
                $noRegStorekeeper = $old['no_reg_storekeeper'] !== ''
                    ? $old['no_reg_storekeeper']
                    : generateKodeUnikSubPeran($pdo, 'staf_gudang', 'no_reg_storekeeper', 'SKP');

                $stmtStaf = $pdo->prepare(
                    'INSERT INTO staf_gudang (id_user, no_reg_storekeeper)
                     VALUES (:id_user, :no_reg_storekeeper)'
                );
                $stmtStaf->execute([
                    ':id_user'            => $newUserId,
                    ':no_reg_storekeeper' => $noRegStorekeeper,
                ]);
                $subRoleIdentifier = 'No. Reg. Storekeeper: ' . $noRegStorekeeper;

            } elseif ($old['role'] === 'PURCHASING') {
                $stmtPurch = $pdo->prepare(
                    'INSERT INTO purchasing (id_user, spesialisasi_vendor)
                     VALUES (:id_user, :spesialisasi_vendor)'
                );
                $stmtPurch->execute([
                    ':id_user'             => $newUserId,
                    ':spesialisasi_vendor' => $old['spesialisasi_vendor'],
                ]);
                $subRoleIdentifier = 'Spesialisasi Vendor: ' . $old['spesialisasi_vendor'];
            }

            $pdo->commit();

            // Simpan ringkasan akun baru untuk ditampilkan kepada Admin
            $successData = [
                'id_user'      => $newUserId,
                'nama_lengkap' => $old['nama_lengkap'],
                'username'     => $old['username'],
                'role'         => $old['role'],
                'detail_peran' => $subRoleIdentifier,
                'status_aktif' => $old['status_aktif'] === '1' ? 'Aktif' : 'Nonaktif',
            ];

            // Reset form & perbarui pratinjau kode berikutnya
            $old = [
                'nama_lengkap'        => '',
                'username'            => '',
                'no_hp'               => '',
                'role'                => 'STAF_GUDANG',
                'status_aktif'        => '1',
                'kode_kepala_gudang'  => '',
                'area_tanggung_jawab' => 'Gudang Utama & Pengendalian Stok',
                'no_reg_storekeeper'  => '',
                'spesialisasi_vendor' => '',
            ];
            $previewKodeAdmin = generateKodeUnikSubPeran($pdo, 'admin_gudang', 'kode_kepala_gudang', 'KPG');
            $previewNoRegStaf = generateKodeUnikSubPeran($pdo, 'staf_gudang', 'no_reg_storekeeper', 'SKP');
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($e->getCode() === '23000') {
                $errors[] = 'Gagal menyimpan: terjadi duplikasi data unik (username atau kode sub-peran sudah terdaftar).';
            } else {
                $errors[] = 'Kesalahan database saat menyimpan akun: ' . htmlspecialchars($e->getMessage());
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registrasi Akun Pengguna — ORELA-STOCK</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        body {
            background-color: #f1f5f9;
            font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
        }
        .navbar-orela {
            background-color: #0f2942;
        }
        .card-register {
            border: none;
            border-radius: 12px;
            box-shadow: 0 4px 20px rgba(15, 41, 66, 0.08);
        }
        .role-section {
            background-color: #f8fafc;
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            padding: 1.25rem;
        }
        .badge-role-admin {
            background-color: #0f766e;
            color: #ffffff;
        }
    </style>
</head>
<body>

<nav class="navbar navbar-expand-lg navbar-dark navbar-orela mb-4">
    <div class="container">
        <a class="navbar-brand fw-bold d-flex align-items-center gap-2" href="../laporan/dashboard.php">
            <i class="bi bi-box-seam-fill text-info"></i>
            <span>ORELA-STOCK</span>
            <span class="badge bg-secondary fw-normal fs-6">PT Orela Shipyard</span>
        </a>
        <div class="d-flex align-items-center gap-3">
            <span class="badge badge-role-admin px-3 py-2">
                <i class="bi bi-shield-lock-fill me-1"></i> Mode Admin Gudang
            </span>
            <a href="../laporan/dashboard.php" class="btn btn-outline-light btn-sm">
                <i class="bi bi-arrow-left me-1"></i> Kembali ke Dashboard
            </a>
        </div>
    </div>
</nav>

<main class="container pb-5">
    <div class="row justify-content-center">
        <div class="col-lg-8">

            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <div class="fw-semibold mb-1"><i class="bi bi-exclamation-triangle-fill me-1"></i> Pendaftaran Akun Gagal:</div>
                    <ul class="mb-0 ps-3">
                        <?php foreach ($errors as $err): ?>
                            <li><?= htmlspecialchars($err) ?></li>
                        <?php endforeach; ?>
                    </ul>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
                </div>
            <?php endif; ?>

            <?php if ($successData !== null): ?>
                <div class="alert alert-success border-success" role="alert">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <h6 class="alert-heading fw-bold mb-0">
                            <i class="bi bi-check-circle-fill me-1"></i> Akun Pengguna Berhasil Dibuat!
                        </h6>
                        <span class="badge bg-success">ID User #<?= (int) $successData['id_user'] ?></span>
                    </div>
                    <p class="mb-2 small">Data akun induk dan profil sub-peran telah tersimpan dalam satu transaksi database:</p>
                    <div class="bg-white rounded p-3 border small">
                        <div class="row g-2">
                            <div class="col-sm-6"><strong>Nama Lengkap:</strong> <?= htmlspecialchars($successData['nama_lengkap']) ?></div>
                            <div class="col-sm-6"><strong>Username:</strong> <code><?= htmlspecialchars($successData['username']) ?></code></div>
                            <div class="col-sm-6"><strong>Peran Sistem:</strong> <?= htmlspecialchars($successData['role']) ?></div>
                            <div class="col-sm-6"><strong>Status Akun:</strong> <?= htmlspecialchars($successData['status_aktif']) ?></div>
                            <div class="col-12"><strong>Atribut Sub-Peran:</strong> <?= htmlspecialchars($successData['detail_peran']) ?></div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <div class="card card-register">
                <div class="card-header bg-white border-bottom py-3 px-4">
                    <h5 class="mb-1 fw-bold text-dark">
                        <i class="bi bi-person-plus-fill text-primary me-2"></i>Registrasi Akun Pengguna Baru (UC-02)
                    </h5>
                    <p class="text-muted small mb-0">
                        Halaman khusus Admin / Kepala Gudang untuk mendaftarkan akun operasional dan menginisialisasi entitas sub-peran terkait.
                    </p>
                </div>

                <div class="card-body p-4">
                    <form method="POST" action="" id="formRegisterUser" novalidate>
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

                        <!-- Bagian 1: Identitas Utama Tabel `user` -->
                        <h6 class="text-uppercase text-muted fw-bold small mb-3">1. Data Akun Utama (Tabel User)</h6>
                        <div class="row g-3 mb-4">
                            <div class="col-md-6">
                                <label for="nama_lengkap" class="form-label fw-semibold">Nama Lengkap <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="nama_lengkap" name="nama_lengkap"
                                       placeholder="Contoh: Budi Santoso"
                                       value="<?= htmlspecialchars($old['nama_lengkap']) ?>" required>
                            </div>

                            <div class="col-md-6">
                                <label for="username" class="form-label fw-semibold">Username Login <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="username" name="username"
                                       placeholder="Contoh: budi.gudang"
                                       value="<?= htmlspecialchars($old['username']) ?>" required>
                                <div class="form-text">4–30 karakter (huruf, angka, titik, atau underscore).</div>
                            </div>

                            <div class="col-md-6">
                                <label for="no_hp" class="form-label fw-semibold">Nomor HP / WhatsApp <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="no_hp" name="no_hp"
                                       placeholder="Contoh: 081234567890"
                                       value="<?= htmlspecialchars($old['no_hp']) ?>" required>
                            </div>

                            <div class="col-md-6">
                                <label for="status_aktif" class="form-label fw-semibold">Status Akun</label>
                                <select class="form-select" id="status_aktif" name="status_aktif">
                                    <option value="1" <?= $old['status_aktif'] === '1' ? 'selected' : '' ?>>Aktif (Langsung Dapat Login)</option>
                                    <option value="0" <?= $old['status_aktif'] === '0' ? 'selected' : '' ?>>Nonaktif (Ditangguhkan)</option>
                                </select>
                            </div>
                        </div>

                        <!-- Bagian 2: Pemilihan Peran & Atribut Sub-Tabel ISA -->
                        <h6 class="text-uppercase text-muted fw-bold small mb-3">2. Peran &amp; Profil Sub-Peran (Relasi ISA)</h6>
                        <div class="mb-3">
                            <label for="role" class="form-label fw-semibold">Pilih Peran Pengguna <span class="text-danger">*</span></label>
                            <select class="form-select form-select-lg" id="role" name="role" required>
                                <option value="STAF_GUDANG" <?= $old['role'] === 'STAF_GUDANG' ? 'selected' : '' ?>>
                                    STAF_GUDANG — Staf Gudang / Storekeeper
                                </option>
                                <option value="PURCHASING" <?= $old['role'] === 'PURCHASING' ? 'selected' : '' ?>>
                                    PURCHASING — Staf Pengadaan / Buyer
                                </option>
                                <option value="ADMIN_GUDANG" <?= $old['role'] === 'ADMIN_GUDANG' ? 'selected' : '' ?>>
                                    ADMIN_GUDANG — Admin / Kepala Gudang
                                </option>
                            </select>
                        </div>

                        <!-- Sub-Form: ADMIN_GUDANG -->
                        <div id="section-ADMIN_GUDANG" class="role-section mb-4 d-none">
                            <div class="fw-semibold text-teal mb-2">
                                <i class="bi bi-person-badge-fill me-1"></i> Detail Tabel <code>admin_gudang</code>
                            </div>
                            <div class="row g-3">
                                <div class="col-md-5">
                                    <label for="kode_kepala_gudang" class="form-label fw-semibold">Kode Kepala Gudang (Unik)</label>
                                    <input type="text" class="form-control" id="kode_kepala_gudang" name="kode_kepala_gudang"
                                           placeholder="Otomatis: <?= htmlspecialchars($previewKodeAdmin) ?>"
                                           value="<?= htmlspecialchars($old['kode_kepala_gudang']) ?>">
                                    <div class="form-text">Kosongkan untuk auto-generate unik (<code><?= htmlspecialchars($previewKodeAdmin) ?></code>).</div>
                                </div>
                                <div class="col-md-7">
                                    <label for="area_tanggung_jawab" class="form-label fw-semibold">Area Tanggung Jawab <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" id="area_tanggung_jawab" name="area_tanggung_jawab"
                                           placeholder="Contoh: Gudang Utama & Pengendalian Stok"
                                           value="<?= htmlspecialchars($old['area_tanggung_jawab']) ?>">
                                </div>
                            </div>
                        </div>

                        <!-- Sub-Form: STAF_GUDANG -->
                        <div id="section-STAF_GUDANG" class="role-section mb-4">
                            <div class="fw-semibold text-primary mb-2">
                                <i class="bi bi-person-workspace me-1"></i> Detail Tabel <code>staf_gudang</code>
                            </div>
                            <div class="row g-3">
                                <div class="col-12">
                                    <label for="no_reg_storekeeper" class="form-label fw-semibold">No. Reg. Storekeeper (Unik)</label>
                                    <input type="text" class="form-control" id="no_reg_storekeeper" name="no_reg_storekeeper"
                                           placeholder="Otomatis: <?= htmlspecialchars($previewNoRegStaf) ?>"
                                           value="<?= htmlspecialchars($old['no_reg_storekeeper']) ?>">
                                    <div class="form-text">Kosongkan untuk auto-generate unik (<code><?= htmlspecialchars($previewNoRegStaf) ?></code>).</div>
                                </div>
                            </div>
                        </div>

                        <!-- Sub-Form: PURCHASING -->
                        <div id="section-PURCHASING" class="role-section mb-4 d-none">
                            <div class="fw-semibold text-warning-emphasis mb-2">
                                <i class="bi bi-cart-check-fill me-1"></i> Detail Tabel <code>purchasing</code>
                            </div>
                            <div class="row g-3">
                                <div class="col-12">
                                    <label for="spesialisasi_vendor" class="form-label fw-semibold">Spesialisasi Vendor <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" id="spesialisasi_vendor" name="spesialisasi_vendor"
                                           list="listSpesialisasiVendor"
                                           placeholder="Pilih atau ketik spesialisasi kategori vendor"
                                           value="<?= htmlspecialchars($old['spesialisasi_vendor']) ?>">
                                    <datalist id="listSpesialisasiVendor">
                                        <option value="Material Konstruksi & Pelat Baja">
                                        <option value="Pipa, Valve & Sistem Perpipaan Kapal">
                                        <option value="Elektrikal, Navigasi & Instrumentasi">
                                        <option value="Cat Marine, Coating & Kimia">
                                        <option value="Perlengkapan Las & Consumables Umum">
                                    </datalist>
                                </div>
                            </div>
                        </div>

                        <!-- Bagian 3: Kredensial Kata Sandi -->
                        <h6 class="text-uppercase text-muted fw-bold small mb-3">3. Keamanan Kata Sandi</h6>
                        <div class="row g-3 mb-3">
                            <div class="col-md-6">
                                <label for="password" class="form-label fw-semibold">Kata Sandi <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <input type="password" class="form-control" id="password" name="password"
                                           placeholder="Minimal 10 karakter kombinasi" required>
                                    <button class="btn btn-outline-secondary" type="button" id="btnTogglePass" title="Tampilkan/Sembunyikan">
                                        <i class="bi bi-eye"></i>
                                    </button>
                                    <button class="btn btn-outline-primary" type="button" id="btnGeneratePass" title="Generate Kata Sandi Acak Kuat">
                                        <i class="bi bi-magic me-1"></i> Acak
                                    </button>
                                </div>
                            </div>

                            <div class="col-md-6">
                                <label for="confirm_password" class="form-label fw-semibold">Konfirmasi Kata Sandi <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <input type="password" class="form-control" id="confirm_password" name="confirm_password"
                                           placeholder="Ulangi kata sandi" required>
                                    <button class="btn btn-outline-secondary" type="button" id="btnCopyPass" title="Salin Kata Sandi ke Clipboard">
                                        <i class="bi bi-clipboard"></i>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <div class="alert alert-light border small text-muted mb-4">
                            <i class="bi bi-info-circle-fill text-primary me-1"></i>
                            <strong>Kebijakan Sandi:</strong> Minimal 10 karakter dan wajib memuat huruf kapital, huruf kecil, angka, serta karakter simbol (contoh: <code>Orela#2026!</code>). Gunakan tombol <strong>Acak</strong> lalu klik ikon salin untuk menyerahkan sandi awal ke pengguna.
                        </div>

                        <div class="d-flex justify-content-end gap-2 pt-2 border-top">
                            <button type="reset" class="btn btn-light border px-4" id="btnResetForm">
                                <i class="bi bi-arrow-counterclockwise me-1"></i> Reset
                            </button>
                            <button type="submit" class="btn btn-primary px-4 fw-semibold">
                                <i class="bi bi-save-fill me-1"></i> Simpan Akun &amp; Sub-Peran
                            </button>
                        </div>
                    </form>
                </div>
            </div>

        </div>
    </div>
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const roleSelect = document.getElementById('role');
    const sections = {
        ADMIN_GUDANG: document.getElementById('section-ADMIN_GUDANG'),
        STAF_GUDANG: document.getElementById('section-STAF_GUDANG'),
        PURCHASING: document.getElementById('section-PURCHASING')
    };

    function updateRoleSection() {
        const selected = roleSelect.value;
        Object.keys(sections).forEach(function (key) {
            if (key === selected) {
                sections[key].classList.remove('d-none');
            } else {
                sections[key].classList.add('d-none');
            }
        });
    }

    roleSelect.addEventListener('change', updateRoleSection);
    updateRoleSection();

    // Toggle tampilkan/sembunyikan kata sandi
    const passInput = document.getElementById('password');
    const confirmInput = document.getElementById('confirm_password');
    const btnTogglePass = document.getElementById('btnTogglePass');

    btnTogglePass.addEventListener('click', function () {
        const isPassword = passInput.type === 'password';
        passInput.type = isPassword ? 'text' : 'password';
        confirmInput.type = isPassword ? 'text' : 'password';
        btnTogglePass.innerHTML = isPassword ? '<i class="bi bi-eye-slash"></i>' : '<i class="bi bi-eye"></i>';
    });

    // Generator kata sandi kuat sesuai kebijakan PRD
    const btnGeneratePass = document.getElementById('btnGeneratePass');
    btnGeneratePass.addEventListener('click', function () {
        const upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
        const lower = 'abcdefghijkmnopqrstuvwxyz';
        const digits = '23456789';
        const symbols = '@#$%&*!?';
        const all = upper + lower + digits + symbols;

        const pick = (str) => str[Math.floor(Math.random() * str.length)];
        let chars = [
            pick(upper), pick(upper),
            pick(lower), pick(lower),
            pick(digits), pick(digits),
            pick(symbols), pick(symbols)
        ];
        while (chars.length < 12) {
            chars.push(pick(all));
        }
        // Acak urutan karakter (Fisher-Yates)
        for (let i = chars.length - 1; i > 0; i--) {
            const j = Math.floor(Math.random() * (i + 1));
            [chars[i], chars[j]] = [chars[j], chars[i]];
        }

        const generated = chars.join('');
        passInput.value = generated;
        confirmInput.value = generated;
        passInput.type = 'text';
        confirmInput.type = 'text';
        btnTogglePass.innerHTML = '<i class="bi bi-eye-slash"></i>';
    });

    // Salin sandi ke clipboard
    const btnCopyPass = document.getElementById('btnCopyPass');
    btnCopyPass.addEventListener('click', function () {
        if (!passInput.value) return;
        navigator.clipboard.writeText(passInput.value).then(function () {
            btnCopyPass.innerHTML = '<i class="bi bi-check-lg text-success"></i>';
            setTimeout(() => {
                btnCopyPass.innerHTML = '<i class="bi bi-clipboard"></i>';
            }, 1500);
        });
    });

    document.getElementById('btnResetForm').addEventListener('click', function () {
        setTimeout(updateRoleSection, 10);
    });
});
</script>
</body>
</html>
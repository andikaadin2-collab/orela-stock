<?php

declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/auth_middleware.php';
require_once __DIR__ . '/../../services/StockService.php';

// Wajib: hanya ADMIN_GUDANG dan STAF_GUDANG yang dapat mengakses halaman ini
require_role(['ADMIN_GUDANG', 'STAF_GUDANG']);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Pastikan CSRF token tersedia di session
if (empty($_SESSION['csrf_token']) && !function_exists('generate_csrf_token')) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$id_user_login = (int) ($_SESSION['id_user'] ?? $_SESSION['user_id'] ?? 0);
$role_login    = (string) ($_SESSION['role'] ?? '');

$stockService    = new StockService($pdo);
$success_message = '';
$error_message   = '';

// ============================================================================
// PEMROSESAN FORM POST
// ============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // Validasi CSRF token pada setiap aksi POST
        if (function_exists('verify_csrf_token')) {
            call_user_func('verify_csrf_token');
        } else {
            $sessionToken = (string) ($_SESSION['csrf_token'] ?? '');
            $postToken    = (string) ($_POST['csrf_token'] ?? '');
            if ($sessionToken === '' || $postToken === '' || !hash_equals($sessionToken, $postToken)) {
                throw new RuntimeException('Token CSRF tidak valid atau sesi telah kedaluwarsa.');
            }
        }

        $action = $_POST['action'] ?? '';

        if ($action === 'ajukan_bon') {
            $nomor_transaksi    = trim((string) ($_POST['nomor_transaksi'] ?? ''));
            $tanggal_keluar     = trim((string) ($_POST['tanggal_keluar'] ?? date('Y-m-d')));
            $id_proyek_raw      = $_POST['id_proyek'] ?? '';
            $id_proyek          = ($id_proyek_raw !== '' && $id_proyek_raw !== null) ? (int) $id_proyek_raw : null;
            $keperluan_workshop = trim((string) ($_POST['keperluan_workshop'] ?? ''));

            $item_materials = $_POST['id_material'] ?? [];
            $item_raks      = $_POST['id_rak'] ?? [];
            $item_jumlahs   = $_POST['jumlah_keluar'] ?? [];

            if ($nomor_transaksi === '') {
                $nomor_transaksi = 'BK-' . date('Ymd-His');
            }

            if ($tanggal_keluar === '') {
                throw new InvalidArgumentException('Tanggal keluar wajib diisi.');
            }

            if ($id_proyek === null && $keperluan_workshop === '') {
                throw new InvalidArgumentException('Pilih Proyek Kapal atau isi Keperluan Workshop.');
            }

            // Susun dan validasi rincian item
            $items = [];
            $count = max(count($item_materials), count($item_raks), count($item_jumlahs));
            for ($i = 0; $i < $count; $i++) {
                $id_mat = (int) ($item_materials[$i] ?? 0);
                $id_rak = (int) ($item_raks[$i] ?? 0);
                $jumlah = (float) ($item_jumlahs[$i] ?? 0);

                if ($id_mat <= 0 && $id_rak <= 0 && $jumlah <= 0) {
                    continue;
                }

                if ($id_mat <= 0 || $id_rak <= 0 || $jumlah <= 0) {
                    throw new InvalidArgumentException('Setiap baris item harus memiliki Material, Rak Asal, dan Jumlah Keluar > 0.');
                }

                $items[] = [
                    'id_material'   => $id_mat,
                    'id_rak'        => $id_rak,
                    'jumlah_keluar' => $jumlah,
                ];
            }

            if (empty($items)) {
                throw new InvalidArgumentException('Minimal harus terdapat 1 rincian item barang keluar.');
            }

            $pdo->beginTransaction();

            $stmtInsertBon = $pdo->prepare(
                'INSERT INTO barang_keluar (
                    nomor_transaksi,
                    tanggal_keluar,
                    id_proyek,
                    keperluan_workshop,
                    id_user_pemohon,
                    status,
                    created_at
                ) VALUES (
                    :nomor_transaksi,
                    :tanggal_keluar,
                    :id_proyek,
                    :keperluan_workshop,
                    :id_user_pemohon,
                    :status,
                    NOW()
                )'
            );
            $stmtInsertBon->bindValue(':nomor_transaksi', $nomor_transaksi, PDO::PARAM_STR);
            $stmtInsertBon->bindValue(':tanggal_keluar', $tanggal_keluar, PDO::PARAM_STR);
            $stmtInsertBon->bindValue(':id_proyek', $id_proyek, $id_proyek === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
            $stmtInsertBon->bindValue(':keperluan_workshop', $keperluan_workshop, PDO::PARAM_STR);
            $stmtInsertBon->bindValue(':id_user_pemohon', $id_user_login, PDO::PARAM_INT);
            $stmtInsertBon->bindValue(':status', 'Pending', PDO::PARAM_STR);
            $stmtInsertBon->execute();

            $id_keluar = (int) $pdo->lastInsertId();

            $stmtInsertDetail = $pdo->prepare(
                'INSERT INTO detail_barang_keluar (
                    id_keluar,
                    id_material,
                    id_rak,
                    jumlah_keluar
                ) VALUES (
                    :id_keluar,
                    :id_material,
                    :id_rak,
                    :jumlah_keluar
                )'
            );

            foreach ($items as $item) {
                $stmtInsertDetail->execute([
                    ':id_keluar'     => $id_keluar,
                    ':id_material'   => $item['id_material'],
                    ':id_rak'        => $item['id_rak'],
                    ':jumlah_keluar' => $item['jumlah_keluar'],
                ]);
            }

            $pdo->commit();
            $success_message = "Bon Barang Keluar {$nomor_transaksi} berhasil diajukan dengan status Pending.";
        } elseif ($action === 'setujui_bon') {
            if ($role_login !== 'ADMIN_GUDANG') {
                throw new RuntimeException('Hanya ADMIN_GUDANG yang berhak menyetujui dan menyerahkan barang keluar.');
            }

            $id_keluar = (int) ($_POST['id_keluar'] ?? 0);
            if ($id_keluar <= 0) {
                throw new InvalidArgumentException('ID bon barang keluar tidak valid.');
            }

            $pdo->beginTransaction();

            // Kunci baris bon barang keluar
            $stmtBon = $pdo->prepare(
                'SELECT id_keluar, nomor_transaksi, status, keperluan_workshop
                 FROM barang_keluar
                 WHERE id_keluar = :id_keluar
                 FOR UPDATE'
            );
            $stmtBon->execute([':id_keluar' => $id_keluar]);
            $bon = $stmtBon->fetch(PDO::FETCH_ASSOC);

            if (!$bon) {
                throw new RuntimeException('Data bon barang keluar tidak ditemukan.');
            }

            if ($bon['status'] !== 'Pending') {
                throw new RuntimeException("Bon {$bon['nomor_transaksi']} sudah berstatus {$bon['status']} dan tidak dapat diproses ulang.");
            }

            // Ambil semua detail item bon
            $stmtDetails = $pdo->prepare(
                'SELECT id_detail_keluar, id_material, id_rak, jumlah_keluar
                 FROM detail_barang_keluar
                 WHERE id_keluar = :id_keluar'
            );
            $stmtDetails->execute([':id_keluar' => $id_keluar]);
            $details = $stmtDetails->fetchAll(PDO::FETCH_ASSOC);

            if (empty($details)) {
                throw new RuntimeException("Bon {$bon['nomor_transaksi']} tidak memiliki detail item.");
            }

            $keterangan = 'Pengeluaran Bon ' . $bon['nomor_transaksi'];
            if (!empty($bon['keperluan_workshop'])) {
                $keterangan .= ' - ' . $bon['keperluan_workshop'];
            }

            // Kurangi stok setiap item melalui StockService
            foreach ($details as $detail) {
                $stockService->kurangiStok(
                    (int) $detail['id_material'],
                    (int) $detail['id_rak'],
                    (float) $detail['jumlah_keluar'],
                    $id_user_login,
                    (int) $detail['id_detail_keluar'],
                    $keterangan
                );
            }

            // Perbarui status bon menjadi Disetujui
            $stmtApprove = $pdo->prepare(
                'UPDATE barang_keluar
                 SET status = :status,
                     id_user_penyetuju = :id_user_penyetuju,
                     tanggal_disetujui = NOW()
                 WHERE id_keluar = :id_keluar'
            );
            $stmtApprove->execute([
                ':status'            => 'Disetujui',
                ':id_user_penyetuju' => $id_user_login,
                ':id_keluar'         => $id_keluar,
            ]);

            $pdo->commit();
            $success_message = "Bon {$bon['nomor_transaksi']} berhasil disetujui dan stok rak telah dikurangi.";
        } elseif ($action === 'tolak_bon') {
            if ($role_login !== 'ADMIN_GUDANG') {
                throw new RuntimeException('Hanya ADMIN_GUDANG yang berhak menolak bon barang keluar.');
            }

            $id_keluar = (int) ($_POST['id_keluar'] ?? 0);
            if ($id_keluar <= 0) {
                throw new InvalidArgumentException('ID bon barang keluar tidak valid.');
            }

            $pdo->beginTransaction();

            $stmtBon = $pdo->prepare(
                'SELECT id_keluar, nomor_transaksi, status
                 FROM barang_keluar
                 WHERE id_keluar = :id_keluar
                 FOR UPDATE'
            );
            $stmtBon->execute([':id_keluar' => $id_keluar]);
            $bon = $stmtBon->fetch(PDO::FETCH_ASSOC);

            if (!$bon) {
                throw new RuntimeException('Data bon barang keluar tidak ditemukan.');
            }

            if ($bon['status'] !== 'Pending') {
                throw new RuntimeException("Bon {$bon['nomor_transaksi']} sudah berstatus {$bon['status']}.");
            }

            $stmtReject = $pdo->prepare(
                'UPDATE barang_keluar
                 SET status = :status,
                     id_user_penyetuju = :id_user_penyetuju,
                     tanggal_disetujui = NOW()
                 WHERE id_keluar = :id_keluar'
            );
            $stmtReject->execute([
                ':status'            => 'Ditolak',
                ':id_user_penyetuju' => $id_user_login,
                ':id_keluar'         => $id_keluar,
            ]);

            $pdo->commit();
            $success_message = "Bon {$bon['nomor_transaksi']} telah ditolak.";
        } else {
            throw new InvalidArgumentException('Aksi tidak dikenali.');
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error_message = $e->getMessage();
    }
}

// ============================================================================
// PENGAMBILAN DATA UNTUK TAMPILAN
// ============================================================================
$default_nomor_transaksi = 'BK-' . date('Ymd-His');
$default_tanggal_keluar  = date('Y-m-d');
$csrf_token_value        = function_exists('generate_csrf_token')
    ? (string) call_user_func('generate_csrf_token')
    : (string) ($_SESSION['csrf_token'] ?? '');

// Proyek kapal aktif/berjalan
$proyek_list = $pdo->query(
    "SELECT id_proyek, kode_proyek, nama_proyek, status
     FROM proyek_kapal
     WHERE LOWER(status) IN ('aktif', 'berjalan')
     ORDER BY nama_proyek ASC"
)->fetchAll(PDO::FETCH_ASSOC);

// Daftar material
$material_list = $pdo->query(
    'SELECT id_material, kode_material, nama_material, satuan, stok_aktual
     FROM material
     ORDER BY nama_material ASC'
)->fetchAll(PDO::FETCH_ASSOC);

// Data stok per rak dari stok_lokasi + rak_gudang
$stok_lokasi_rows = $pdo->query(
    'SELECT sl.id_material, sl.id_rak, sl.jumlah_stok, r.kode_rak, r.nama_rak
     FROM stok_lokasi sl
     INNER JOIN rak_gudang r ON sl.id_rak = r.id_rak
     WHERE sl.jumlah_stok > 0
     ORDER BY r.kode_rak ASC, r.nama_rak ASC'
)->fetchAll(PDO::FETCH_ASSOC);

$stok_per_material = [];
foreach ($stok_lokasi_rows as $sl) {
    $matId = (int) $sl['id_material'];
    $stok_per_material[$matId][] = [
        'id_rak'      => (int) $sl['id_rak'],
        'kode_rak'    => $sl['kode_rak'],
        'nama_rak'    => $sl['nama_rak'],
        'jumlah_stok' => (float) $sl['jumlah_stok'],
    ];
}

// Daftar seluruh rak (fallback jika ingin referensi umum)
$rak_list = $pdo->query(
    'SELECT id_rak, kode_rak, nama_rak FROM rak_gudang ORDER BY kode_rak ASC'
)->fetchAll(PDO::FETCH_ASSOC);

// Daftar bon barang keluar
$bon_list = $pdo->query(
    'SELECT bk.*,
            pk.kode_proyek,
            pk.nama_proyek,
            up.nama_lengkap AS nama_pemohon,
            us.nama_lengkap AS nama_penyetuju
     FROM barang_keluar bk
     LEFT JOIN proyek_kapal pk ON bk.id_proyek = pk.id_proyek
     LEFT JOIN users up ON bk.id_user_pemohon = up.id_user
     LEFT JOIN users us ON bk.id_user_penyetuju = us.id_user
     ORDER BY bk.tanggal_keluar DESC, bk.id_keluar DESC'
)->fetchAll(PDO::FETCH_ASSOC);

// Detail item untuk setiap bon barang keluar
$detail_rows = $pdo->query(
    'SELECT dbk.*,
            m.kode_material,
            m.nama_material,
            m.satuan,
            r.kode_rak,
            r.nama_rak
     FROM detail_barang_keluar dbk
     INNER JOIN material m ON dbk.id_material = m.id_material
     INNER JOIN rak_gudang r ON dbk.id_rak = r.id_rak
     ORDER BY dbk.id_detail_keluar ASC'
)->fetchAll(PDO::FETCH_ASSOC);

$details_by_keluar = [];
foreach ($detail_rows as $det) {
    $details_by_keluar[(int) $det['id_keluar']][] = $det;
}

function e(mixed $val): string
{
    return htmlspecialchars((string) $val, ENT_QUOTES, 'UTF-8');
}

require_once __DIR__ . '/../layouts/header.php';
?>

<div class="container-fluid py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="mb-1">Barang Keluar (Bon Pengeluaran Material)</h2>
            <p class="text-muted mb-0">Pengajuan bon pengeluaran material proyek kapal &amp; validasi penyerahan stok.</p>
        </div>
    </div>

    <?php if ($success_message !== ''): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <strong>Berhasil:</strong> <?= e($success_message) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <?php if ($error_message !== ''): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <strong>Gagal:</strong> <?= e($error_message) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <!-- FORM PENGAJUAN BON BARANG KELUAR -->
    <div class="card shadow-sm mb-4">
        <div class="card-header bg-primary text-white">
            <h5 class="mb-0">Form Pengajuan Bon Barang Keluar</h5>
        </div>
        <div class="card-body">
            <form method="POST" action="" id="formBonKeluar">
                <input type="hidden" name="csrf_token" value="<?= e($csrf_token_value) ?>">
                <input type="hidden" name="action" value="ajukan_bon">

                <div class="row g-3 mb-3">
                    <div class="col-md-3">
                        <label for="nomor_transaksi" class="form-label">Nomor Transaksi</label>
                        <input
                            type="text"
                            class="form-control"
                            id="nomor_transaksi"
                            name="nomor_transaksi"
                            value="<?= e($default_nomor_transaksi) ?>"
                            readonly
                            required
                        >
                    </div>
                    <div class="col-md-3">
                        <label for="tanggal_keluar" class="form-label">Tanggal Keluar</label>
                        <input
                            type="date"
                            class="form-control"
                            id="tanggal_keluar"
                            name="tanggal_keluar"
                            value="<?= e($default_tanggal_keluar) ?>"
                            required
                        >
                    </div>
                    <div class="col-md-3">
                        <label for="id_proyek" class="form-label">Proyek Kapal (Aktif / Berjalan)</label>
                        <select class="form-select" id="id_proyek" name="id_proyek">
                            <option value="">-- Non-Proyek / Workshop --</option>
                            <?php foreach ($proyek_list as $proyek): ?>
                                <option value="<?= (int) $proyek['id_proyek'] ?>">
                                    <?= e($proyek['kode_proyek']) ?> - <?= e($proyek['nama_proyek']) ?> (<?= e($proyek['status']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label for="keperluan_workshop" class="form-label">Keperluan Workshop / Catatan</label>
                        <input
                            type="text"
                            class="form-control"
                            id="keperluan_workshop"
                            name="keperluan_workshop"
                            placeholder="Contoh: Fabrikasi sekat lambung"
                        >
                    </div>
                </div>

                <hr>

                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h6 class="mb-0">Rincian Item Barang Keluar</h6>
                    <button type="button" class="btn btn-sm btn-outline-primary" id="btnTambahBaris">
                        + Tambah Baris Item
                    </button>
                </div>

                <div class="table-responsive">
                    <table class="table table-bordered align-middle" id="tabelItemKeluar">
                        <thead class="table-light">
                            <tr>
                                <th style="width: 38%;">Material</th>
                                <th style="width: 34%;">Rak Asal (Sisa Stok)</th>
                                <th style="width: 18%;">Jumlah Keluar</th>
                                <th style="width: 10%;" class="text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="tbodyItemKeluar">
                            <tr class="item-row">
                                <td>
                                    <select class="form-select select-material" name="id_material[]" required>
                                        <option value="">-- Pilih Material --</option>
                                        <?php foreach ($material_list as $mat): ?>
                                            <option
                                                value="<?= (int) $mat['id_material'] ?>"
                                                data-satuan="<?= e($mat['satuan']) ?>"
                                            >
                                                <?= e($mat['kode_material']) ?> - <?= e($mat['nama_material']) ?> (Total: <?= number_format((float) $mat['stok_aktual'], 2) ?> <?= e($mat['satuan']) ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                                <td>
                                    <select class="form-select select-rak" name="id_rak[]" required>
                                        <option value="">-- Pilih Material Terlebih Dahulu --</option>
                                    </select>
                                </td>
                                <td>
                                    <div class="input-group">
                                        <input
                                            type="number"
                                            class="form-control input-jumlah"
                                            name="jumlah_keluar[]"
                                            step="0.01"
                                            min="0.01"
                                            placeholder="0.00"
                                            required
                                        >
                                        <span class="input-group-text label-satuan">-</span>
                                    </div>
                                </td>
                                <td class="text-center">
                                    <button type="button" class="btn btn-sm btn-outline-danger btn-hapus-baris" disabled>
                                        Hapus
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="text-end mt-3">
                    <button type="submit" class="btn btn-primary">
                        Ajukan Bon Barang Keluar (Pending)
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- DAFTAR BON BARANG KELUAR & VALIDASI -->
    <div class="card shadow-sm">
        <div class="card-header bg-dark text-white">
            <h5 class="mb-0">Daftar Bon Barang Keluar</h5>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-striped table-hover align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>No. Transaksi &amp; Tanggal</th>
                            <th>Proyek Kapal / Keperluan</th>
                            <th>Pemohon</th>
                            <th>Detail Item</th>
                            <th>Status</th>
                            <?php if ($role_login === 'ADMIN_GUDANG'): ?>
                                <th class="text-center">Validasi Admin</th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($bon_list)): ?>
                            <tr>
                                <td colspan="<?= $role_login === 'ADMIN_GUDANG' ? 6 : 5 ?>" class="text-center text-muted py-4">
                                    Belum ada data bon barang keluar.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($bon_list as $bon): ?>
                                <?php
                                    $id_keluar = (int) $bon['id_keluar'];
                                    $items_bon = $details_by_keluar[$id_keluar] ?? [];
                                    $status    = (string) $bon['status'];

                                    $badge_class = match ($status) {
                                        'Disetujui' => 'bg-success',
                                        'Ditolak'   => 'bg-danger',
                                        default     => 'bg-warning text-dark',
                                    };
                                ?>
                                <tr>
                                    <td>
                                        <strong><?= e($bon['nomor_transaksi']) ?></strong><br>
                                        <small class="text-muted"><?= e($bon['tanggal_keluar']) ?></small>
                                    </td>
                                    <td>
                                        <?php if (!empty($bon['nama_proyek'])): ?>
                                            <span class="fw-semibold"><?= e($bon['kode_proyek']) ?> - <?= e($bon['nama_proyek']) ?></span><br>
                                        <?php endif; ?>
                                        <?php if (!empty($bon['keperluan_workshop'])): ?>
                                            <small class="text-muted"><?= e($bon['keperluan_workshop']) ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?= e($bon['nama_pemohon'] ?? '-') ?>
                                        <?php if (!empty($bon['nama_penyetuju'])): ?>
                                            <br><small class="text-muted">Diproses: <?= e($bon['nama_penyetuju']) ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if (empty($items_bon)): ?>
                                            <span class="text-muted">-</span>
                                        <?php else: ?>
                                            <ul class="list-unstyled mb-0 small">
                                                <?php foreach ($items_bon as $det): ?>
                                                    <li>
                                                        &bull; <strong><?= e($det['kode_material']) ?></strong>
                                                        <?= e($det['nama_material']) ?>
                                                        | Rak: <span class="badge bg-light text-dark border"><?= e($det['kode_rak']) ?></span>
                                                        | Qty: <strong><?= number_format((float) $det['jumlah_keluar'], 2) ?> <?= e($det['satuan']) ?></strong>
                                                    </li>
                                                <?php endforeach; ?>
                                            </ul>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="badge <?= $badge_class ?>"><?= e($status) ?></span>
                                    </td>

                                    <?php if ($role_login === 'ADMIN_GUDANG'): ?>
                                        <td class="text-center">
                                            <?php if ($status === 'Pending'): ?>
                                                <div class="d-flex justify-content-center gap-1">
                                                    <form method="POST" action="" onsubmit="return confirm('Setujui bon <?= e($bon['nomor_transaksi']) ?> dan kurangi stok rak sekarang?');">
                                                        <input type="hidden" name="csrf_token" value="<?= e($csrf_token_value) ?>">
                                                        <input type="hidden" name="action" value="setujui_bon">
                                                        <input type="hidden" name="id_keluar" value="<?= $id_keluar ?>">
                                                        <button type="submit" class="btn btn-sm btn-success">
                                                            Setujui &amp; Serahkan
                                                        </button>
                                                    </form>
                                                    <form method="POST" action="" onsubmit="return confirm('Tolak bon <?= e($bon['nomor_transaksi']) ?>?');">
                                                        <input type="hidden" name="csrf_token" value="<?= e($csrf_token_value) ?>">
                                                        <input type="hidden" name="action" value="tolak_bon">
                                                        <input type="hidden" name="id_keluar" value="<?= $id_keluar ?>">
                                                        <button type="submit" class="btn btn-sm btn-outline-danger">
                                                            Tolak
                                                        </button>
                                                    </form>
                                                </div>
                                            <?php else: ?>
                                                <span class="text-muted small">Selesai</span>
                                            <?php endif; ?>
                                        </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    const stokPerMaterial = <?= json_encode($stok_per_material, JSON_UNESCAPED_UNICODE) ?>;
    const tbody = document.getElementById('tbodyItemKeluar');
    const btnTambahBaris = document.getElementById('btnTambahBaris');

    function populateRakOptions(row) {
        const selectMat = row.querySelector('.select-material');
        const selectRak = row.querySelector('.select-rak');
        const labelSatuan = row.querySelector('.label-satuan');
        const inputJumlah = row.querySelector('.input-jumlah');

        const selectedOpt = selectMat.options[selectMat.selectedIndex];
        const satuan = selectedOpt ? (selectedOpt.getAttribute('data-satuan') || '-') : '-';
        labelSatuan.textContent = satuan;

        const matId = selectMat.value;
        selectRak.innerHTML = '';

        if (!matId) {
            const opt = document.createElement('option');
            opt.value = '';
            opt.textContent = '-- Pilih Material Terlebih Dahulu --';
            selectRak.appendChild(opt);
            inputJumlah.removeAttribute('max');
            return;
        }

        const raks = stokPerMaterial[matId] || [];
        if (raks.length === 0) {
            const opt = document.createElement('option');
            opt.value = '';
            opt.textContent = '-- Stok Kosong di Semua Rak --';
            selectRak.appendChild(opt);
            inputJumlah.removeAttribute('max');
            return;
        }

        const defaultOpt = document.createElement('option');
        defaultOpt.value = '';
        defaultOpt.textContent = '-- Pilih Rak Asal --';
        selectRak.appendChild(defaultOpt);

        raks.forEach(function (r) {
            const opt = document.createElement('option');
            opt.value = r.id_rak;
            opt.dataset.stok = r.jumlah_stok;
            opt.textContent = `${r.kode_rak} - ${r.nama_rak} (Sisa: ${Number(r.jumlah_stok).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 })})`;
            selectRak.appendChild(opt);
        });
    }

    function refreshDeleteButtons() {
        const rows = tbody.querySelectorAll('.item-row');
        rows.forEach(function (row) {
            const btn = row.querySelector('.btn-hapus-baris');
            btn.disabled = rows.length <= 1;
        });
    }

    tbody.addEventListener('change', function (e) {
        if (e.target.classList.contains('select-material')) {
            populateRakOptions(e.target.closest('.item-row'));
        } else if (e.target.classList.contains('select-rak')) {
            const row = e.target.closest('.item-row');
            const selectedRak = e.target.options[e.target.selectedIndex];
            const inputJumlah = row.querySelector('.input-jumlah');
            if (selectedRak && selectedRak.dataset.stok) {
                inputJumlah.max = selectedRak.dataset.stok;
            } else {
                inputJumlah.removeAttribute('max');
            }
        }
    });

    tbody.addEventListener('click', function (e) {
        if (e.target.classList.contains('btn-hapus-baris')) {
            const rows = tbody.querySelectorAll('.item-row');
            if (rows.length > 1) {
                e.target.closest('.item-row').remove();
                refreshDeleteButtons();
            }
        }
    });

    btnTambahBaris.addEventListener('click', function () {
        const firstRow = tbody.querySelector('.item-row');
        const newRow = firstRow.cloneNode(true);

        newRow.querySelector('.select-material').value = '';
        newRow.querySelector('.select-rak').innerHTML = '<option value="">-- Pilih Material Terlebih Dahulu --</option>';
        const inputJumlah = newRow.querySelector('.input-jumlah');
        inputJumlah.value = '';
        inputJumlah.removeAttribute('max');
        newRow.querySelector('.label-satuan').textContent = '-';

        tbody.appendChild(newRow);
        refreshDeleteButtons();
    });

    refreshDeleteButtons();
})();
</script>

<?php require_once __DIR__ . '/../layouts/footer.php'; ?>
<?php

declare(strict_types=1);

if (file_exists(__DIR__ . '/../../config/auth_middleware.php')) {
    require_once __DIR__ . '/../../config/auth_middleware.php';
}
if (function_exists('require_login')) {
    require_login();
} else {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (empty($_SESSION['user']['id_user'])) {
        header('Location: ../auth/login.php');
        exit;
    }
}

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

require_once __DIR__ . '/../../controllers/InventoryController.php';

$controller = new InventoryController();
$flash = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $flash = $controller->handlePost($_POST, $_SESSION['user'] ?? []);
}

$materials = $controller->getRingkasanMaterial();
$lokasiList = $controller->getDaftarStokLokasi();

$namaLengkap = $_SESSION['user']['nama_lengkap'] ?? 'Pengguna';
$role        = $_SESSION['user']['role'] ?? '';
$pageTitle   = 'Mutasi & Audit Stok Inventori';

if (file_exists(__DIR__ . '/../layouts/header.php')) {
    require_once __DIR__ . '/../layouts/header.php';
}
?>

<div class="container-fluid py-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <div>
            <h1 class="h4 mb-1">Mutasi &amp; Monitoring Stok Material</h1>
            <small class="text-muted">
                Pengguna: <strong><?= htmlspecialchars((string) $namaLengkap, ENT_QUOTES, 'UTF-8') ?></strong>
                (<?= htmlspecialchars(label_role((string) $role), ENT_QUOTES, 'UTF-8') ?>)
            </small>
        </div>
        <a href="../laporan/dashboard.php" class="btn btn-outline-secondary btn-sm">Kembali ke Dashboard</a>
    </div>

    <?php if ($flash !== null): ?>
        <div class="alert <?= $flash['status'] === 'success' ? 'alert-success' : 'alert-danger' ?>">
            <?= htmlspecialchars($flash['message'], ENT_QUOTES, 'UTF-8') ?>
        </div>
    <?php endif; ?>

    <div class="card mb-4">
        <div class="card-header fw-semibold">Form Penyesuaian / Opname Stok Lokasi</div>
        <div class="card-body">
            <form method="post" class="row g-3" id="formMutasiStok">
                <div class="col-md-5">
                    <label class="form-label">Lokasi Stok (Material - Rak)</label>
                    <select name="id_stok_lokasi" id="id_stok_lokasi" class="form-select" required>
                        <option value="">-- Pilih Lokasi Stok --</option>
                        <?php foreach ($lokasiList as $lok): ?>
                            <option value="<?= (int) $lok['id_stok_lokasi'] ?>"
                                    data-material="<?= (int) $lok['id_material'] ?>">
                                <?= htmlspecialchars((string) $lok['kode_sku'], ENT_QUOTES, 'UTF-8') ?> -
                                <?= htmlspecialchars((string) $lok['nama_material'], ENT_QUOTES, 'UTF-8') ?>
                                (<?= htmlspecialchars((string) $lok['kode_rak'], ENT_QUOTES, 'UTF-8') ?>, saldo: <?= (int) $lok['jumlah_stok'] ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <input type="hidden" name="id_material" id="id_material" value="">
                </div>

                <div class="col-md-2">
                    <label class="form-label">Jenis</label>
                    <select name="jenis_transaksi" class="form-select" required>
                        <option value="OPNAME">OPNAME</option>
                        <option value="KELUAR">KELUAR</option>
                        <option value="MASUK">MASUK</option>
                        <option value="TRANSFER_MASUK">TRANSFER_MASUK</option>
                        <option value="TRANSFER_KELUAR">TRANSFER_KELUAR</option>
                    </select>
                </div>

                <div class="col-md-2">
                    <label class="form-label">Selisih / Jumlah (+/-)</label>
                    <input type="number" name="jumlah_perubahan" class="form-control" placeholder="mis. -1 atau 5" required>
                </div>

                <div class="col-md-3">
                    <label class="form-label">Keterangan</label>
                    <input type="text" name="keterangan" class="form-control" placeholder="Alasan mutasi/opname" required>
                </div>

                <div class="col-12">
                    <button type="submit" class="btn btn-primary">Simpan Mutasi Stok</button>
                </div>
            </form>
        </div>
    </div>

    <div class="table-responsive">
        <table class="table table-bordered table-striped align-middle">
            <thead class="table-light">
                <tr>
                    <th>SKU</th>
                    <th>Nama Material</th>
                    <th>Kategori</th>
                    <th>Stok per Rak</th>
                    <th class="text-end">Stok Aktual</th>
                    <th class="text-end">Min / Max</th>
                    <th class="text-end">ROP</th>
                    <th class="text-end">EOQ</th>
                    <th>Alert</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($materials as $m): ?>
                    <tr>
                        <td><code><?= htmlspecialchars((string) $m['kode_sku'], ENT_QUOTES, 'UTF-8') ?></code></td>
                        <td><?= htmlspecialchars((string) $m['nama_material'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= htmlspecialchars((string) $m['nama_kategori'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= htmlspecialchars((string) ($m['detail_rak'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></td>
                        <td class="text-end fw-semibold"><?= (int) $m['stok_aktual'] ?> <?= htmlspecialchars((string) $m['satuan'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td class="text-end"><?= (int) $m['stok_minimum'] ?> / <?= (int) $m['stok_maksimum'] ?></td>
                        <td class="text-end"><?= htmlspecialchars((string) $m['reorder_point'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td class="text-end"><?= htmlspecialchars((string) $m['nilai_eoq'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= htmlspecialchars((string) $m['status_alert'], ENT_QUOTES, 'UTF-8') ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
document.getElementById('id_stok_lokasi')?.addEventListener('change', function () {
    const selected = this.options[this.selectedIndex];
    document.getElementById('id_material').value = selected?.dataset?.material || '';
});
</script>
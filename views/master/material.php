<?php

declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/auth_middleware.php';
require_once __DIR__ . '/../../services/StockService.php';

// Izinkan seluruh role operasional mengakses katalog; aksi ubah/hapus dibatasi di bawah
require_login();

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$judul_halaman = 'Master Material & Lokasi Rak';
$halaman_aktif = 'material';

$id_user_login = (int) ($_SESSION['user']['id_user'] ?? $_SESSION['id_user'] ?? 0);
$role_login    = (string) ($_SESSION['user']['role'] ?? $_SESSION['role'] ?? '');
$csrf_token    = (string) $_SESSION['csrf_token'];

$stockService    = new StockService($pdo);
$success_message = '';
$error_message   = '';

// Pesan flash via query string
if (isset($_GET['pesan'])) {
    $map_pesan = [
        'simpan'          => 'Data master material berhasil disimpan dan parameter ROP/EOQ telah dihitung otomatis.',
        'hapus'           => 'Data material berhasil dihapus dari katalog.',
        'transfer_ajukan' => 'Pengajuan transfer antar-rak berhasil dicatat.',
        'transfer_setuju' => 'Transfer antar-rak disetujui. Saldo stok lokasi dan histori mutasi telah diperbarui.'
    ];
    $success_message = $map_pesan[$_GET['pesan']] ?? '';
}

function e(mixed $val): string
{
    return htmlspecialchars((string) $val, ENT_QUOTES, 'UTF-8');
}

function format_rupiah(float|int $angka): string
{
    return 'Rp ' . number_format((float) $angka, 0, ',', '.');
}

// ============================================================================
// PEMROSESAN FORM POST (SIMPAN MATERIAL, HAPUS MATERIAL, TRANSFER ANTAR RAK)
// ============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $postToken = (string) ($_POST['csrf_token'] ?? '');
        if ($csrf_token === '' || $postToken === '' || !hash_equals($csrf_token, $postToken)) {
            throw new RuntimeException('Token CSRF tidak valid. Silakan muat ulang halaman.');
        }

        $action = (string) ($_POST['action'] ?? '');

        // 1. SIMPAN / EDIT MASTER MATERIAL (KHUSUS ADMIN_GUDANG & PURCHASING)
        if ($action === 'simpan_material') {
            if (!in_array($role_login, ['ADMIN_GUDANG', 'PURCHASING'], true)) {
                throw new RuntimeException('Anda tidak memiliki izin mengubah data master material.');
            }

            $id_material           = (int) ($_POST['id_material'] ?? 0);
            $kode_material         = strtoupper(trim((string) ($_POST['kode_material'] ?? '')));
            $nama_material         = trim((string) ($_POST['nama_material'] ?? ''));
            $id_kategori           = (int) ($_POST['id_kategori'] ?? 0);
            $satuan                = trim((string) ($_POST['satuan'] ?? 'pcs'));
            $harga                 = (float) ($_POST['harga'] ?? 0);
            $stok_minimum          = (float) ($_POST['stok_minimum'] ?? 0);
            $safety_stock          = (float) ($_POST['safety_stock'] ?? 0);
            $pemakaian_rata_harian = (float) ($_POST['pemakaian_rata_harian'] ?? 0);
            $lead_time_hari        = (int) ($_POST['lead_time_hari'] ?? 1);
            $biaya_pesan           = (float) ($_POST['biaya_pesan'] ?? 0);
            $biaya_simpan          = (float) ($_POST['biaya_simpan'] ?? 0);

            if ($kode_material === '' || $nama_material === '' || $id_kategori <= 0) {
                throw new InvalidArgumentException('Kode Material, Nama Material, dan Kategori wajib diisi.');
            }

            // Hitung ROP & EOQ menggunakan StockService kelompok
            $param = $stockService->hitungParameterMaterial(
                $pemakaian_rata_harian,
                $lead_time_hari,
                $safety_stock,
                $biaya_pesan,
                $biaya_simpan
            );
            $reorder_point = $param['reorder_point'];
            $nilai_eoq     = $param['nilai_eoq'];

            if ($id_material > 0) {
                // Ambil stok_aktual saat ini untuk menghitung ulang status_alert
                $stmtCurr = $pdo->prepare('SELECT stok_aktual FROM material WHERE id_material = :id');
                $stmtCurr->execute([':id' => $id_material]);
                $stok_aktual  = (float) $stmtCurr->fetchColumn();
                $status_alert = $stockService->tentukanStatusAlert($stok_aktual, $stok_minimum, $reorder_point);

                $stmtUpd = $pdo->prepare(
                    'UPDATE material SET
                        kode_material = :kode_material,
                        nama_material = :nama_material,
                        id_kategori = :id_kategori,
                        satuan = :satuan,
                        harga = :harga,
                        stok_minimum = :stok_minimum,
                        safety_stock = :safety_stock,
                        pemakaian_rata_harian = :pemakaian_rata_harian,
                        lead_time_hari = :lead_time_hari,
                        biaya_pesan = :biaya_pesan,
                        biaya_simpan = :biaya_simpan,
                        reorder_point = :reorder_point,
                        nilai_eoq = :nilai_eoq,
                        status_alert = :status_alert
                     WHERE id_material = :id_material'
                );
                $stmtUpd->execute([
                    ':kode_material'         => $kode_material,
                    ':nama_material'         => $nama_material,
                    ':id_kategori'           => $id_kategori,
                    ':satuan'                => $satuan,
                    ':harga'                 => $harga,
                    ':stok_minimum'          => $stok_minimum,
                    ':safety_stock'          => $safety_stock,
                    ':pemakaian_rata_harian' => $pemakaian_rata_harian,
                    ':lead_time_hari'        => $lead_time_hari,
                    ':biaya_pesan'           => $biaya_pesan,
                    ':biaya_simpan'          => $biaya_simpan,
                    ':reorder_point'         => $reorder_point,
                    ':nilai_eoq'             => $nilai_eoq,
                    ':status_alert'          => $status_alert,
                    ':id_material'           => $id_material,
                ]);
            } else {
                $status_alert = $stockService->tentukanStatusAlert(0.0, $stok_minimum, $reorder_point);

                $stmtIns = $pdo->prepare(
                    'INSERT INTO material (
                        kode_material, nama_material, id_kategori, satuan, harga,
                        stok_aktual, stok_minimum, safety_stock, pemakaian_rata_harian,
                        lead_time_hari, biaya_pesan, biaya_simpan, reorder_point, nilai_eoq, status_alert
                    ) VALUES (
                        :kode_material, :nama_material, :id_kategori, :satuan, :harga,
                        0, :stok_minimum, :safety_stock, :pemakaian_rata_harian,
                        :lead_time_hari, :biaya_pesan, :biaya_simpan, :reorder_point, :nilai_eoq, :status_alert
                    )'
                );
                $stmtIns->execute([
                    ':kode_material'         => $kode_material,
                    ':nama_material'         => $nama_material,
                    ':id_kategori'           => $id_kategori,
                    ':satuan'                => $satuan,
                    ':harga'                 => $harga,
                    ':stok_minimum'          => $stok_minimum,
                    ':safety_stock'          => $safety_stock,
                    ':pemakaian_rata_harian' => $pemakaian_rata_harian,
                    ':lead_time_hari'        => $lead_time_hari,
                    ':biaya_pesan'           => $biaya_pesan,
                    ':biaya_simpan'          => $biaya_simpan,
                    ':reorder_point'         => $reorder_point,
                    ':nilai_eoq'             => $nilai_eoq,
                    ':status_alert'          => $status_alert,
                ]);
            }

            redirect('views/master/material.php?pesan=simpan');
        }

        // 2. HAPUS MASTER MATERIAL (KHUSUS ADMIN_GUDANG)
        elseif ($action === 'hapus_material') {
            if ($role_login !== 'ADMIN_GUDANG') {
                throw new RuntimeException('Hanya ADMIN_GUDANG yang berhak menghapus master material.');
            }

            $id_material = (int) ($_POST['id_material'] ?? 0);
            if ($id_material <= 0) {
                throw new InvalidArgumentException('ID material tidak valid.');
            }

            $stmtDel = $pdo->prepare('DELETE FROM material WHERE id_material = :id');
            $stmtDel->execute([':id' => $id_material]);

            redirect('views/master/material.php?pesan=hapus');
        }

        // 3. TRANSFER STOK ANTAR-RAK LANGSUNG (VIA StockService::transferStok)
        elseif ($action === 'transfer_rak') {
            if (!in_array($role_login, ['ADMIN_GUDANG', 'STAF_GUDANG'], true)) {
                throw new RuntimeException('Hanya personel gudang yang dapat melakukan transfer stok antar-rak.');
            }

            $id_material   = (int) ($_POST['id_material'] ?? 0);
            $id_rak_asal   = (int) ($_POST['id_rak_asal'] ?? 0);
            $id_rak_tujuan = (int) ($_POST['id_rak_tujuan'] ?? 0);
            $jumlah        = (float) ($_POST['jumlah_transfer'] ?? 0);
            $keterangan    = trim((string) ($_POST['keterangan'] ?? 'Mutasi relokasi rak gudang'));

            if ($id_material <= 0 || $id_rak_asal <= 0 || $id_rak_tujuan <= 0 || $jumlah <= 0) {
                throw new InvalidArgumentException('Lengkapi material, rak asal, rak tujuan, dan jumlah transfer > 0.');
            }

            $stockService->transferStok(
                $id_material,
                $id_rak_asal,
                $id_rak_tujuan,
                $jumlah,
                $id_user_login,
                null,
                $keterangan
            );

            redirect('views/master/material.php?pesan=transfer_setuju');
        }
    } catch (Throwable $e) {
        $error_message = $e->getMessage();
    }
}

// ============================================================================
// PENGAMBILAN DATA UNTUK TAMPILAN
// ============================================================================
$kategori_list = $pdo->query('SELECT id_kategori, nama_kategori FROM kategori_material ORDER BY nama_kategori ASC')->fetchAll();
$rak_list      = $pdo->query('SELECT id_rak, kode_rak, nama_rak FROM rak_gudang ORDER BY kode_rak ASC')->fetchAll();

// Data seluruh material beserta kategori
$materials = $pdo->query(
    'SELECT m.*, k.nama_kategori
     FROM material m
     LEFT JOIN kategori_material k ON m.id_kategori = k.id_kategori
     ORDER BY m.kode_material ASC'
)->fetchAll();

// Sebaran stok per rak untuk setiap material
$lokasi_rows = $pdo->query(
    'SELECT sl.id_material, sl.id_rak, sl.jumlah_stok, r.kode_rak, r.nama_rak
     FROM stok_lokasi sl
     INNER JOIN rak_gudang r ON sl.id_rak = r.id_rak
     WHERE sl.jumlah_stok > 0
     ORDER BY r.kode_rak ASC'
)->fetchAll();

$lokasi_by_material = [];
foreach ($lokasi_rows as $loc) {
    $lokasi_by_material[(int) $loc['id_material']][] = $loc;
}

// Riwayat transfer antar-rak terbaru dari histori_stok
$riwayat_transfer = $pdo->query(
    "SELECT hs.tanggal_mutasi, hs.jumlah_perubahan, hs.stok_sebelum, hs.stok_sesudah, hs.keterangan,
            m.kode_material, m.nama_material, m.satuan,
            r.kode_rak, r.nama_rak,
            u.nama_lengkap
     FROM histori_stok hs
     INNER JOIN material m ON hs.id_material = m.id_material
     INNER JOIN rak_gudang r ON hs.id_rak = r.id_rak
     LEFT JOIN users u ON hs.id_user = u.id_user
     WHERE hs.jenis_mutasi = 'TRANSFER'
     ORDER BY hs.tanggal_mutasi DESC, hs.id_histori DESC
     LIMIT 15"
)->fetchAll();

// Mode edit jika ada parameter ?edit=ID
$edit_data = null;
if (isset($_GET['edit']) && in_array($role_login, ['ADMIN_GUDANG', 'PURCHASING'], true)) {
    $stmtEdit = $pdo->prepare('SELECT * FROM material WHERE id_material = :id');
    $stmtEdit->execute([':id' => (int) $_GET['edit']]);
    $edit_data = $stmtEdit->fetch() ?: null;
}

// Statistik ringkas KPI
$total_sku   = count($materials);
$total_kritis = count(array_filter($materials, fn($m) => in_array($m['status_alert'], ['Habis', 'Kritis'], true)));
$total_reorder = count(array_filter($materials, fn($m) => $m['status_alert'] === 'Reorder'));
$total_nilai = array_reduce($materials, fn($carry, $m) => $carry + ((float) $m['stok_aktual'] * (float) $m['harga']), 0.0);

require_once __DIR__ . '/../layouts/header.php';
?>

<!-- HERO BANNER -->
<section class="hero-banner">
    <div>
        <div class="eyebrow">INVENTORY &amp; RACK CONTROL &bull; <?= e($role_login) ?></div>
        <h1>Katalog Master Material &amp; Distribusi Rak</h1>
        <p>Pengelolaan SKU suku cadang galangan, kalkulasi otomatis parameter <code>ROP</code> &amp; <code>EOQ</code>, serta mutasi pemindahan stok antar-rak gudang.</p>
    </div>
</section>

<?php if ($success_message !== ''): ?>
    <div class="flash ok"><strong>Berhasil:</strong> <?= e($success_message) ?></div>
<?php endif; ?>

<?php if ($error_message !== ''): ?>
    <div class="flash err"><strong>Gagal:</strong> <?= e($error_message) ?></div>
<?php endif; ?>

<!-- BENTO KPI SUMMARY -->
<div class="grid grid-4" style="margin-bottom: 24px;">
    <div class="kpi">
        <div class="label">Total Katalog SKU</div>
        <div class="val num"><?= number_format($total_sku) ?> <span style="font-size:0.95rem;font-weight:600;">item</span></div>
        <div class="sub">Terdaftar di master material</div>
    </div>
    <div class="kpi">
        <div class="label">Valuasi Persediaan</div>
        <div class="val num" style="font-size:1.45rem;"><?= format_rupiah($total_nilai) ?></div>
        <div class="sub">Akumulasi stok aktual &times; harga</div>
    </div>
    <div class="kpi warn">
        <div class="label">Perlu Reorder (ROP)</div>
        <div class="val num"><?= number_format($total_reorder) ?> <span style="font-size:0.95rem;font-weight:600;">SKU</span></div>
        <div class="sub">Mendekati batas pemesanan ulang</div>
    </div>
    <div class="kpi warn">
        <div class="label">Stok Kritis / Habis</div>
        <div class="val num" style="color:var(--danger);"><?= number_format($total_kritis) ?> <span style="font-size:0.95rem;font-weight:600;">SKU</span></div>
        <div class="sub">Segera ajukan Purchase Request</div>
    </div>
</div>

<!-- FORM TAMBAH/EDIT MATERIAL & TRANSFER ANTAR RAK -->
<div class="grid grid-2" style="margin-bottom: 24px;">
    <?php if (in_array($role_login, ['ADMIN_GUDANG', 'PURCHASING'], true)): ?>
        <div class="card">
            <div class="card-head">
                <div>
                    <h2><?= $edit_data ? 'Edit Master Material' : 'Tambah Master Material Baru' ?></h2>
                    <span class="small muted">Nilai ROP dan EOQ dihitung otomatis oleh sistem.</span>
                </div>
                <?php if ($edit_data): ?>
                    <a href="material.php" class="btn btn-outline btn-sm">Batal Edit</a>
                <?php endif; ?>
            </div>

            <form method="POST" action="">
                <input type="hidden" name="csrf_token" value="<?= e($csrf_token) ?>">
                <input type="hidden" name="action" value="simpan_material">
                <input type="hidden" name="id_material" value="<?= (int) ($edit_data['id_material'] ?? 0) ?>">

                <div class="grid grid-2">
                    <div class="field">
                        <label>Kode Material (SKU)</label>
                        <input type="text" name="kode_material" class="input mono" placeholder="MAT-001" value="<?= e($edit_data['kode_material'] ?? '') ?>" required>
                    </div>
                    <div class="field">
                        <label>Kategori Material</label>
                        <select name="id_kategori" class="input" required>
                            <option value="">-- Pilih Kategori --</option>
                            <?php foreach ($kategori_list as $kat): ?>
                                <option value="<?= (int) $kat['id_kategori'] ?>" <?= ((int) ($edit_data['id_kategori'] ?? 0) === (int) $kat['id_kategori']) ? 'selected' : '' ?>>
                                    <?= e($kat['nama_kategori']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="field">
                    <label>Nama &amp; Spesifikasi Material</label>
                    <input type="text" name="nama_material" class="input" placeholder="Contoh: Elektroda Las E7018 3.2mm" value="<?= e($edit_data['nama_material'] ?? '') ?>" required>
                </div>

                <div class="grid grid-3">
                    <div class="field">
                        <label>Satuan</label>
                        <input type="text" name="satuan" class="input" placeholder="pcs / kg / liter" value="<?= e($edit_data['satuan'] ?? 'pcs') ?>" required>
                    </div>
                    <div class="field">
                        <label>Harga Satuan (Rp)</label>
                        <input type="number" step="0.01" min="0" name="harga" class="input num" value="<?= e($edit_data['harga'] ?? 0) ?>" required>
                    </div>
                    <div class="field">
                        <label>Stok Minimum</label>
                        <input type="number" step="0.01" min="0" name="stok_minimum" class="input num" value="<?= e($edit_data['stok_minimum'] ?? 5) ?>" required>
                    </div>
                </div>

                <div class="grid grid-2">
                    <div class="field">
                        <label>Safety Stock</label>
                        <input type="number" step="0.01" min="0" name="safety_stock" class="input num" value="<?= e($edit_data['safety_stock'] ?? 5) ?>" required>
                    </div>
                    <div class="field">
                        <label>Pemakaian Rata-Rata / Hari</label>
                        <input type="number" step="0.01" min="0" name="pemakaian_rata_harian" class="input num" value="<?= e($edit_data['pemakaian_rata_harian'] ?? 2) ?>" required>
                    </div>
                </div>

                <div class="grid grid-3">
                    <div class="field">
                        <label>Lead Time (Hari)</label>
                        <input type="number" min="1" name="lead_time_hari" class="input num" value="<?= e($edit_data['lead_time_hari'] ?? 3) ?>" required>
                    </div>
                    <div class="field">
                        <label>Biaya Pesan (Rp)</label>
                        <input type="number" step="0.01" min="0" name="biaya_pesan" class="input num" value="<?= e($edit_data['biaya_pesan'] ?? 50000) ?>">
                    </div>
                    <div class="field">
                        <label>Biaya Simpan / Thn (Rp)</label>
                        <input type="number" step="0.01" min="0" name="biaya_simpan" class="input num" value="<?= e($edit_data['biaya_simpan'] ?? 5000) ?>">
                    </div>
                </div>

                <button type="submit" class="btn btn-primary" style="width:100%;">
                    <?= $edit_data ? 'Simpan Perubahan Material' : 'Simpan Material & Hitung ROP/EOQ' ?>
                </button>
            </form>
        </div>
    <?php endif; ?>

    <?php if (in_array($role_login, ['ADMIN_GUDANG', 'STAF_GUDANG'], true)): ?>
        <div class="card">
            <div class="card-head">
                <div>
                    <h2>Mutasi Transfer Stok Antar-Rak</h2>
                    <span class="small muted">Pemindahan lokasi penyimpanan tanpa mengubah total saldo gudang.</span>
                </div>
            </div>

            <form method="POST" action="">
                <input type="hidden" name="csrf_token" value="<?= e($csrf_token) ?>">
                <input type="hidden" name="action" value="transfer_rak">

                <div class="field">
                    <label>Pilih Material</label>
                    <select name="id_material" class="input" required>
                        <option value="">-- Pilih Material yang Akan Dipindahkan --</option>
                        <?php foreach ($materials as $mat): ?>
                            <option value="<?= (int) $mat['id_material'] ?>">
                                <?= e($mat['kode_material']) ?> - <?= e($mat['nama_material']) ?> (Total: <?= number_format((float) $mat['stok_aktual'], 2) ?> <?= e($mat['satuan']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="grid grid-2">
                    <div class="field">
                        <label>Dari Rak Asal</label>
                        <select name="id_rak_asal" class="input" required>
                            <option value="">-- Rak Asal --</option>
                            <?php foreach ($rak_list as $rak): ?>
                                <option value="<?= (int) $rak['id_rak'] ?>">
                                    <?= e($rak['kode_rak']) ?> - <?= e($rak['nama_rak']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label>Ke Rak Tujuan</label>
                        <select name="id_rak_tujuan" class="input" required>
                            <option value="">-- Rak Tujuan --</option>
                            <?php foreach ($rak_list as $rak): ?>
                                <option value="<?= (int) $rak['id_rak'] ?>">
                                    <?= e($rak['kode_rak']) ?> - <?= e($rak['nama_rak']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="grid grid-2">
                    <div class="field">
                        <label>Jumlah Transfer</label>
                        <input type="number" step="0.01" min="0.01" name="jumlah_transfer" class="input num" placeholder="0.00" required>
                    </div>
                    <div class="field">
                        <label>Keterangan / Alasan Relokasi</label>
                        <input type="text" name="keterangan" class="input" placeholder="Contoh: Penataan ulang area las">
                    </div>
                </div>

                <button type="submit" class="btn btn-primary" style="width:100%;">
                    Proses Transfer Antar-Rak
                </button>
            </form>

            <!-- Ringkasan Mutasi Transfer Terakhir -->
            <div style="margin-top: 22px;">
                <h4 style="font-size: 0.9rem; margin-bottom: 10px;">Log Mutasi Transfer Rak Terbaru</h4>
                <?php if (empty($riwayat_transfer)): ?>
                    <p class="small muted mb-0">Belum ada riwayat transfer antar-rak.</p>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="data">
                            <thead>
                                <tr>
                                    <th>Waktu</th>
                                    <th>Material</th>
                                    <th>Rak</th>
                                    <th class="text-right">Mutasi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach (array_slice($riwayat_transfer, 0, 5) as $rt): ?>
                                    <?php $qtyChange = (float) $rt['jumlah_perubahan']; ?>
                                    <tr>
                                        <td class="small muted"><?= date('d/m H:i', strtotime((string) $rt['tanggal_mutasi'])) ?></td>
                                        <td><code><?= e($rt['kode_material']) ?></code></td>
                                        <td><strong><?= e($rt['kode_rak']) ?></strong></td>
                                        <td class="text-right num" style="font-weight:700; color:<?= $qtyChange >= 0 ? 'var(--aman-text)' : 'var(--kritis-text)' ?>;">
                                            <?= ($qtyChange >= 0 ? '+' : '') . number_format($qtyChange, 2) ?> <?= e($rt['satuan']) ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>

<!-- TABEL KATALOG MASTER MATERIAL & SEBARAN LOKASI RAK -->
<div class="card">
    <div class="card-head">
        <div>
            <h2>Daftar Master Material &amp; Sebaran Rak</h2>
            <span class="small muted">Menampilkan stok aktual, parameter ROP/EOQ, serta distribusi fisik di setiap rak gudang.</span>
        </div>
        <input type="text" id="cariMaterialInput" class="input" style="max-width: 280px;" placeholder="Cari kode atau nama material...">
    </div>

    <div class="table-wrap">
        <table class="data" id="tabelMasterMaterial">
            <thead>
                <tr>
                    <th>Kode &amp; Nama Material</th>
                    <th>Kategori</th>
                    <th class="text-right">Stok Aktual</th>
                    <th class="text-right">ROP / EOQ</th>
                    <th>Sebaran Lokasi Rak</th>
                    <th>Status</th>
                    <?php if (in_array($role_login, ['ADMIN_GUDANG', 'PURCHASING'], true)): ?>
                        <th class="text-center">Aksi</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($materials)): ?>
                    <tr>
                        <td colspan="7" class="text-center muted" style="padding: 28px;">Belum ada data master material.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($materials as $m): ?>
                        <?php
                            $id_mat = (int) $m['id_material'];
                            $locs   = $lokasi_by_material[$id_mat] ?? [];
                            $status = (string) ($m['status_alert'] ?? 'Aman');
                            $badgeClass = match (strtolower($status)) {
                                'habis', 'kritis' => 'kritis',
                                'reorder'         => 'reorder',
                                default           => 'aman',
                            };
                        ?>
                        <tr>
                            <td>
                                <code><?= e($m['kode_material']) ?></code><br>
                                <strong><?= e($m['nama_material']) ?></strong><br>
                                <span class="small muted"><?= format_rupiah((float) $m['harga']) ?> / <?= e($m['satuan']) ?></span>
                            </td>
                            <td><?= e($m['nama_kategori'] ?? '-') ?></td>
                            <td class="text-right num">
                                <strong><?= number_format((float) $m['stok_aktual'], 2) ?></strong> <?= e($m['satuan']) ?><br>
                                <span class="small muted">Min: <?= number_format((float) $m['stok_minimum'], 2) ?></span>
                            </td>
                            <td class="text-right num">
                                ROP: <strong><?= number_format((float) $m['reorder_point'], 2) ?></strong><br>
                                <span class="small muted">EOQ: <?= number_format((float) $m['nilai_eoq'], 2) ?></span>
                            </td>
                            <td>
                                <?php if (empty($locs)): ?>
                                    <span class="small muted">Belum dialokasikan ke rak</span>
                                <?php else: ?>
                                    <?php foreach ($locs as $loc): ?>
                                        <span style="display:inline-block; background:var(--bg-subtle); border:1px solid var(--border-subtle); border-radius:6px; padding:2px 8px; margin:2px; font-size:0.76rem;">
                                            <strong><?= e($loc['kode_rak']) ?></strong>: <span class="num"><?= number_format((float) $loc['jumlah_stok'], 2) ?></span>
                                        </span>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge <?= $badgeClass ?>"><?= e($status) ?></span>
                            </td>
                            <?php if (in_array($role_login, ['ADMIN_GUDANG', 'PURCHASING'], true)): ?>
                                <td class="text-center">
                                    <div style="display:inline-flex; gap:6px;">
                                        <a href="?edit=<?= $id_mat ?>" class="btn btn-outline btn-sm">Edit</a>
                                        <?php if ($role_login === 'ADMIN_GUDANG'): ?>
                                            <form method="POST" action="" onsubmit="return confirm('Hapus material <?= e($m['kode_material']) ?>?');">
                                                <input type="hidden" name="csrf_token" value="<?= e($csrf_token) ?>">
                                                <input type="hidden" name="action" value="hapus_material">
                                                <input type="hidden" name="id_material" value="<?= $id_mat ?>">
                                                <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
// Filter pencarian cepat pada tabel master material
document.getElementById('cariMaterialInput')?.addEventListener('input', function () {
    const keyword = this.value.toLowerCase();
    const rows = document.querySelectorAll('#tabelMasterMaterial tbody tr');
    rows.forEach(row => {
        row.style.display = row.textContent.toLowerCase().includes(keyword) ? '' : 'none';
    });
});
</script>

<?php require_once __DIR__ . '/../layouts/footer.php'; ?>
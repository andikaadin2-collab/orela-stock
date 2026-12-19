<?php

declare(strict_types=1);

$authMiddleware = __DIR__ . '/../../config/auth_middleware.php';
if (file_exists($authMiddleware)) {
    require_once $authMiddleware;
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

$dbConfig = __DIR__ . '/../../config/database.php';
if (file_exists($dbConfig)) {
    require_once $dbConfig;
}

if (!isset($pdo) || !($pdo instanceof PDO)) {
    if (function_exists('getDbConnection')) {
        $pdo = getDbConnection();
    } elseif (defined('DB_HOST') && defined('DB_NAME') && defined('DB_USER')) {
        $dbPass = defined('DB_PASS') ? (string) DB_PASS : '';
        $pdo = new PDO(
            'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
            (string) DB_USER,
            $dbPass,
            [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]
        );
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

function hitung_eoq_365(mixed $pemakaianHarian, mixed $biayaPesan, mixed $biayaSimpan): float
{
    $d = is_numeric($pemakaianHarian) ? (float) $pemakaianHarian : 0.0;
    $s = is_numeric($biayaPesan) ? (float) $biayaPesan : 0.0;
    $h = is_numeric($biayaSimpan) ? (float) $biayaSimpan : 0.0;

    if (!is_finite($d) || !is_finite($s) || !is_finite($h) || $d <= 0.0 || $s <= 0.0 || $h <= 0.0) {
        return 0.0;
    }

    $kuadrat = (2.0 * ($d * 365.0) * $s) / $h;
    if (!is_finite($kuadrat) || $kuadrat <= 0.0) {
        return 0.0;
    }

    return round(sqrt($kuadrat), 2);
}

$namaLengkap = (string) ($_SESSION['user']['nama_lengkap'] ?? 'Pengguna');
$role        = (string) ($_SESSION['user']['role'] ?? '');
$eoqRows     = [];
$dbError     = null;

if (isset($pdo) && $pdo instanceof PDO) {
    try {
        $stmt = $pdo->query("
            SELECT
                id_material,
                kode_sku,
                nama_material,
                satuan,
                stok_aktual,
                pemakaian_rata_harian,
                biaya_pesan,
                biaya_simpan,
                reorder_point,
                nilai_eoq,
                status_alert
            FROM material
            ORDER BY kode_sku ASC
        ");
        $eoqRows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        $dbError = $e->getMessage();
    }
} else {
    $dbError = 'Koneksi database PDO ($pdo) belum tersedia.';
}

$pageTitle = 'Analisis EOQ (365 Hari)';
$headerView = __DIR__ . '/../layouts/header.php';
if (file_exists($headerView)) {
    require_once $headerView;
}
?>

<div class="container-fluid py-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <div>
            <h1 class="h4 mb-1">Analisis EOQ (Basis 365 Hari)</h1>
            <small class="text-muted">
                <?= htmlspecialchars($namaLengkap, ENT_QUOTES, 'UTF-8') ?>
                (<?= htmlspecialchars(label_role($role), ENT_QUOTES, 'UTF-8') ?>)
            </small>
        </div>
        <a href="dashboard.php" class="btn btn-outline-secondary btn-sm">Dashboard</a>
    </div>

    <?php if ($dbError !== null): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($dbError, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <div class="table-responsive">
        <table class="table table-bordered table-striped align-middle">
            <thead class="table-light">
                <tr>
                    <th>SKU</th>
                    <th>Nama Material</th>
                    <th class="text-end">Pemakaian/Hari</th>
                    <th class="text-end">EOQ DB</th>
                    <th class="text-end">EOQ (365 Hari)</th>
                    <th class="text-end">ROP</th>
                    <th>Alert</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($eoqRows)): ?>
                    <tr>
                        <td colspan="7" class="text-center text-muted py-4">Tidak ada data material.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($eoqRows as $row): ?>
                        <?php
                        $dHarian = is_numeric($row['pemakaian_rata_harian'] ?? null) ? (float) $row['pemakaian_rata_harian'] : 0.0;
                        $eoqDb   = is_numeric($row['nilai_eoq'] ?? null) ? (float) $row['nilai_eoq'] : 0.0;
                        $eoq365  = hitung_eoq_365(
                            $row['pemakaian_rata_harian'] ?? 0,
                            $row['biaya_pesan'] ?? 0,
                            $row['biaya_simpan'] ?? 0
                        );
                        $rop     = is_numeric($row['reorder_point'] ?? null) ? (float) $row['reorder_point'] : 0.0;
                        ?>
                        <tr>
                            <td><code><?= htmlspecialchars((string) ($row['kode_sku'] ?? ''), ENT_QUOTES, 'UTF-8') ?></code></td>
                            <td><?= htmlspecialchars((string) ($row['nama_material'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            <td class="text-end"><?= number_format($dHarian, 2) ?></td>
                            <td class="text-end"><?= number_format($eoqDb, 2) ?></td>
                            <td class="text-end"><?= number_format($eoq365, 2) ?></td>
                            <td class="text-end"><?= number_format($rop, 2) ?></td>
                            <td><?= htmlspecialchars((string) ($row['status_alert'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
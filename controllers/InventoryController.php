<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../services/StockMutationService.php';

class InventoryController
{
    private PDO $pdo;
    private StockMutationService $service;

    public function __construct()
    {
        $this->pdo = getDbConnection();
        $this->service = new StockMutationService($this->pdo);
    }

    public function handlePost(array $post, array $sessionUser): array
    {
        if (empty($sessionUser['id_user'])) {
            return ['status' => 'error', 'message' => 'Sesi pengguna tidak ditemukan.'];
        }

        $role = (string) ($sessionUser['role'] ?? '');
        if (!in_array($role, ['ADMIN_GUDANG', 'STAF_GUDANG'], true)) {
            return ['status' => 'error', 'message' => 'Role Anda tidak memiliki akses untuk mutasi stok lokasi.'];
        }

        try {
            $result = $this->service->prosesPenyesuaianLokasi([
                'id_stok_lokasi'   => (int) ($post['id_stok_lokasi'] ?? 0),
                'id_material'      => (int) ($post['id_material'] ?? 0),
                'id_user'          => (int) $sessionUser['id_user'],
                'jenis_transaksi'  => (string) ($post['jenis_transaksi'] ?? 'OPNAME'),
                'jumlah_perubahan' => (int) ($post['jumlah_perubahan'] ?? 0),
                'keterangan'       => (string) ($post['keterangan'] ?? ''),
            ]);

            return [
                'status'  => 'success',
                'message' => "Mutasi berhasil. Stok lokasi berubah dari {$result['stok_sebelum']} menjadi {$result['stok_sesudah']}.",
            ];
        } catch (Throwable $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    public function getRingkasanMaterial(): array
    {
        $sql = "
            SELECT
                m.id_material,
                m.kode_sku,
                m.nama_material,
                k.nama_kategori,
                m.satuan,
                m.stok_aktual,
                m.stok_minimum,
                m.stok_maksimum,
                m.reorder_point,
                m.nilai_eoq,
                m.status_alert,
                GROUP_CONCAT(CONCAT(r.kode_rak, ' [ID:', sl.id_stok_lokasi, ']: ', sl.jumlah_stok) ORDER BY r.kode_rak SEPARATOR ' | ') AS detail_rak
            FROM material m
            JOIN kategori_material k ON k.id_kategori = m.id_kategori
            LEFT JOIN stok_lokasi sl ON sl.id_material = m.id_material
            LEFT JOIN rak_gudang r ON r.id_rak = sl.id_rak
            GROUP BY
                m.id_material, m.kode_sku, m.nama_material, k.nama_kategori,
                m.satuan, m.stok_aktual, m.stok_minimum, m.stok_maksimum,
                m.reorder_point, m.nilai_eoq, m.status_alert
            ORDER BY m.kode_sku ASC
        ";
        return $this->pdo->query($sql)->fetchAll();
    }

    public function getDaftarStokLokasi(): array
    {
        $sql = "
            SELECT
                sl.id_stok_lokasi,
                sl.id_material,
                m.kode_sku,
                m.nama_material,
                r.kode_rak,
                r.zona_gudang,
                sl.jumlah_stok
            FROM stok_lokasi sl
            JOIN material m ON m.id_material = sl.id_material
            JOIN rak_gudang r ON r.id_rak = sl.id_rak
            ORDER BY m.kode_sku ASC, r.kode_rak ASC
        ";
        return $this->pdo->query($sql)->fetchAll();
    }
}
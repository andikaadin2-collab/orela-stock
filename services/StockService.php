<?php

declare(strict_types=1);

class StockService
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        if ($pdo === null) {
            require __DIR__ . '/../config/database.php';
            if (!isset($pdo) || !($pdo instanceof PDO)) {
                throw new RuntimeException('Koneksi PDO tidak tersedia dari config/database.php.');
            }
        }

        $this->pdo = $pdo;
    }

    /**
     * Menghitung parameter material: Reorder Point (ROP) dan Economic Order Quantity (EOQ).
     */
    public function hitungParameterMaterial(
        float $pemakaian_rata_harian,
        int $lead_time_hari,
        float $safety_stock,
        float $biaya_pesan,
        float $biaya_simpan
    ): array {
        $reorder_point = ($pemakaian_rata_harian * $lead_time_hari) + $safety_stock;

        if ($biaya_simpan <= 0 || $pemakaian_rata_harian <= 0 || $biaya_pesan <= 0) {
            $nilai_eoq = 0.0;
        } else {
            $permintaan_tahunan = $pemakaian_rata_harian * 365;
            $nilai_eoq = sqrt((2 * $permintaan_tahunan * $biaya_pesan) / $biaya_simpan);
        }

        return [
            'reorder_point' => round($reorder_point, 2),
            'nilai_eoq'     => round($nilai_eoq, 2),
        ];
    }

    /**
     * Menentukan status alert stok material berdasarkan stok aktual, stok minimum, dan reorder point.
     */
    public function tentukanStatusAlert(
        float $stok_aktual,
        float $stok_minimum,
        float $reorder_point
    ): string {
        if ($stok_aktual <= 0) {
            return 'Habis';
        }

        if ($stok_aktual <= $stok_minimum) {
            return 'Kritis';
        }

        if ($stok_aktual <= $reorder_point) {
            return 'Reorder';
        }

        return 'Aman';
    }

    /**
     * Menyinkronkan total stok aktual dan status alert pada tabel material dari tabel stok_lokasi.
     */
    private function sinkronkanStokMaterial(int $id_material): void
    {
        $stmtStok = $this->pdo->prepare(
            'SELECT COALESCE(SUM(jumlah_stok), 0) AS total_stok
             FROM stok_lokasi
             WHERE id_material = :id_material'
        );
        $stmtStok->execute([':id_material' => $id_material]);
        $stok_aktual = (float) $stmtStok->fetchColumn();

        $stmtMaterial = $this->pdo->prepare(
            'SELECT stok_minimum, reorder_point
             FROM material
             WHERE id_material = :id_material
             FOR UPDATE'
        );
        $stmtMaterial->execute([':id_material' => $id_material]);
        $material = $stmtMaterial->fetch(PDO::FETCH_ASSOC);

        if (!$material) {
            throw new RuntimeException("Material dengan ID {$id_material} tidak ditemukan.");
        }

        $status_alert = $this->tentukanStatusAlert(
            $stok_aktual,
            (float) $material['stok_minimum'],
            (float) $material['reorder_point']
        );

        $stmtUpdate = $this->pdo->prepare(
            'UPDATE material
             SET stok_aktual = :stok_aktual,
                 status_alert = :status_alert
             WHERE id_material = :id_material'
        );
        $stmtUpdate->execute([
            ':stok_aktual'  => $stok_aktual,
            ':status_alert' => $status_alert,
            ':id_material'  => $id_material,
        ]);
    }

    /**
     * Mutasi masuk: menambah stok pada rak tertentu, menyinkronkan material, dan mencatat histori stok.
     */
    public function tambahStok(
        int $id_material,
        int $id_rak,
        float $jumlah,
        int $id_user,
        ?int $id_alokasi_masuk = null,
        string $keterangan = ''
    ): bool {
        if ($jumlah <= 0) {
            throw new InvalidArgumentException('Jumlah penambahan stok harus lebih besar dari 0.');
        }

        try {
            $this->pdo->beginTransaction();

            $stmtLock = $this->pdo->prepare(
                'SELECT jumlah_stok
                 FROM stok_lokasi
                 WHERE id_material = :id_material AND id_rak = :id_rak
                 FOR UPDATE'
            );
            $stmtLock->execute([
                ':id_material' => $id_material,
                ':id_rak'      => $id_rak,
            ]);
            $row = $stmtLock->fetch(PDO::FETCH_ASSOC);

            if ($row) {
                $stok_sebelum = (float) $row['jumlah_stok'];
                $stok_sesudah = $stok_sebelum + $jumlah;

                $stmtUpsert = $this->pdo->prepare(
                    'UPDATE stok_lokasi
                     SET jumlah_stok = :jumlah_stok
                     WHERE id_material = :id_material AND id_rak = :id_rak'
                );
                $stmtUpsert->execute([
                    ':jumlah_stok' => $stok_sesudah,
                    ':id_material' => $id_material,
                    ':id_rak'      => $id_rak,
                ]);
            } else {
                $stok_sebelum = 0.0;
                $stok_sesudah = $jumlah;

                $stmtUpsert = $this->pdo->prepare(
                    'INSERT INTO stok_lokasi (id_material, id_rak, jumlah_stok)
                     VALUES (:id_material, :id_rak, :jumlah_stok)'
                );
                $stmtUpsert->execute([
                    ':id_material' => $id_material,
                    ':id_rak'      => $id_rak,
                    ':jumlah_stok' => $stok_sesudah,
                ]);
            }

            $this->sinkronkanStokMaterial($id_material);

            $this->catatHistoriStok(
                $id_material,
                $id_rak,
                'MASUK',
                $stok_sebelum,
                $jumlah,
                $stok_sesudah,
                $id_alokasi_masuk,
                null,
                null,
                null,
                $id_user,
                $keterangan
            );

            $this->pdo->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Mutasi keluar: memvalidasi kecukupan stok, mengurangi stok rak, menyinkronkan material, dan mencatat histori.
     */
    public function kurangiStok(
        int $id_material,
        int $id_rak,
        float $jumlah,
        int $id_user,
        ?int $id_detail_keluar = null,
        string $keterangan = ''
    ): bool {
        if ($jumlah <= 0) {
            throw new InvalidArgumentException('Jumlah pengurangan stok harus lebih besar dari 0.');
        }

        try {
            $this->pdo->beginTransaction();

            $stmtLock = $this->pdo->prepare(
                'SELECT jumlah_stok
                 FROM stok_lokasi
                 WHERE id_material = :id_material AND id_rak = :id_rak
                 FOR UPDATE'
            );
            $stmtLock->execute([
                ':id_material' => $id_material,
                ':id_rak'      => $id_rak,
            ]);
            $row = $stmtLock->fetch(PDO::FETCH_ASSOC);

            $stok_sebelum = $row ? (float) $row['jumlah_stok'] : 0.0;
            if (!$row || $stok_sebelum < $jumlah) {
                throw new RuntimeException(
                    "Stok tidak mencukupi pada rak ID {$id_rak} untuk material ID {$id_material} (tersedia: {$stok_sebelum}, diminta: {$jumlah})."
                );
            }

            $stok_sesudah = $stok_sebelum - $jumlah;

            $stmtUpdate = $this->pdo->prepare(
                'UPDATE stok_lokasi
                 SET jumlah_stok = :jumlah_stok
                 WHERE id_material = :id_material AND id_rak = :id_rak'
            );
            $stmtUpdate->execute([
                ':jumlah_stok' => $stok_sesudah,
                ':id_material' => $id_material,
                ':id_rak'      => $id_rak,
            ]);

            $this->sinkronkanStokMaterial($id_material);

            $this->catatHistoriStok(
                $id_material,
                $id_rak,
                'KELUAR',
                $stok_sebelum,
                -$jumlah,
                $stok_sesudah,
                null,
                $id_detail_keluar,
                null,
                null,
                $id_user,
                $keterangan
            );

            $this->pdo->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Mutasi transfer antar rak: mengurangi stok rak asal, menambah stok rak tujuan, menyinkronkan material, dan mencatat histori.
     */
    public function transferStok(
        int $id_material,
        int $id_rak_asal,
        int $id_rak_tujuan,
        float $jumlah,
        int $id_user,
        ?int $id_detail_transfer = null,
        string $keterangan = ''
    ): bool {
        if ($jumlah <= 0) {
            throw new InvalidArgumentException('Jumlah transfer stok harus lebih besar dari 0.');
        }

        if ($id_rak_asal === $id_rak_tujuan) {
            throw new InvalidArgumentException('Rak asal dan rak tujuan tidak boleh sama.');
        }

        try {
            $this->pdo->beginTransaction();

            // Kunci baris secara berurutan berdasarkan id_rak untuk mencegah deadlock
            $rakPertama = min($id_rak_asal, $id_rak_tujuan);
            $rakKedua   = max($id_rak_asal, $id_rak_tujuan);

            $stmtLock = $this->pdo->prepare(
                'SELECT jumlah_stok
                 FROM stok_lokasi
                 WHERE id_material = :id_material AND id_rak = :id_rak
                 FOR UPDATE'
            );

            $stmtLock->execute([':id_material' => $id_material, ':id_rak' => $rakPertama]);
            $rowPertama = $stmtLock->fetch(PDO::FETCH_ASSOC);

            $stmtLock->execute([':id_material' => $id_material, ':id_rak' => $rakKedua]);
            $rowKedua = $stmtLock->fetch(PDO::FETCH_ASSOC);

            $rowAsal   = ($rakPertama === $id_rak_asal) ? $rowPertama : $rowKedua;
            $rowTujuan = ($rakPertama === $id_rak_tujuan) ? $rowPertama : $rowKedua;

            $stok_asal_sebelum = $rowAsal ? (float) $rowAsal['jumlah_stok'] : 0.0;
            if (!$rowAsal || $stok_asal_sebelum < $jumlah) {
                throw new RuntimeException(
                    "Stok rak asal ID {$id_rak_asal} tidak mencukupi untuk transfer material ID {$id_material} (tersedia: {$stok_asal_sebelum}, diminta: {$jumlah})."
                );
            }

            $stok_asal_sesudah = $stok_asal_sebelum - $jumlah;
            $stmtUpdateAsal = $this->pdo->prepare(
                'UPDATE stok_lokasi
                 SET jumlah_stok = :jumlah_stok
                 WHERE id_material = :id_material AND id_rak = :id_rak'
            );
            $stmtUpdateAsal->execute([
                ':jumlah_stok' => $stok_asal_sesudah,
                ':id_material' => $id_material,
                ':id_rak'      => $id_rak_asal,
            ]);

            if ($rowTujuan) {
                $stok_tujuan_sebelum = (float) $rowTujuan['jumlah_stok'];
                $stok_tujuan_sesudah = $stok_tujuan_sebelum + $jumlah;

                $stmtUpsertTujuan = $this->pdo->prepare(
                    'UPDATE stok_lokasi
                     SET jumlah_stok = :jumlah_stok
                     WHERE id_material = :id_material AND id_rak = :id_rak'
                );
                $stmtUpsertTujuan->execute([
                    ':jumlah_stok' => $stok_tujuan_sesudah,
                    ':id_material' => $id_material,
                    ':id_rak'      => $id_rak_tujuan,
                ]);
            } else {
                $stok_tujuan_sebelum = 0.0;
                $stok_tujuan_sesudah = $jumlah;

                $stmtUpsertTujuan = $this->pdo->prepare(
                    'INSERT INTO stok_lokasi (id_material, id_rak, jumlah_stok)
                     VALUES (:id_material, :id_rak, :jumlah_stok)'
                );
                $stmtUpsertTujuan->execute([
                    ':id_material' => $id_material,
                    ':id_rak'      => $id_rak_tujuan,
                    ':jumlah_stok' => $stok_tujuan_sesudah,
                ]);
            }

            $this->sinkronkanStokMaterial($id_material);

            $this->catatHistoriStok(
                $id_material,
                $id_rak_asal,
                'TRANSFER',
                $stok_asal_sebelum,
                -$jumlah,
                $stok_asal_sesudah,
                null,
                null,
                $id_detail_transfer,
                null,
                $id_user,
                $keterangan
            );

            $this->catatHistoriStok(
                $id_material,
                $id_rak_tujuan,
                'TRANSFER',
                $stok_tujuan_sebelum,
                $jumlah,
                $stok_tujuan_sesudah,
                null,
                null,
                $id_detail_transfer,
                null,
                $id_user,
                $keterangan
            );

            $this->pdo->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Penyesuaian stok opname: menghitung selisih (stok fisik - stok sistem), menyetel stok lokasi,
     * menyinkronkan material, dan mencatat histori stok.
     */
    public function sesuaikanOpname(
        int $id_material,
        int $id_rak,
        float $stok_fisik,
        int $id_user,
        ?int $id_detail_opname = null,
        string $keterangan = ''
    ): bool {
        if ($stok_fisik < 0) {
            throw new InvalidArgumentException('Stok fisik hasil opname tidak boleh bernilai negatif.');
        }

        try {
            $this->pdo->beginTransaction();

            $stmtLock = $this->pdo->prepare(
                'SELECT jumlah_stok
                 FROM stok_lokasi
                 WHERE id_material = :id_material AND id_rak = :id_rak
                 FOR UPDATE'
            );
            $stmtLock->execute([
                ':id_material' => $id_material,
                ':id_rak'      => $id_rak,
            ]);
            $row = $stmtLock->fetch(PDO::FETCH_ASSOC);

            if ($row) {
                $stok_sistem = (float) $row['jumlah_stok'];

                $stmtUpsert = $this->pdo->prepare(
                    'UPDATE stok_lokasi
                     SET jumlah_stok = :jumlah_stok
                     WHERE id_material = :id_material AND id_rak = :id_rak'
                );
                $stmtUpsert->execute([
                    ':jumlah_stok' => $stok_fisik,
                    ':id_material' => $id_material,
                    ':id_rak'      => $id_rak,
                ]);
            } else {
                $stok_sistem = 0.0;

                $stmtUpsert = $this->pdo->prepare(
                    'INSERT INTO stok_lokasi (id_material, id_rak, jumlah_stok)
                     VALUES (:id_material, :id_rak, :jumlah_stok)'
                );
                $stmtUpsert->execute([
                    ':id_material' => $id_material,
                    ':id_rak'      => $id_rak,
                    ':jumlah_stok' => $stok_fisik,
                ]);
            }

            $selisih = $stok_fisik - $stok_sistem;

            $this->sinkronkanStokMaterial($id_material);

            $this->catatHistoriStok(
                $id_material,
                $id_rak,
                'OPNAME',
                $stok_sistem,
                $selisih,
                $stok_fisik,
                null,
                null,
                null,
                $id_detail_opname,
                $id_user,
                $keterangan
            );

            $this->pdo->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Mencatat mutasi ke tabel histori_stok dengan 1 FK sumber aktif dan 3 FK sumber lain NULL.
     */
    private function catatHistoriStok(
        int $id_material,
        int $id_rak,
        string $jenis_mutasi,
        float $stok_sebelum,
        float $jumlah_perubahan,
        float $stok_sesudah,
        ?int $id_alokasi_masuk,
        ?int $id_detail_keluar,
        ?int $id_detail_transfer,
        ?int $id_detail_opname,
        int $id_user,
        string $keterangan
    ): void {
        $stmtHistori = $this->pdo->prepare(
            'INSERT INTO histori_stok (
                id_material,
                id_rak,
                jenis_mutasi,
                stok_sebelum,
                jumlah_perubahan,
                stok_sesudah,
                id_alokasi_masuk,
                id_detail_keluar,
                id_detail_transfer,
                id_detail_opname,
                id_user,
                keterangan,
                tanggal_mutasi
            ) VALUES (
                :id_material,
                :id_rak,
                :jenis_mutasi,
                :stok_sebelum,
                :jumlah_perubahan,
                :stok_sesudah,
                :id_alokasi_masuk,
                :id_detail_keluar,
                :id_detail_transfer,
                :id_detail_opname,
                :id_user,
                :keterangan,
                NOW()
            )'
        );

        $stmtHistori->bindValue(':id_material', $id_material, PDO::PARAM_INT);
        $stmtHistori->bindValue(':id_rak', $id_rak, PDO::PARAM_INT);
        $stmtHistori->bindValue(':jenis_mutasi', $jenis_mutasi, PDO::PARAM_STR);
        $stmtHistori->bindValue(':stok_sebelum', $stok_sebelum);
        $stmtHistori->bindValue(':jumlah_perubahan', $jumlah_perubahan);
        $stmtHistori->bindValue(':stok_sesudah', $stok_sesudah);
        $stmtHistori->bindValue(
            ':id_alokasi_masuk',
            $id_alokasi_masuk,
            $id_alokasi_masuk === null ? PDO::PARAM_NULL : PDO::PARAM_INT
        );
        $stmtHistori->bindValue(
            ':id_detail_keluar',
            $id_detail_keluar,
            $id_detail_keluar === null ? PDO::PARAM_NULL : PDO::PARAM_INT
        );
        $stmtHistori->bindValue(
            ':id_detail_transfer',
            $id_detail_transfer,
            $id_detail_transfer === null ? PDO::PARAM_NULL : PDO::PARAM_INT
        );
        $stmtHistori->bindValue(
            ':id_detail_opname',
            $id_detail_opname,
            $id_detail_opname === null ? PDO::PARAM_NULL : PDO::PARAM_INT
        );
        $stmtHistori->bindValue(':id_user', $id_user, PDO::PARAM_INT);
        $stmtHistori->bindValue(':keterangan', $keterangan, PDO::PARAM_STR);

        $stmtHistori->execute();
    }
}
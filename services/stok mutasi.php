<?php

declare(strict_types=1);

$dbConfig = __DIR__ . '/../config/database.php';
if (file_exists($dbConfig)) {
    require_once $dbConfig;
}

class StockMutationService
{
    private PDO $pdo;
    public function __construct(?PDO $pdo = null)
    {
        if ($pdo instanceof PDO) {
            $this->pdo = $pdo;
            return;
        }

        if (function_exists('getDbConnection')) {
            $conn = getDbConnection();
            if ($conn instanceof PDO) {
                $this->pdo = $conn;
                return;
            }
        }

        global $pdo;
        if (isset($pdo) && $pdo instanceof PDO) {
            $this->pdo = $pdo;
            return;
        }

        throw new RuntimeException('Koneksi database PDO belum tersedia.');
    }

    public function sinkronkanMaterial(int $idMaterial): void
    {
        $stmtSum = $this->pdo->prepare("
            SELECT COALESCE(SUM(jumlah_stok), 0)
            FROM stok_lokasi
            WHERE id_material = :id_material
        ");
        $stmtSum->execute([':id_material' => $idMaterial]);
        $totalStok = (int) $stmtSum->fetchColumn();

        $stmtMat = $this->pdo->prepare("
            SELECT stok_minimum, stok_maksimum, reorder_point
            FROM material
            WHERE id_material = :id_material
            FOR UPDATE
        ");
        $stmtMat->execute([':id_material' => $idMaterial]);
        $mat = $stmtMat->fetch(PDO::FETCH_ASSOC);

        if (!$mat) {
            throw new RuntimeException("Material dengan ID {$idMaterial} tidak ditemukan.");
        }

        $min = (int) $mat['stok_minimum'];
        $max = (int) $mat['stok_maksimum'];
        $rop = (float) $mat['reorder_point'];

        if ($min > $max) {
            throw new DomainException("Konfigurasi stok_minimum ({$min}) melebihi stok_maksimum ({$max}).");
        }
        if ($totalStok < 0 || $totalStok > $max) {
            throw new DomainException("Total stok ({$totalStok}) di luar batas maksimum ({$max}).");
        }

        if ($totalStok === 0) {
            $statusAlert = 'Habis';
        } elseif ($totalStok <= $min) {
            $statusAlert = 'Kritis';
        } elseif ($totalStok <= $rop) {
            $statusAlert = 'Reorder';
        } else {
            $statusAlert = 'Aman';
        }

        $stmtUpd = $this->pdo->prepare("
            UPDATE material
            SET stok_aktual = :stok_aktual,
                status_alert = :status_alert
            WHERE id_material = :id_material
        ");
        $stmtUpd->execute([
            ':stok_aktual'  => $totalStok,
            ':status_alert' => $statusAlert,
            ':id_material'  => $idMaterial,
        ]);
    }

    public function prosesPenyesuaianLokasi(array $input): array
    {
        $idStokLokasi = (int) ($input['id_stok_lokasi'] ?? 0);
        $idUser       = (int) ($input['id_user'] ?? 0);
        $jenis        = strtoupper(trim((string) ($input['jenis_transaksi'] ?? 'OPNAME')));
        $delta        = (int) ($input['jumlah_perubahan'] ?? 0);
        $keterangan   = trim((string) ($input['keterangan'] ?? 'Penyesuaian stok inventori'));

        $allowedJenis = ['MASUK', 'KELUAR', 'TRANSFER_MASUK', 'TRANSFER_KELUAR', 'OPNAME'];
        if (!in_array($jenis, $allowedJenis, true)) {
            throw new InvalidArgumentException("Jenis transaksi '{$jenis}' tidak dikenali.");
        }
        if ($idStokLokasi <= 0 || $idUser <= 0) {
            throw new InvalidArgumentException("Lokasi stok dan pengguna wajib dipilih.");
        }
        if ($delta === 0) {
            throw new InvalidArgumentException("Jumlah perubahan stok tidak boleh 0.");
        }
        if ($keterangan === '') {
            $keterangan = "Mutasi {$jenis} pada lokasi #{$idStokLokasi}";
        }

        $sources = [
            'id_alokasi_masuk'   => !empty($input['id_alokasi_masuk']) ? (int) $input['id_alokasi_masuk'] : null,
            'id_detail_keluar'   => !empty($input['id_detail_keluar']) ? (int) $input['id_detail_keluar'] : null,
            'id_detail_transfer' => !empty($input['id_detail_transfer']) ? (int) $input['id_detail_transfer'] : null,
            'id_detail_opname'   => !empty($input['id_detail_opname']) ? (int) $input['id_detail_opname'] : null,
        ];

        $this->pdo->beginTransaction();
        try {
            $stmtLoc = $this->pdo->prepare("
                SELECT sl.id_stok_lokasi, sl.id_material, sl.id_rak, sl.jumlah_stok, r.kapasitas_rak
                FROM stok_lokasi sl
                JOIN rak_gudang r ON r.id_rak = sl.id_rak
                WHERE sl.id_stok_lokasi = :id_stok_lokasi
                FOR UPDATE
            ");
            $stmtLoc->execute([':id_stok_lokasi' => $idStokLokasi]);
            $loc = $stmtLoc->fetch(PDO::FETCH_ASSOC);

            if (!$loc) {
                throw new RuntimeException("Data stok lokasi ID {$idStokLokasi} tidak ditemukan.");
            }

            $idMaterial  = (int) $loc['id_material'];
            $idRak       = (int) $loc['id_rak'];
            $stokSebelum = (int) $loc['jumlah_stok'];
            $stokSesudah = $stokSebelum + $delta;

            if ($stokSesudah < 0) {
                throw new DomainException("Stok di rak tidak mencukupi (saldo saat ini: {$stokSebelum}).");
            }

            $stmtRak = $this->pdo->prepare("
                SELECT COALESCE(SUM(jumlah_stok), 0)
                FROM stok_lokasi
                WHERE id_rak = :id_rak AND id_stok_lokasi <> :id_stok_lokasi
            ");
            $stmtRak->execute([
                ':id_rak'         => $idRak,
                ':id_stok_lokasi' => $idStokLokasi,
            ]);
            $stokRakLain = (int) $stmtRak->fetchColumn();
            if (($stokRakLain + $stokSesudah) > (int) $loc['kapasitas_rak']) {
                throw new DomainException("Kapasitas rak melebihi batas maksimal ({$loc['kapasitas_rak']}).");
            }

            $filledCount = count(array_filter($sources, static fn($v) => $v !== null));
            if ($filledCount === 0) {
                $sources = $this->buatSumberOtomatis(
                    $jenis,
                    $idStokLokasi,
                    $idMaterial,
                    $idRak,
                    $idUser,
                    $stokSebelum,
                    $stokSesudah,
                    $delta,
                    $keterangan
                );
                $filledCount = count(array_filter($sources, static fn($v) => $v !== null));
            }

            if ($filledCount !== 1) {
                throw new InvalidArgumentException("Tepat satu FK sumber transaksi wajib terisi pada histori_stok.");
            }

            $stmtUpdLoc = $this->pdo->prepare("
                UPDATE stok_lokasi
                SET jumlah_stok = :jumlah_stok
                WHERE id_stok_lokasi = :id_stok_lokasi
            ");
            $stmtUpdLoc->execute([
                ':jumlah_stok'    => $stokSesudah,
                ':id_stok_lokasi' => $idStokLokasi,
            ]);

            $stmtHist = $this->pdo->prepare("
                INSERT INTO histori_stok (
                    id_stok_lokasi, id_material, id_user, jenis_transaksi,
                    tanggal_pergerakan, stok_sebelum, jumlah_perubahan, stok_sesudah,
                    id_alokasi_masuk, id_detail_keluar, id_detail_transfer, id_detail_opname,
                    keterangan
                ) VALUES (
                    :id_stok_lokasi, :id_material, :id_user, :jenis_transaksi,
                    :tanggal_pergerakan, :stok_sebelum, :jumlah_perubahan, :stok_sesudah,
                    :id_alokasi_masuk, :id_detail_keluar, :id_detail_transfer, :id_detail_opname,
                    :keterangan
                )
            ");
            $stmtHist->execute([
                ':id_stok_lokasi'     => $idStokLokasi,
                ':id_material'        => $idMaterial,
                ':id_user'            => $idUser,
                ':jenis_transaksi'    => $jenis,
                ':tanggal_pergerakan' => date('Y-m-d H:i:s'),
                ':stok_sebelum'       => $stokSebelum,
                ':jumlah_perubahan'   => $delta,
                ':stok_sesudah'       => $stokSesudah,
                ':id_alokasi_masuk'   => $sources['id_alokasi_masuk'],
                ':id_detail_keluar'   => $sources['id_detail_keluar'],
                ':id_detail_transfer' => $sources['id_detail_transfer'],
                ':id_detail_opname'   => $sources['id_detail_opname'],
                ':keterangan'         => $keterangan,
            ]);

            $this->sinkronkanMaterial($idMaterial);
            $this->pdo->commit();

            return [
                'stok_sebelum' => $stokSebelum,
                'stok_sesudah' => $stokSesudah,
            ];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    private function buatSumberOtomatis(
        string $jenis,
        int $idStokLokasi,
        int $idMaterial,
        int $idRak,
        int $idUser,
        int $stokSebelum,
        int $stokSesudah,
        int $delta,
        string $keterangan
    ): array {
        $empty = [
            'id_alokasi_masuk'   => null,
            'id_detail_keluar'   => null,
            'id_detail_transfer' => null,
            'id_detail_opname'   => null,
        ];

        $idStaf = $this->resolveStafGudangId($idUser);
        $now    = date('Y-m-d H:i:s');
        $today  = date('Y-m-d');
        $suffix = date('YmdHis') . '-' . random_int(10, 99);

        if ($jenis === 'OPNAME') {
            $stmtHdr = $this->pdo->prepare("
                INSERT INTO stock_opname (
                    id_staf_pelaksana, id_admin_validasi, nomor_ba_opname,
                    tanggal_opname, status_validasi, catatan_validasi
                ) VALUES (
                    :id_staf, NULL, :no_ba, :tgl, 'Menunggu Validasi', :catatan
                )
            ");
            $stmtHdr->execute([
                ':id_staf' => $idStaf,
                ':no_ba'   => 'OPN-ADJ-' . $suffix,
                ':tgl'     => $today,
                ':catatan' => $keterangan,
            ]);
            $idOpname = (int) $this->pdo->lastInsertId();

            $stmtDet = $this->pdo->prepare("
                INSERT INTO detail_opname (
                    id_opname, id_stok_lokasi, stok_sistem_saat_hitung,
                    stok_fisik, selisih_stok, keterangan_selisih
                ) VALUES (
                    :id_opname, :id_stok_lokasi, :stok_sistem,
                    :stok_fisik, :selisih, :ket
                )
            ");
            $stmtDet->execute([
                ':id_opname'      => $idOpname,
                ':id_stok_lokasi' => $idStokLokasi,
                ':stok_sistem'    => $stokSebelum,
                ':stok_fisik'     => $stokSesudah,
                ':selisih'        => $delta,
                ':ket'            => $keterangan,
            ]);
            $empty['id_detail_opname'] = (int) $this->pdo->lastInsertId();
            return $empty;
        }

        if ($jenis === 'KELUAR') {
            $qtyKeluar = abs($delta);
            $idProyek = (int) $this->pdo->query("SELECT id_proyek FROM proyek_kapal ORDER BY id_proyek ASC LIMIT 1")->fetchColumn();
            if ($idProyek <= 0) {
                throw new RuntimeException("Tidak ada data proyek_kapal untuk mencatat bon keluar.");
            }

            $stmtHdr = $this->pdo->prepare("
                INSERT INTO barang_keluar (
                    id_staf, id_proyek, id_admin_penyetuju, nomor_bon_keluar,
                    tanggal_pengajuan, tanggal_persetujuan, tanggal_serah_terima,
                    status_persetujuan, status_pengambilan, keperluan_bengkel
                ) VALUES (
                    :id_staf, :id_proyek, NULL, :no_bon,
                    :tgl_aju, :tgl_setuju, :tgl_serah,
                    'Disetujui', 'Sudah Diserahkan', :keperluan
                )
            ");
            $stmtHdr->execute([
                ':id_staf'    => $idStaf,
                ':id_proyek'  => $idProyek,
                ':no_bon'     => 'BK-ADJ-' . $suffix,
                ':tgl_aju'    => $now,
                ':tgl_setuju' => $now,
                ':tgl_serah'  => $now,
                ':keperluan'  => $keterangan,
            ]);
            $idKeluar = (int) $this->pdo->lastInsertId();

            $stmtDet = $this->pdo->prepare("
                INSERT INTO detail_barang_keluar (id_keluar, id_material, id_rak, jumlah_keluar)
                VALUES (:id_keluar, :id_material, :id_rak, :qty)
            ");
            $stmtDet->execute([
                ':id_keluar'   => $idKeluar,
                ':id_material' => $idMaterial,
                ':id_rak'      => $idRak,
                ':qty'         => $qtyKeluar,
            ]);
            $empty['id_detail_keluar'] = (int) $this->pdo->lastInsertId();
            return $empty;
        }

        if ($jenis === 'MASUK') {
            $qtyMasuk = abs($delta);
            $idDetailPo = (int) $this->pdo->query("SELECT id_detail_po FROM detail_po ORDER BY id_detail_po ASC LIMIT 1")->fetchColumn();
            if ($idDetailPo <= 0) {
                throw new RuntimeException("Tidak ada data detail_po sebagai referensi penerimaan.");
            }

            $stmtMasuk = $this->pdo->prepare("
                INSERT INTO barang_masuk (
                    id_staf, id_masuk_asal, nomor_surat_jalan,
                    tanggal_masuk, catatan_penerimaan, status_penerimaan
                ) VALUES (
                    :id_staf, NULL, :no_sj, :tgl, :catatan, 'Selesai'
                )
            ");
            $stmtMasuk->execute([
                ':id_staf'  => $idStaf,
                ':no_sj'    => 'SJ-ADJ-' . $suffix,
                ':tgl'      => $now,
                ':catatan'  => $keterangan,
            ]);
            $idMasuk = (int) $this->pdo->lastInsertId();

            $stmtDet = $this->pdo->prepare("
                INSERT INTO detail_barang_masuk (
                    id_masuk, id_detail_po, jenis_kondisi, jumlah_diterima, catatan_kondisi
                ) VALUES (
                    :id_masuk, :id_detail_po, 'BAIK', :qty, :catatan
                )
            ");
            $stmtDet->execute([
                ':id_masuk'     => $idMasuk,
                ':id_detail_po' => $idDetailPo,
                ':qty'          => $qtyMasuk,
                ':catatan'      => $keterangan,
            ]);
            $idDetailMasuk = (int) $this->pdo->lastInsertId();

            $stmtAlok = $this->pdo->prepare("
                INSERT INTO alokasi_barang_masuk (id_detail_masuk, id_rak, jumlah_dialokasikan)
                VALUES (:id_detail_masuk, :id_rak, :qty)
            ");
            $stmtAlok->execute([
                ':id_detail_masuk' => $idDetailMasuk,
                ':id_rak'          => $idRak,
                ':qty'             => $qtyMasuk,
            ]);
            $empty['id_alokasi_masuk'] = (int) $this->pdo->lastInsertId();
            return $empty;
        }

        $qtyTrf = abs($delta);
        $stmtRakLain = $this->pdo->prepare("SELECT id_rak FROM rak_gudang WHERE id_rak <> :id_rak ORDER BY id_rak ASC LIMIT 1");
        $stmtRakLain->execute([':id_rak' => $idRak]);
        $idRakLain = (int) $stmtRakLain->fetchColumn();
        if ($idRakLain <= 0) {
            throw new RuntimeException("Minimal harus ada 2 rak berbeda untuk mencatat transfer stok.");
        }

        $rakAsal   = $jenis === 'TRANSFER_KELUAR' ? $idRak : $idRakLain;
        $rakTujuan = $jenis === 'TRANSFER_KELUAR' ? $idRakLain : $idRak;

        $stmtTrf = $this->pdo->prepare("
            INSERT INTO transfer_stok (
                id_staf, id_admin_penyetuju, nomor_transfer,
                tanggal_pengajuan, tanggal_persetujuan, tanggal_transfer,
                status_transfer, keterangan
            ) VALUES (
                :id_staf, NULL, :no_trf, :tgl_aju, :tgl_setuju, :tgl_trf,
                'Selesai', :ket
            )
        ");
        $stmtTrf->execute([
            ':id_staf'    => $idStaf,
            ':no_trf'     => 'TRF-ADJ-' . $suffix,
            ':tgl_aju'    => $now,
            ':tgl_setuju' => $now,
            ':tgl_trf'    => $now,
            ':ket'        => $keterangan,
        ]);
        $idTransfer = (int) $this->pdo->lastInsertId();

        $stmtDetTrf = $this->pdo->prepare("
            INSERT INTO detail_transfer_stok (
                id_transfer, id_material, id_rak_asal, id_rak_tujuan, jumlah_transfer
            ) VALUES (
                :id_transfer, :id_material, :rak_asal, :rak_tujuan, :qty
            )
        ");
        $stmtDetTrf->execute([
            ':id_transfer' => $idTransfer,
            ':id_material' => $idMaterial,
            ':rak_asal'    => $rakAsal,
            ':rak_tujuan'  => $rakTujuan,
            ':qty'         => $qtyTrf,
        ]);
        $empty['id_detail_transfer'] = (int) $this->pdo->lastInsertId();
        return $empty;
    }

    private function resolveStafGudangId(int $idUser): int
    {
        $stmt = $this->pdo->prepare("SELECT id_user FROM staf_gudang WHERE id_user = :id_user");
        $stmt->execute([':id_user' => $idUser]);
        $found = $stmt->fetchColumn();
        if ($found) {
            return (int) $found;
        }

        $fallback = $this->pdo->query("SELECT id_user FROM staf_gudang ORDER BY id_user ASC LIMIT 1")->fetchColumn();
        if (!$fallback) {
            throw new RuntimeException("Tidak ada staf_gudang terdaftar pada database.");
        }
        return (int) $fallback;
    }
}
-- ===============================================================
-- DATABASE ORELA-STOCK - PT ORELA SHIPYARD
-- Versi: FINAL TERKONSISTENSI - Putaran 4 + batas stok minimum dan maksimum
-- Kompatibel: MySQL/MariaDB pada Laragon (InnoDB)
-- Dibuat dengan perintah SQL dasar agar mudah dipelajari.
-- Validasi batas stok/jumlah dilakukan aplikasi agar kompatibel lintas versi MySQL/MariaDB Laragon.
-- PERINGATAN: DROP DATABASE akan menghapus database orela_stock lama. Backup terlebih dahulu.
-- Cascade: detail anak mengikuti penghapusan header; master dan histori transaksi memakai RESTRICT.
-- NULL hanya dipakai untuk relasi yang memang belum berlaku/tidak relevan (mis. belum divalidasi,
-- penerimaan bukan barang pengganti, atau FK sumber histori yang bukan jenis transaksinya).
-- Catatan: skrip ini membangun ulang database dari awal.
-- ===============================================================
DROP DATABASE IF EXISTS orela_stock;
CREATE DATABASE orela_stock CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE orela_stock;

-- ===============================================================
-- 1. TABEL PENGGUNA DAN MASTER DATA
-- ===============================================================
CREATE TABLE IF NOT EXISTS user (
    id_user INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    nama_lengkap VARCHAR(100) NOT NULL,
    no_hp VARCHAR(20),
    role ENUM('ADMIN_GUDANG','STAF_GUDANG','PURCHASING') NOT NULL,
    status_aktif TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS admin_gudang (
    id_user INT PRIMARY KEY,
    kode_kepala_gudang VARCHAR(30) NOT NULL UNIQUE,
    area_tanggung_jawab VARCHAR(100),
    FOREIGN KEY (id_user) REFERENCES user(id_user) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS staf_gudang (
    id_user INT PRIMARY KEY,
    no_reg_storekeeper VARCHAR(30) NOT NULL UNIQUE,
    FOREIGN KEY (id_user) REFERENCES user(id_user) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS purchasing (
    id_user INT PRIMARY KEY,
    spesialisasi_vendor VARCHAR(100),
    FOREIGN KEY (id_user) REFERENCES user(id_user) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS kategori_material (
    id_kategori INT AUTO_INCREMENT PRIMARY KEY,
    nama_kategori VARCHAR(80) NOT NULL UNIQUE,
    deskripsi VARCHAR(255)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS rak_gudang (
    id_rak INT AUTO_INCREMENT PRIMARY KEY,
    kode_rak VARCHAR(30) NOT NULL UNIQUE,
    zona_gudang VARCHAR(50) NOT NULL,
    kapasitas_rak INT NOT NULL
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS proyek_kapal (
    id_proyek INT AUTO_INCREMENT PRIMARY KEY,
    kode_proyek VARCHAR(30) NOT NULL UNIQUE,
    nama_kapal VARCHAR(100) NOT NULL,
    jenis_kapal VARCHAR(40) NOT NULL,
    jenis_pekerjaan ENUM('Shipbuilding','Ship Repair') NOT NULL,
    status_proyek ENUM('Berjalan','Selesai','Ditunda') NOT NULL DEFAULT 'Berjalan'
) ENGINE=InnoDB;

-- ===============================================================
-- 2. MATERIAL DAN STOK PER RAK
-- stok_minimum/stok_maksimum adalah batas total stok per material.
-- stok_aktual merupakan total dari seluruh STOK_LOKASI.
-- ===============================================================
CREATE TABLE IF NOT EXISTS material (
    id_material INT AUTO_INCREMENT PRIMARY KEY,
    id_kategori INT NOT NULL,
    kode_sku VARCHAR(30) NOT NULL UNIQUE,
    nama_material VARCHAR(120) NOT NULL,
    satuan VARCHAR(20) NOT NULL,
    stok_aktual INT NOT NULL DEFAULT 0,
    stok_minimum INT NOT NULL DEFAULT 0,
    stok_maksimum INT NOT NULL,
    harga_satuan DECIMAL(15,2) NOT NULL DEFAULT 0,
    pemakaian_rata_harian DECIMAL(12,2) NOT NULL DEFAULT 0,
    lead_time_hari INT NOT NULL DEFAULT 0,
    biaya_pesan DECIMAL(15,2) NOT NULL DEFAULT 0,
    biaya_simpan DECIMAL(15,2) NOT NULL DEFAULT 0,
    safety_stock INT NOT NULL DEFAULT 0,
    reorder_point DECIMAL(12,2) NOT NULL DEFAULT 0,
    nilai_eoq DECIMAL(12,2) NOT NULL DEFAULT 0,
    status_alert ENUM('Aman','Reorder','Kritis','Habis') NOT NULL DEFAULT 'Aman',
    FOREIGN KEY (id_kategori) REFERENCES kategori_material(id_kategori) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS stok_lokasi (
    id_stok_lokasi INT AUTO_INCREMENT PRIMARY KEY,
    id_material INT NOT NULL,
    id_rak INT NOT NULL,
    jumlah_stok INT NOT NULL DEFAULT 0,
    UNIQUE KEY uq_material_rak (id_material, id_rak),
    FOREIGN KEY (id_material) REFERENCES material(id_material) ON UPDATE CASCADE ON DELETE RESTRICT,
    FOREIGN KEY (id_rak) REFERENCES rak_gudang(id_rak) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

-- ===============================================================
-- 3. PENGADAAN: KELOMPOK, PR, PO, DAN REVISI PO
-- Satu kelompok memiliki banyak PR dan PO.
-- Satu PO hanya mencatat satu nama_supplier.
-- DETAIL_PO mengacu pada DETAIL_PR, bukan langsung ke PR.
-- ===============================================================
CREATE TABLE IF NOT EXISTS kelompok_pengadaan (
    id_kelompok INT AUTO_INCREMENT PRIMARY KEY,
    id_purchasing INT NOT NULL,
    kode_kelompok VARCHAR(40) NOT NULL UNIQUE,
    nama_kelompok VARCHAR(120) NOT NULL,
    tanggal_kelompok DATE NOT NULL,
    status_kelompok ENUM('Terbuka','Diproses','Selesai','Dibatalkan') NOT NULL DEFAULT 'Terbuka',
    keterangan_kelompok VARCHAR(255),
    FOREIGN KEY (id_purchasing) REFERENCES purchasing(id_user) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;
-- Validasi bisnis: purchasing lama dan baru harus berbeda (validasi di aplikasi).
CREATE TABLE IF NOT EXISTS histori_kelompok_pengadaan (
    id_histori_kelompok INT AUTO_INCREMENT PRIMARY KEY,
    id_kelompok INT NOT NULL,
    id_purchasing_lama INT NOT NULL,
    id_purchasing_baru INT NOT NULL,
    id_admin_pengubah INT NOT NULL,
    tanggal_perubahan DATETIME NOT NULL,
    alasan VARCHAR(255) NOT NULL,
    FOREIGN KEY (id_kelompok) REFERENCES kelompok_pengadaan(id_kelompok) ON UPDATE CASCADE ON DELETE RESTRICT,
    FOREIGN KEY (id_purchasing_lama) REFERENCES purchasing(id_user) ON UPDATE CASCADE ON DELETE RESTRICT,
    FOREIGN KEY (id_purchasing_baru) REFERENCES purchasing(id_user) ON UPDATE CASCADE ON DELETE RESTRICT,
    FOREIGN KEY (id_admin_pengubah) REFERENCES admin_gudang(id_user) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS purchase_request (
    id_pr INT AUTO_INCREMENT PRIMARY KEY,
    nomor_pr VARCHAR(40) NOT NULL UNIQUE,
    id_kelompok INT NULL,
    id_proyek INT NULL,
    id_staf INT NOT NULL,
    id_admin INT NULL,
    tanggal_pr DATE NOT NULL,
    tanggal_dibutuhkan DATE,
    urgensi ENUM('Normal','Tinggi','Kritis') NOT NULL DEFAULT 'Normal',
    status_pr ENUM('Draft','Menunggu Validasi','Disetujui','Ditolak','Diproses PO') NOT NULL DEFAULT 'Draft',
    catatan_pengajuan TEXT,
    catatan_validasi TEXT,
    tanggal_validasi DATETIME,
    FOREIGN KEY (id_kelompok) REFERENCES kelompok_pengadaan(id_kelompok) ON UPDATE CASCADE ON DELETE RESTRICT,
    FOREIGN KEY (id_proyek) REFERENCES proyek_kapal(id_proyek) ON UPDATE CASCADE ON DELETE RESTRICT,
    FOREIGN KEY (id_staf) REFERENCES staf_gudang(id_user) ON UPDATE CASCADE ON DELETE RESTRICT,
    FOREIGN KEY (id_admin) REFERENCES admin_gudang(id_user) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS detail_pr (
    id_detail_pr INT AUTO_INCREMENT PRIMARY KEY,
    id_pr INT NOT NULL,
    no_urut_item INT NOT NULL,
    id_material INT NOT NULL,
    jumlah_diminta INT NOT NULL,
    catatan_item VARCHAR(200),
    UNIQUE KEY uq_detail_pr_nomor (id_pr, no_urut_item),
    FOREIGN KEY (id_pr) REFERENCES purchase_request(id_pr) ON UPDATE CASCADE ON DELETE CASCADE,
    FOREIGN KEY (id_material) REFERENCES material(id_material) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS purchase_order (
    id_po INT AUTO_INCREMENT PRIMARY KEY,
    nomor_po VARCHAR(40) NOT NULL UNIQUE,
    id_kelompok INT NOT NULL,
    id_purchasing INT NOT NULL,
    nama_supplier VARCHAR(120) NOT NULL,
    tanggal_po DATE NOT NULL,
    estimasi_tiba DATE,
    total_harga DECIMAL(15,2) NOT NULL DEFAULT 0,
    status_po ENUM('Dikirim Supplier','Diterima Sebagian','Selesai','Dibatalkan','Revisi') NOT NULL DEFAULT 'Dikirim Supplier',
    FOREIGN KEY (id_kelompok) REFERENCES kelompok_pengadaan(id_kelompok) ON UPDATE CASCADE ON DELETE RESTRICT,
    FOREIGN KEY (id_purchasing) REFERENCES purchasing(id_user) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS detail_po (
    id_detail_po INT AUTO_INCREMENT PRIMARY KEY,
    id_po INT NOT NULL,
    no_urut_item INT NOT NULL,
    id_detail_pr INT NOT NULL,
    jumlah_dipesan INT NOT NULL,
    harga_satuan_po DECIMAL(15,2) NOT NULL,
    subtotal DECIMAL(15,2) NOT NULL,
    UNIQUE KEY uq_detail_po_nomor (id_po, no_urut_item),
    FOREIGN KEY (id_po) REFERENCES purchase_order(id_po) ON UPDATE CASCADE ON DELETE CASCADE,
    FOREIGN KEY (id_detail_pr) REFERENCES detail_pr(id_detail_pr) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS revisi_po (
    id_revisi_po INT AUTO_INCREMENT PRIMARY KEY,
    id_po INT NOT NULL,
    id_purchasing_pembuat INT NOT NULL,
    id_admin_penyetuju INT NULL,
    nomor_revisi VARCHAR(40) NOT NULL UNIQUE,
    tanggal_revisi DATE NOT NULL,
    alasan_revisi TEXT NOT NULL,
    status_revisi ENUM('Diajukan','Disetujui','Ditolak') NOT NULL DEFAULT 'Diajukan',
    FOREIGN KEY (id_po) REFERENCES purchase_order(id_po) ON UPDATE CASCADE ON DELETE CASCADE,
    FOREIGN KEY (id_purchasing_pembuat) REFERENCES purchasing(id_user) ON UPDATE CASCADE ON DELETE RESTRICT,
    FOREIGN KEY (id_admin_penyetuju) REFERENCES admin_gudang(id_user) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS detail_revisi_po (
    id_detail_revisi_po INT AUTO_INCREMENT PRIMARY KEY,
    id_revisi_po INT NOT NULL,
    id_detail_po INT NOT NULL,
    jumlah_lama INT NOT NULL,
    jumlah_baru INT NOT NULL,
    harga_lama DECIMAL(15,2) NOT NULL,
    harga_baru DECIMAL(15,2) NOT NULL,
    catatan_perubahan VARCHAR(255),
    FOREIGN KEY (id_revisi_po) REFERENCES revisi_po(id_revisi_po) ON UPDATE CASCADE ON DELETE CASCADE,
    FOREIGN KEY (id_detail_po) REFERENCES detail_po(id_detail_po) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

-- ===============================================================
-- 4. PENERIMAAN, ALOKASI RAK, BAP, DAN RETUR
-- Qty BAIK dan RUSAK dibuat sebagai dua baris DETAIL terpisah.
-- Barang rusak tidak menambah stok dan tidak mengurangi sisa PO.
-- ===============================================================
CREATE TABLE IF NOT EXISTS barang_masuk (
    id_masuk INT AUTO_INCREMENT PRIMARY KEY,
    id_staf INT NOT NULL,
    id_masuk_asal INT NULL,
    nomor_surat_jalan VARCHAR(60) NOT NULL,
    tanggal_masuk DATETIME NOT NULL,
    catatan_penerimaan TEXT,
    status_penerimaan ENUM('Draft','Diproses','Selesai','Bermasalah','Dibatalkan') NOT NULL DEFAULT 'Draft',
    FOREIGN KEY (id_staf) REFERENCES staf_gudang(id_user) ON UPDATE CASCADE ON DELETE RESTRICT,
    FOREIGN KEY (id_masuk_asal) REFERENCES barang_masuk(id_masuk) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS detail_barang_masuk (
    id_detail_masuk INT AUTO_INCREMENT PRIMARY KEY,
    id_masuk INT NOT NULL,
    id_detail_po INT NOT NULL,
    jenis_kondisi ENUM('BAIK','RUSAK') NOT NULL,
    jumlah_diterima INT NOT NULL,
    catatan_kondisi VARCHAR(255),
    UNIQUE KEY uq_masuk_po_kondisi (id_masuk, id_detail_po, jenis_kondisi),
    FOREIGN KEY (id_masuk) REFERENCES barang_masuk(id_masuk) ON UPDATE CASCADE ON DELETE CASCADE,
    FOREIGN KEY (id_detail_po) REFERENCES detail_po(id_detail_po) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS alokasi_barang_masuk (
    id_alokasi_masuk INT AUTO_INCREMENT PRIMARY KEY,
    id_detail_masuk INT NOT NULL,
    id_rak INT NOT NULL,
    jumlah_dialokasikan INT NOT NULL,
    FOREIGN KEY (id_detail_masuk) REFERENCES detail_barang_masuk(id_detail_masuk) ON UPDATE CASCADE ON DELETE CASCADE,
    FOREIGN KEY (id_rak) REFERENCES rak_gudang(id_rak) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS bap_penerimaan (
    id_bap INT AUTO_INCREMENT PRIMARY KEY,
    id_masuk INT NOT NULL,
    id_staf INT NOT NULL,
    id_admin_validasi INT NULL,
    nomor_bap VARCHAR(40) NOT NULL UNIQUE,
    tanggal_bap DATE NOT NULL,
    alasan TEXT NOT NULL,
    status_bap ENUM('Draft','Menunggu Validasi','Disahkan','Ditolak') NOT NULL DEFAULT 'Draft',
    tanggal_validasi DATETIME,
    FOREIGN KEY (id_masuk) REFERENCES barang_masuk(id_masuk) ON UPDATE CASCADE ON DELETE CASCADE,
    FOREIGN KEY (id_staf) REFERENCES staf_gudang(id_user) ON UPDATE CASCADE ON DELETE RESTRICT,
    FOREIGN KEY (id_admin_validasi) REFERENCES admin_gudang(id_user) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS detail_bap (
    id_detail_bap INT AUTO_INCREMENT PRIMARY KEY,
    id_bap INT NOT NULL,
    id_detail_masuk INT NOT NULL,
    jumlah_ditolak INT NOT NULL,
    alasan_detail VARCHAR(255) NOT NULL,
    status_tindak_lanjut ENUM('Menunggu','Retur','Penggantian','Selesai') NOT NULL DEFAULT 'Menunggu',
    FOREIGN KEY (id_bap) REFERENCES bap_penerimaan(id_bap) ON UPDATE CASCADE ON DELETE CASCADE,
    FOREIGN KEY (id_detail_masuk) REFERENCES detail_barang_masuk(id_detail_masuk) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS retur_supplier (
    id_retur INT AUTO_INCREMENT PRIMARY KEY,
    id_bap INT NOT NULL,
    tanggal_retur DATE NOT NULL,
    nomor_dokumen VARCHAR(50) NOT NULL UNIQUE,
    status_retur ENUM('Diajukan','Dikirim','Selesai') NOT NULL DEFAULT 'Diajukan',
    FOREIGN KEY (id_bap) REFERENCES bap_penerimaan(id_bap) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS detail_retur (
    id_detail_retur INT AUTO_INCREMENT PRIMARY KEY,
    id_retur INT NOT NULL,
    id_detail_bap INT NOT NULL,
    jumlah_diretur INT NOT NULL,
    FOREIGN KEY (id_retur) REFERENCES retur_supplier(id_retur) ON UPDATE CASCADE ON DELETE CASCADE,
    FOREIGN KEY (id_detail_bap) REFERENCES detail_bap(id_detail_bap) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

-- ===============================================================
-- 5. BARANG KELUAR, TRANSFER STOK, DAN STOCK OPNAME
-- ===============================================================
CREATE TABLE IF NOT EXISTS barang_keluar (
    id_keluar INT AUTO_INCREMENT PRIMARY KEY,
    id_staf INT NOT NULL,
    id_proyek INT NOT NULL,
    id_admin_penyetuju INT NULL,
    nomor_bon_keluar VARCHAR(40) NOT NULL UNIQUE,
    tanggal_pengajuan DATETIME NOT NULL,
    tanggal_persetujuan DATETIME,
    tanggal_serah_terima DATETIME,
    status_persetujuan ENUM('Menunggu','Disetujui','Ditolak') NOT NULL DEFAULT 'Menunggu',
    status_pengambilan ENUM('Belum Diambil','Sudah Diserahkan') NOT NULL DEFAULT 'Belum Diambil',
    keperluan_bengkel VARCHAR(200) NOT NULL,
    FOREIGN KEY (id_staf) REFERENCES staf_gudang(id_user) ON UPDATE CASCADE ON DELETE RESTRICT,
    FOREIGN KEY (id_proyek) REFERENCES proyek_kapal(id_proyek) ON UPDATE CASCADE ON DELETE RESTRICT,
    FOREIGN KEY (id_admin_penyetuju) REFERENCES admin_gudang(id_user) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS detail_barang_keluar (
    id_detail_keluar INT AUTO_INCREMENT PRIMARY KEY,
    id_keluar INT NOT NULL,
    id_material INT NOT NULL,
    id_rak INT NOT NULL,
    jumlah_keluar INT NOT NULL,
    FOREIGN KEY (id_keluar) REFERENCES barang_keluar(id_keluar) ON UPDATE CASCADE ON DELETE CASCADE,
    FOREIGN KEY (id_material) REFERENCES material(id_material) ON UPDATE CASCADE ON DELETE RESTRICT,
    FOREIGN KEY (id_rak) REFERENCES rak_gudang(id_rak) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS transfer_stok (
    id_transfer INT AUTO_INCREMENT PRIMARY KEY,
    id_staf INT NOT NULL,
    id_admin_penyetuju INT NULL,
    nomor_transfer VARCHAR(40) NOT NULL UNIQUE,
    tanggal_pengajuan DATETIME NOT NULL,
    tanggal_persetujuan DATETIME,
    tanggal_transfer DATETIME,
    status_transfer ENUM('Menunggu','Disetujui','Selesai','Ditolak') NOT NULL DEFAULT 'Menunggu',
    keterangan VARCHAR(255),
    FOREIGN KEY (id_staf) REFERENCES staf_gudang(id_user) ON UPDATE CASCADE ON DELETE RESTRICT,
    FOREIGN KEY (id_admin_penyetuju) REFERENCES admin_gudang(id_user) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;
-- Validasi bisnis: rak asal harus berbeda dari rak tujuan (validasi di aplikasi).
CREATE TABLE IF NOT EXISTS detail_transfer_stok (
    id_detail_transfer INT AUTO_INCREMENT PRIMARY KEY,
    id_transfer INT NOT NULL,
    id_material INT NOT NULL,
    id_rak_asal INT NOT NULL,
    id_rak_tujuan INT NOT NULL,
    jumlah_transfer INT NOT NULL,
    FOREIGN KEY (id_transfer) REFERENCES transfer_stok(id_transfer) ON UPDATE CASCADE ON DELETE CASCADE,
    FOREIGN KEY (id_material) REFERENCES material(id_material) ON UPDATE CASCADE ON DELETE RESTRICT,
    FOREIGN KEY (id_rak_asal) REFERENCES rak_gudang(id_rak) ON UPDATE CASCADE ON DELETE RESTRICT,
    FOREIGN KEY (id_rak_tujuan) REFERENCES rak_gudang(id_rak) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS stock_opname (
    id_opname INT AUTO_INCREMENT PRIMARY KEY,
    id_staf_pelaksana INT NOT NULL,
    id_admin_validasi INT NULL,
    nomor_ba_opname VARCHAR(40) NOT NULL UNIQUE,
    tanggal_opname DATE NOT NULL,
    tanggal_validasi DATETIME,
    catatan_validasi TEXT,
    status_validasi ENUM('Menunggu Validasi','Disetujui','Ditolak') NOT NULL DEFAULT 'Menunggu Validasi',
    FOREIGN KEY (id_staf_pelaksana) REFERENCES staf_gudang(id_user) ON UPDATE CASCADE ON DELETE RESTRICT,
    FOREIGN KEY (id_admin_validasi) REFERENCES admin_gudang(id_user) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS detail_opname (
    id_detail_opname INT AUTO_INCREMENT PRIMARY KEY,
    id_opname INT NOT NULL,
    id_stok_lokasi INT NOT NULL,
    stok_sistem_saat_hitung INT NOT NULL,
    stok_fisik INT NOT NULL,
    selisih_stok INT NOT NULL,
    keterangan_selisih VARCHAR(255),
    UNIQUE KEY uq_opname_lokasi (id_opname, id_stok_lokasi),
    FOREIGN KEY (id_opname) REFERENCES stock_opname(id_opname) ON UPDATE CASCADE ON DELETE CASCADE,
    FOREIGN KEY (id_stok_lokasi) REFERENCES stok_lokasi(id_stok_lokasi) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

-- ===============================================================
-- 6. HISTORI STOK
-- Tepat satu FK sumber harus diisi pada setiap baris histori (validasi di aplikasi).
-- ===============================================================
CREATE TABLE IF NOT EXISTS histori_stok (
    id_histori INT AUTO_INCREMENT PRIMARY KEY,
    id_stok_lokasi INT NOT NULL,
    id_material INT NOT NULL,
    id_user INT NOT NULL,
    jenis_transaksi ENUM('MASUK','KELUAR','TRANSFER_MASUK','TRANSFER_KELUAR','OPNAME') NOT NULL,
    tanggal_pergerakan DATETIME NOT NULL,
    stok_sebelum INT NOT NULL,
    jumlah_perubahan INT NOT NULL,
    stok_sesudah INT NOT NULL,
    id_alokasi_masuk INT NULL,
    id_detail_keluar INT NULL,
    id_detail_transfer INT NULL,
    id_detail_opname INT NULL,
    keterangan VARCHAR(255),
    FOREIGN KEY (id_stok_lokasi) REFERENCES stok_lokasi(id_stok_lokasi) ON UPDATE CASCADE ON DELETE RESTRICT,
    FOREIGN KEY (id_material) REFERENCES material(id_material) ON UPDATE CASCADE ON DELETE RESTRICT,
    FOREIGN KEY (id_user) REFERENCES user(id_user) ON UPDATE CASCADE ON DELETE RESTRICT,
    FOREIGN KEY (id_alokasi_masuk) REFERENCES alokasi_barang_masuk(id_alokasi_masuk) ON UPDATE CASCADE ON DELETE RESTRICT,
    FOREIGN KEY (id_detail_keluar) REFERENCES detail_barang_keluar(id_detail_keluar) ON UPDATE CASCADE ON DELETE RESTRICT,
    FOREIGN KEY (id_detail_transfer) REFERENCES detail_transfer_stok(id_detail_transfer) ON UPDATE CASCADE ON DELETE RESTRICT,
    FOREIGN KEY (id_detail_opname) REFERENCES detail_opname(id_detail_opname) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

-- ===============================================================
-- 7. DATA CONTOH LENGKAP - MAKSIMAL 30 BARIS PER TABEL
-- Semua tabel diisi. Data simulasi untuk latihan Designer phpMyAdmin.
-- Setiap relasi menggunakan FK. Baris detail memakai CASCADE pada header induk;
-- master dan histori/audit memakai RESTRICT agar data penting tidak hilang.
-- ===============================================================
INSERT INTO user (id_user,username,password,nama_lengkap,no_hp,role,status_aktif) VALUES
(1,'admin01','$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi','Budi Santoso','081234567801','ADMIN_GUDANG',1),
(2,'staf01','$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi','Andi Pratama','081234567802','STAF_GUDANG',1),
(3,'purchasing01','$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi','Rina Amelia','081234567803','PURCHASING',1),
(4,'purchasing02','$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi','Dimas Saputra','081234567804','PURCHASING',1),
(5,'staf02','$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi','Fajar Nugraha','081234567805','STAF_GUDANG',1);

INSERT INTO admin_gudang (id_user,kode_kepala_gudang,area_tanggung_jawab) VALUES
(1,'ADM-001','Seluruh Gudang');

INSERT INTO staf_gudang (id_user,no_reg_storekeeper) VALUES
(2,'STF-001'),
(5,'STF-002');

INSERT INTO purchasing (id_user,spesialisasi_vendor) VALUES
(3,'Material Mekanik'),
(4,'Material Elektrikal');

INSERT INTO kategori_material (id_kategori,nama_kategori,deskripsi) VALUES
(1,'Baja dan Plat','Material baja dan pelat kapal'),
(2,'Pipa dan Fitting','Pipa dan sambungan'),
(3,'Mekanik','Komponen mesin'),
(4,'Elektrikal','Komponen listrik'),
(5,'Keselamatan','Perlengkapan keselamatan');

INSERT INTO rak_gudang (id_rak,kode_rak,zona_gudang,kapasitas_rak) VALUES
(1,'RAK-A01','Zona A',1000),
(2,'RAK-A02','Zona A',1000),
(3,'RAK-B01','Zona B',500),
(4,'RAK-B02','Zona B',500),
(5,'RAK-C01','Zona C',500);

INSERT INTO proyek_kapal (id_proyek,kode_proyek,nama_kapal,jenis_kapal,jenis_pekerjaan,status_proyek) VALUES
(1,'PRJ-001','KM Orela Nusantara','AHTS','Shipbuilding','Berjalan'),
(2,'PRJ-002','KM Samudra Jaya','OSV','Ship Repair','Berjalan'),
(3,'PRJ-003','KM Bahari Utama','Crewboat','Shipbuilding','Berjalan');

INSERT INTO material (id_material,id_kategori,kode_sku,nama_material,satuan,stok_aktual,stok_minimum,stok_maksimum,harga_satuan,pemakaian_rata_harian,lead_time_hari,biaya_pesan,biaya_simpan,safety_stock,reorder_point,nilai_eoq,status_alert) VALUES
(1,1,'MAT-001','Plat Baja AH36 6mm','lembar',98,10,300,1250000,3.33,10,25000,187500.0,10,43.3,18.0,'Aman'),
(2,1,'MAT-002','Plat Baja AH36 10mm','lembar',77,10,240,1850000,2.67,10,25000,277500.0,10,36.7,13.25,'Aman'),
(3,2,'MAT-003','Pipa Seamless 2 inch','batang',58,10,180,450000,2.0,10,25000,67500.0,10,30.0,23.25,'Aman'),
(4,2,'MAT-004','Pipa Seamless 4 inch','batang',18,10,120,780000,1.33,10,25000,117000.0,10,23.3,14.4,'Reorder'),
(5,2,'MAT-005','Elbow 90 Derajat 2 inch','pcs',23,10,150,85000,1.67,10,25000,12750.0,10,26.7,48.89,'Reorder'),
(6,2,'MAT-006','Flange 4 inch','pcs',35,10,105,175000,1.17,10,25000,26250.0,10,21.7,28.52,'Aman'),
(7,3,'MAT-007','Baut Hex M16','pcs',300,10,900,3500,10.0,10,25000,525.0,10,110.0,589.59,'Aman'),
(8,3,'MAT-008','Mur Hex M16','pcs',250,10,750,1800,8.33,10,25000,270.0,10,93.3,750.36,'Aman'),
(9,3,'MAT-009','Bearing 6205','pcs',30,10,90,95000,1.0,10,25000,14250.0,10,20.0,35.79,'Aman'),
(10,3,'MAT-010','V-Belt B-68','pcs',20,10,60,125000,0.67,10,25000,18750.0,10,16.7,25.54,'Aman'),
(11,4,'MAT-011','Kabel NYY 3x2.5','meter',400,10,1200,28000,13.33,10,25000,4200.0,10,143.3,240.67,'Aman'),
(12,4,'MAT-012','MCB 3 Phase 32A','pcs',15,10,45,175000,0.5,10,25000,26250.0,10,15.0,18.64,'Reorder'),
(13,4,'MAT-013','Lampu Navigasi LED','pcs',12,10,36,225000,0.4,10,25000,33750.0,10,14.0,14.71,'Reorder'),
(14,5,'MAT-014','Sarung Tangan Safety','pasang',80,10,240,18000,2.67,10,25000,2700.0,10,36.7,134.34,'Aman'),
(15,5,'MAT-015','Helm Safety','pcs',40,10,120,95000,1.33,10,25000,14250.0,10,23.3,41.27,'Aman'),
(16,3,'MAT-016','Pompa Bilga 2 inch','unit',8,5,100,1250000,2,10,25000,187500.0,5,25,13.95,'Reorder'),
(17,3,'MAT-017','Mechanical Seal Pump','pcs',8,5,100,1850000,2,10,25000,277500.0,5,25,11.47,'Reorder'),
(18,3,'MAT-018','Impeller Bronze','pcs',8,5,100,450000,2,10,25000,67500.0,5,25,23.25,'Reorder'),
(19,3,'MAT-019','Pressure Gauge 0-10 Bar','pcs',8,5,100,780000,2,10,25000,117000.0,5,25,17.66,'Reorder'),
(20,3,'MAT-020','Thermometer Industrial','pcs',10,5,100,85000,2,10,25000,12750.0,5,25,53.5,'Reorder'),
(21,4,'MAT-021','Kabel NYAF 1.5','meter',0,5,100,175000,2,10,25000,26250.0,5,25,37.29,'Habis'),
(22,4,'MAT-022','Contactor 3P 25A','pcs',0,5,100,3500,2,10,25000,525.0,5,25,263.67,'Habis'),
(23,4,'MAT-023','Emergency Light','pcs',0,5,100,1800,2,10,25000,270.0,5,25,367.68,'Habis'),
(24,5,'MAT-024','Life Jacket','pcs',0,5,100,95000,2,10,25000,14250.0,5,25,50.61,'Habis'),
(25,5,'MAT-025','Safety Harness','pcs',0,5,100,125000,2,10,25000,18750.0,5,25,44.12,'Habis'),
(26,1,'MAT-026','Plat Aluminium 5mm','lembar',0,5,100,28000,2,10,25000,4200.0,5,25,93.22,'Habis'),
(27,2,'MAT-027','Pipa Galvanis 1 inch','batang',0,5,100,175000,2,10,25000,26250.0,5,25,37.29,'Habis');

INSERT INTO stok_lokasi (id_stok_lokasi,id_material,id_rak,jumlah_stok) VALUES
(1,1,1,46),
(2,2,1,35),
(3,3,1,26),
(4,1,2,52),
(5,2,2,42),
(6,3,2,32),
(7,4,1,18),
(8,5,1,23),
(9,6,1,35),
(10,7,3,300),
(11,8,1,250),
(12,9,1,30),
(13,10,1,20),
(14,11,2,400),
(15,12,1,15),
(16,13,1,12),
(17,14,1,80),
(18,15,1,40),
(19,16,1,8),
(20,17,1,8),
(21,18,1,8),
(22,19,1,8),
(23,20,1,10),
(24,21,1,0),
(25,22,1,0),
(26,23,1,0),
(27,24,1,0),
(28,25,1,0),
(29,26,1,0),
(30,27,1,0);

INSERT INTO kelompok_pengadaan (id_kelompok,id_purchasing,kode_kelompok,nama_kelompok,tanggal_kelompok,status_kelompok,keterangan_kelompok) VALUES
(1,4,'KLP-001','Kelompok Pengadaan 1','2026-12-11','Diproses','Pengadaan material gudang'),
(2,3,'KLP-002','Kelompok Pengadaan 2','2026-12-12','Diproses','Pengadaan material gudang'),
(3,3,'KLP-003','Kelompok Pengadaan 3','2026-12-13','Diproses','Pengadaan material gudang'),
(4,4,'KLP-004','Kelompok Pengadaan 4','2026-12-14','Diproses','Pengadaan material gudang');

INSERT INTO histori_kelompok_pengadaan (id_histori_kelompok,id_kelompok,id_purchasing_lama,id_purchasing_baru,id_admin_pengubah,tanggal_perubahan,alasan) VALUES
(1,1,3,4,1,'2026-12-10 09:00:00','Penyesuaian pembagian beban pengadaan'),
(2,2,4,3,1,'2026-12-11 10:00:00','Penyesuaian spesialisasi material');

INSERT INTO purchase_request (id_pr,nomor_pr,id_kelompok,id_proyek,id_staf,id_admin,tanggal_pr,tanggal_dibutuhkan,urgensi,status_pr,catatan_pengajuan,catatan_validasi,tanggal_validasi) VALUES
(1,'PR-2026-001',1,1,2,1,'2026-12-11','2026-12-22','Normal','Disetujui','Stok material kosong','Disetujui Admin','2026-12-11 10:00:00'),
(2,'PR-2026-002',1,2,5,1,'2026-12-12','2026-12-23','Normal','Disetujui','Stok material kosong','Disetujui Admin','2026-12-12 10:00:00'),
(3,'PR-2026-003',1,1,2,1,'2026-12-13','2026-12-24','Normal','Disetujui','Stok material kosong','Disetujui Admin','2026-12-13 10:00:00'),
(4,'PR-2026-004',2,2,5,1,'2026-12-14','2026-12-25','Kritis','Disetujui','Stok material kosong','Disetujui Admin','2026-12-14 10:00:00'),
(5,'PR-2026-005',2,1,2,1,'2026-12-15','2026-12-25','Normal','Disetujui','Stok material kosong','Disetujui Admin','2026-12-15 10:00:00'),
(6,'PR-2026-006',2,2,5,1,'2026-12-16','2027-01-07','Normal','Disetujui','Stok material kosong','Disetujui Admin','2026-12-16 10:00:00'),
(7,'PR-2026-007',3,1,2,1,'2026-12-17','2027-01-08','Normal','Disetujui','Stok material kosong','Disetujui Admin','2026-12-17 10:00:00'),
(8,'PR-2026-008',3,2,5,1,'2026-12-18','2027-01-09','Kritis','Disetujui','Stok material kosong','Disetujui Admin','2026-12-18 10:00:00'),
(9,'PR-2026-009',3,1,2,1,'2026-12-19','2027-01-10','Normal','Disetujui','Stok material kosong','Disetujui Admin','2026-12-19 10:00:00'),
(10,'PR-2026-010',4,2,5,1,'2026-12-20','2027-01-11','Normal','Disetujui','Stok material kosong','Disetujui Admin','2026-12-20 10:00:00'),
(11,'PR-2026-011',4,1,2,1,'2026-12-21','2027-01-12','Normal','Disetujui','Stok material kosong','Disetujui Admin','2026-12-21 10:00:00'),
(12,'PR-2026-012',4,2,5,1,'2026-12-22','2027-01-13','Kritis','Disetujui','Stok material kosong','Disetujui Admin','2026-12-22 10:00:00');

INSERT INTO detail_pr (id_detail_pr,id_pr,no_urut_item,id_material,jumlah_diminta,catatan_item) VALUES
(1,1,1,16,30,'Jumlah disesuaikan melalui revisi kebutuhan yang disetujui'),
(2,2,1,17,30,'Pengadaan karena stok habis'),
(3,3,1,18,35,'Pengadaan karena stok habis'),
(4,4,1,19,20,'Pengadaan karena stok habis'),
(5,5,1,20,25,'Pengadaan karena stok habis'),
(6,6,1,21,30,'Pengadaan karena stok habis'),
(7,7,1,22,35,'Pengadaan karena stok habis'),
(8,8,1,23,20,'Pengadaan karena stok habis'),
(9,9,1,24,25,'Pengadaan karena stok habis'),
(10,10,1,25,30,'Pengadaan karena stok habis'),
(11,11,1,26,35,'Pengadaan karena stok habis'),
(12,12,1,27,20,'Pengadaan karena stok habis');

INSERT INTO purchase_order (id_po,nomor_po,id_kelompok,id_purchasing,nama_supplier,tanggal_po,estimasi_tiba,total_harga,status_po) VALUES
(1,'PO-2026-001',1,4,'PT Baja Sentosa','2026-12-13','2026-12-21',38250000,'Diterima Sebagian'),
(2,'PO-2026-002',1,4,'CV Teknik Maritim','2026-12-14','2026-12-22',55500000,'Diterima Sebagian'),
(3,'PO-2026-003',1,4,'PT Samudra Komponen','2026-12-15','2026-12-23',15750000,'Diterima Sebagian'),
(4,'PO-2026-004',2,3,'CV Sumber Elektrik','2026-12-16','2026-12-24',15600000,'Diterima Sebagian'),
(5,'PO-2026-005',2,3,'PT Bahari Safety','2026-12-17','2027-01-06',2125000,'Diterima Sebagian'),
(6,'PO-2026-006',2,3,'PT Baja Sentosa','2026-12-18','2027-01-07',5250000,'Dikirim Supplier'),
(7,'PO-2026-007',3,3,'CV Teknik Maritim','2026-12-19','2027-01-08',122500,'Dikirim Supplier'),
(8,'PO-2026-008',3,3,'PT Samudra Komponen','2026-12-20','2027-01-09',36000,'Dikirim Supplier'),
(9,'PO-2026-009',3,3,'CV Sumber Elektrik','2026-12-21','2027-01-10',2375000,'Dikirim Supplier'),
(10,'PO-2026-010',4,4,'PT Bahari Safety','2026-12-22','2027-01-11',3750000,'Dikirim Supplier'),
(11,'PO-2026-011',4,4,'PT Baja Sentosa','2026-12-23','2027-01-12',980000,'Dikirim Supplier'),
(12,'PO-2026-012',4,4,'CV Teknik Maritim','2026-12-24','2027-01-13',3500000,'Dikirim Supplier');

INSERT INTO detail_po (id_detail_po,id_po,no_urut_item,id_detail_pr,jumlah_dipesan,harga_satuan_po,subtotal) VALUES

(1,1,1,1,30,1275000,38250000),
(2,2,1,2,30,1850000,55500000),
(3,3,1,3,35,450000,15750000),
(4,4,1,4,20,780000,15600000),
(5,5,1,5,25,85000,2125000),
(6,6,1,6,30,175000,5250000),
(7,7,1,7,35,3500,122500),
(8,8,1,8,20,1800,36000),
(9,9,1,9,25,95000,2375000),
(10,10,1,10,30,125000,3750000),
(11,11,1,11,35,28000,980000),
(12,12,1,12,20,175000,3500000)
;

INSERT INTO revisi_po (id_revisi_po,id_po,id_purchasing_pembuat,id_admin_penyetuju,nomor_revisi,tanggal_revisi,alasan_revisi,status_revisi) VALUES
(1,1,4,1,'REV-PO-001','2026-12-20','Perubahan jumlah sesuai kebutuhan aktual','Disetujui'),
(2,2,4,NULL,'REV-PO-002','2026-12-21','Penyesuaian jadwal pengiriman','Diajukan'),
(3,3,4,1,'REV-PO-003','2026-12-22','Perubahan harga dari supplier','Ditolak');

INSERT INTO detail_revisi_po (id_detail_revisi_po,id_revisi_po,id_detail_po,jumlah_lama,jumlah_baru,harga_lama,harga_baru,catatan_perubahan) VALUES

(1,1,1,25,30,1250000,1275000,'Revisi disetujui, jumlah dan harga PO aktif diperbarui'),
(2,2,2,30,30,1850000,1850000,'Jadwal pengiriman berubah'),
(3,3,3,35,30,450000,500000,'Harga baru ditolak')
;

INSERT INTO barang_masuk (id_masuk,id_staf,id_masuk_asal,nomor_surat_jalan,tanggal_masuk,catatan_penerimaan,status_penerimaan) VALUES
(1,2,NULL,'SJ-2026-001','2026-12-21 09:00:00','Penerimaan parsial dari supplier','Selesai'),
(2,2,NULL,'SJ-2026-002','2026-12-22 09:00:00','Penerimaan parsial dari supplier','Selesai'),
(3,2,NULL,'SJ-2026-003','2026-12-23 09:00:00','Penerimaan parsial dari supplier','Selesai'),
(4,2,NULL,'SJ-2026-004','2026-12-24 09:00:00','Penerimaan parsial dari supplier','Selesai'),
(5,2,NULL,'SJ-2026-005','2026-12-25 09:00:00','Penerimaan parsial dari supplier','Selesai'),
(6,5,5,'SJ-RET-001','2026-12-28 09:00:00','Penerimaan penggantian barang rusak','Selesai');

INSERT INTO detail_barang_masuk (id_detail_masuk,id_masuk,id_detail_po,jenis_kondisi,jumlah_diterima,catatan_kondisi) VALUES
(1,1,1,'BAIK',8,'Barang kondisi baik'),
(2,1,1,'RUSAK',2,'Kemasan/komponen rusak'),
(3,2,2,'BAIK',8,'Barang kondisi baik'),
(4,2,2,'RUSAK',2,'Kemasan/komponen rusak'),
(5,3,3,'BAIK',8,'Barang kondisi baik'),
(6,3,3,'RUSAK',2,'Kemasan/komponen rusak'),
(7,4,4,'BAIK',8,'Barang kondisi baik'),
(8,4,4,'RUSAK',2,'Kemasan/komponen rusak'),
(9,5,5,'BAIK',8,'Barang kondisi baik'),
(10,5,5,'RUSAK',2,'Kemasan/komponen rusak'),
(11,6,5,'BAIK',2,'Barang pengganti material 20');

INSERT INTO alokasi_barang_masuk (id_alokasi_masuk,id_detail_masuk,id_rak,jumlah_dialokasikan) VALUES

(1,1,1,5),
(2,1,1,3),
(3,3,1,8),
(4,5,1,8),
(5,7,1,8),
(6,9,1,8),
(7,11,1,2)
;

-- Saldo akhir per lokasi setelah seluruh transaksi contoh.
UPDATE stok_lokasi SET jumlah_stok = 46 WHERE id_stok_lokasi = 1;
UPDATE stok_lokasi SET jumlah_stok = 35 WHERE id_stok_lokasi = 2;
UPDATE stok_lokasi SET jumlah_stok = 26 WHERE id_stok_lokasi = 3;
UPDATE stok_lokasi SET jumlah_stok = 52 WHERE id_stok_lokasi = 4;
UPDATE stok_lokasi SET jumlah_stok = 42 WHERE id_stok_lokasi = 5;
UPDATE stok_lokasi SET jumlah_stok = 32 WHERE id_stok_lokasi = 6;
UPDATE stok_lokasi SET jumlah_stok = 18 WHERE id_stok_lokasi = 7;
UPDATE stok_lokasi SET jumlah_stok = 23 WHERE id_stok_lokasi = 8;
UPDATE stok_lokasi SET jumlah_stok = 17 WHERE id_stok_lokasi = 9;
UPDATE stok_lokasi SET jumlah_stok = 150 WHERE id_stok_lokasi = 10;
UPDATE stok_lokasi SET jumlah_stok = 125 WHERE id_stok_lokasi = 11;
UPDATE stok_lokasi SET jumlah_stok = 15 WHERE id_stok_lokasi = 12;
UPDATE stok_lokasi SET jumlah_stok = 10 WHERE id_stok_lokasi = 13;
UPDATE stok_lokasi SET jumlah_stok = 200 WHERE id_stok_lokasi = 14;
UPDATE stok_lokasi SET jumlah_stok = 7 WHERE id_stok_lokasi = 15;
UPDATE stok_lokasi SET jumlah_stok = 6 WHERE id_stok_lokasi = 16;
UPDATE stok_lokasi SET jumlah_stok = 40 WHERE id_stok_lokasi = 17;
UPDATE stok_lokasi SET jumlah_stok = 20 WHERE id_stok_lokasi = 18;
UPDATE stok_lokasi SET jumlah_stok = 8 WHERE id_stok_lokasi = 19;
UPDATE stok_lokasi SET jumlah_stok = 8 WHERE id_stok_lokasi = 20;
UPDATE stok_lokasi SET jumlah_stok = 8 WHERE id_stok_lokasi = 21;
UPDATE stok_lokasi SET jumlah_stok = 8 WHERE id_stok_lokasi = 22;
UPDATE stok_lokasi SET jumlah_stok = 10 WHERE id_stok_lokasi = 23;
UPDATE material SET stok_aktual = (SELECT COALESCE(SUM(sl.jumlah_stok),0) FROM stok_lokasi sl WHERE sl.id_material = material.id_material);
UPDATE material m SET status_alert = CASE WHEN m.stok_aktual = 0 THEN 'Habis' WHEN m.stok_aktual <= m.stok_minimum THEN 'Kritis' WHEN m.stok_aktual <= m.reorder_point THEN 'Reorder' ELSE 'Aman' END;

INSERT INTO bap_penerimaan (id_bap,id_masuk,id_staf,id_admin_validasi,nomor_bap,tanggal_bap,alasan,status_bap,tanggal_validasi) VALUES
(1,1,2,1,'BAP-2026-001','2026-12-21','Ditemukan barang rusak saat pemeriksaan','Disahkan','2026-12-21 14:00:00'),
(2,2,2,1,'BAP-2026-002','2026-12-22','Ditemukan barang rusak saat pemeriksaan','Disahkan','2026-12-22 14:00:00'),
(3,3,2,1,'BAP-2026-003','2026-12-23','Ditemukan barang rusak saat pemeriksaan','Disahkan','2026-12-23 14:00:00'),
(4,4,2,1,'BAP-2026-004','2026-12-24','Ditemukan barang rusak saat pemeriksaan','Disahkan','2026-12-24 14:00:00'),
(5,5,2,1,'BAP-2026-005','2026-12-25','Ditemukan barang rusak saat pemeriksaan','Disahkan','2026-12-25 14:00:00');

INSERT INTO detail_bap (id_detail_bap,id_bap,id_detail_masuk,jumlah_ditolak,alasan_detail,status_tindak_lanjut) VALUES
(1,1,2,2,'Barang rusak dan tidak layak pakai','Retur'),
(2,2,4,2,'Barang rusak dan tidak layak pakai','Retur'),
(3,3,6,2,'Barang rusak dan tidak layak pakai','Retur'),
(4,4,8,2,'Barang rusak dan tidak layak pakai','Retur'),
(5,5,10,2,'Barang rusak dan tidak layak pakai','Selesai');

INSERT INTO retur_supplier (id_retur,id_bap,tanggal_retur,nomor_dokumen,status_retur) VALUES
(1,1,'2026-12-26','RET-2026-001','Selesai'),
(2,2,'2026-12-27','RET-2026-002','Selesai'),
(3,3,'2026-12-28','RET-2026-003','Selesai'),
(4,4,'2026-12-29','RET-2026-004','Selesai'),
(5,5,'2026-12-30','RET-2026-005','Selesai');

INSERT INTO detail_retur (id_detail_retur,id_retur,id_detail_bap,jumlah_diretur) VALUES
(1,1,1,2),
(2,2,2,2),
(3,3,3,2),
(4,4,4,2),
(5,5,5,2);

INSERT INTO barang_keluar (id_keluar,id_staf,id_proyek,id_admin_penyetuju,nomor_bon_keluar,tanggal_pengajuan,tanggal_persetujuan,tanggal_serah_terima,status_persetujuan,status_pengambilan,keperluan_bengkel) VALUES
(1,2,1,1,'BK-2026-001','2026-12-26 08:00:00','2026-12-26 09:00:00','2026-12-26 11:00:00','Disetujui','Sudah Diserahkan','Perbaikan dan pemeliharaan kapal'),
(2,5,2,1,'BK-2026-002','2026-12-27 08:00:00','2026-12-27 09:00:00','2026-12-27 11:00:00','Disetujui','Sudah Diserahkan','Perbaikan dan pemeliharaan kapal'),
(3,2,1,1,'BK-2026-003','2026-12-28 08:00:00','2026-12-28 09:00:00','2026-12-28 11:00:00','Disetujui','Sudah Diserahkan','Perbaikan dan pemeliharaan kapal'),
(4,5,2,1,'BK-2026-004','2026-12-29 08:00:00','2026-12-29 09:00:00','2026-12-29 11:00:00','Disetujui','Sudah Diserahkan','Perbaikan dan pemeliharaan kapal'),
(5,2,1,1,'BK-2026-005','2026-12-30 08:00:00','2026-12-30 09:00:00','2026-12-30 11:00:00','Disetujui','Sudah Diserahkan','Perbaikan dan pemeliharaan kapal');

INSERT INTO detail_barang_keluar (id_detail_keluar,id_keluar,id_material,id_rak,jumlah_keluar) VALUES

(1,1,1,1,2),
(2,2,2,1,2),
(3,3,3,1,2),
(4,4,4,1,2),
(5,5,5,1,2)
;

INSERT INTO transfer_stok (id_transfer,id_staf,id_admin_penyetuju,nomor_transfer,tanggal_pengajuan,tanggal_persetujuan,tanggal_transfer,status_transfer,keterangan) VALUES
(1,2,1,'TRF-2026-001','2026-12-27 08:00:00','2026-12-27 09:00:00','2026-12-27 10:00:00','Selesai','Pemindahan antar rak'),
(2,2,1,'TRF-2026-002','2026-12-28 08:00:00','2026-12-28 09:00:00','2026-12-28 10:00:00','Selesai','Pemindahan antar rak'),
(3,2,1,'TRF-2026-003','2026-12-29 08:00:00','2026-12-29 09:00:00','2026-12-29 10:00:00','Selesai','Pemindahan antar rak');

INSERT INTO detail_transfer_stok (id_detail_transfer,id_transfer,id_material,id_rak_asal,id_rak_tujuan,jumlah_transfer) VALUES
(1,1,1,1,2,2),(2,2,2,1,2,2),(3,3,3,1,2,2);

INSERT INTO stock_opname (id_opname,id_staf_pelaksana,id_admin_validasi,nomor_ba_opname,tanggal_opname,tanggal_validasi,catatan_validasi,status_validasi) VALUES
(1,2,1,'OPN-2026-001','2026-12-27','2026-12-28 10:00:00','Hasil hitung sesuai','Disetujui'),
(2,5,1,'OPN-2026-002','2026-12-28','2026-12-29 10:00:00','Selisih kurang satu unit','Disetujui'),
(3,2,NULL,'OPN-2026-003','2026-12-29',NULL,'Menunggu pemeriksaan Admin','Menunggu Validasi');

INSERT INTO detail_opname (id_detail_opname,id_opname,id_stok_lokasi,stok_sistem_saat_hitung,stok_fisik,selisih_stok,keterangan_selisih) VALUES

(1,1,1,46,46,0,'Sesuai'),
(2,2,2,36,35,-1,'Satu unit tidak ditemukan'),
(3,3,3,26,26,0,'Menunggu validasi')
;

INSERT INTO histori_stok (id_histori,id_stok_lokasi,id_material,id_user,jenis_transaksi,tanggal_pergerakan,stok_sebelum,jumlah_perubahan,stok_sesudah,id_alokasi_masuk,id_detail_keluar,id_detail_transfer,id_detail_opname,keterangan) VALUES

(1,19,16,2,'MASUK','2026-12-22 09:30:00',0,5,5,1,NULL,NULL,NULL,'Penerimaan baik material 16 ke rak 1'),
(2,19,16,2,'MASUK','2026-12-22 09:35:00',5,3,8,2,NULL,NULL,NULL,'Penerimaan baik material 16 ke rak 1'),
(3,20,17,2,'MASUK','2026-12-23 09:30:00',0,8,8,3,NULL,NULL,NULL,'Penerimaan baik material 17'),
(4,21,18,2,'MASUK','2026-12-24 09:30:00',0,8,8,4,NULL,NULL,NULL,'Penerimaan baik material 18'),
(5,22,19,2,'MASUK','2026-12-25 09:30:00',0,8,8,5,NULL,NULL,NULL,'Penerimaan baik material 19'),
(6,23,20,2,'MASUK','2026-12-26 09:30:00',0,8,8,6,NULL,NULL,NULL,'Penerimaan baik material 20'),
(7,23,20,2,'MASUK','2026-12-28 09:30:00',8,2,10,7,NULL,NULL,NULL,'Penerimaan pengganti material 20'),
(8,1,1,2,'KELUAR','2026-12-26 11:00:00',50,-2,48,NULL,1,NULL,NULL,'Serah terima bon keluar'),
(9,2,2,2,'KELUAR','2026-12-27 11:00:00',40,-2,38,NULL,2,NULL,NULL,'Serah terima bon keluar'),
(10,3,3,2,'KELUAR','2026-12-28 11:00:00',30,-2,28,NULL,3,NULL,NULL,'Serah terima bon keluar'),
(11,7,4,2,'KELUAR','2026-12-29 11:00:00',20,-2,18,NULL,4,NULL,NULL,'Serah terima bon keluar'),
(12,8,5,2,'KELUAR','2026-12-30 11:00:00',25,-2,23,NULL,5,NULL,NULL,'Serah terima bon keluar'),
(13,1,1,2,'TRANSFER_KELUAR','2026-12-27 10:00:00',48,-2,46,NULL,NULL,1,NULL,'Transfer keluar ke rak 2'),
(14,4,1,2,'TRANSFER_MASUK','2026-12-27 10:00:00',50,2,52,NULL,NULL,1,NULL,'Transfer masuk dari rak 1'),
(15,2,2,2,'TRANSFER_KELUAR','2026-12-28 10:00:00',38,-2,36,NULL,NULL,2,NULL,'Transfer keluar ke rak 2'),
(16,5,2,2,'TRANSFER_MASUK','2026-12-28 10:00:00',40,2,42,NULL,NULL,2,NULL,'Transfer masuk dari rak 1'),
(17,3,3,2,'TRANSFER_KELUAR','2026-12-29 10:00:00',28,-2,26,NULL,NULL,3,NULL,'Transfer keluar ke rak 2'),
(18,6,3,2,'TRANSFER_MASUK','2026-12-29 10:00:00',30,2,32,NULL,NULL,3,NULL,'Transfer masuk dari rak 1'),
(19,2,2,1,'OPNAME','2026-12-29 11:00:00',36,-1,35,NULL,NULL,NULL,2,'Penyesuaian hasil opname')
;

-- ===============================================================
-- 8. QUERY LATIHAN DASAR (JOBSHEET MINGGU 11, 12, 13)
-- ===============================================================
SELECT * FROM material;
SELECT * FROM purchase_request;
SELECT * FROM purchase_order;
SELECT * FROM barang_masuk;
SELECT * FROM barang_keluar;
SELECT nama_material, stok_aktual FROM material WHERE stok_aktual = 0;
SELECT COUNT(*) AS jumlah_material FROM material;
SELECT SUM(stok_aktual) AS total_stok FROM material;
SELECT AVG(harga_satuan) AS rata_rata_harga, MIN(harga_satuan) AS harga_termurah, MAX(harga_satuan) AS harga_termahal FROM material;
SELECT pr.nomor_pr, m.nama_material, d.jumlah_diminta
FROM purchase_request pr
INNER JOIN detail_pr d ON pr.id_pr = d.id_pr
INNER JOIN material m ON d.id_material = m.id_material;
SELECT m.nama_material, sl.jumlah_stok, r.kode_rak
FROM material m
LEFT JOIN stok_lokasi sl ON m.id_material = sl.id_material
LEFT JOIN rak_gudang r ON sl.id_rak = r.id_rak;
SELECT po.nomor_po, po.nama_supplier, d.jumlah_dipesan
FROM detail_po d
RIGHT JOIN purchase_order po ON d.id_po = po.id_po;
SELECT pr.nomor_pr, d.id_detail_pr
FROM purchase_request pr
LEFT JOIN detail_pr d ON pr.id_pr = d.id_pr
UNION
SELECT pr.nomor_pr, d.id_detail_pr
FROM purchase_request pr
RIGHT JOIN detail_pr d ON pr.id_pr = d.id_pr;
-- ===============================================================
-- 9. QUERY VERIFIKASI KONSISTENSI (hasil ideal: 0 baris pada query anomali)
-- ===============================================================
-- 9.1 Stok material harus sama dengan total stok seluruh rak.
SELECT m.id_material, m.kode_sku, m.stok_aktual,
       COALESCE(SUM(sl.jumlah_stok),0) AS total_stok_lokasi
FROM material m
LEFT JOIN stok_lokasi sl ON sl.id_material = m.id_material
GROUP BY m.id_material, m.kode_sku, m.stok_aktual
HAVING m.stok_aktual <> COALESCE(SUM(sl.jumlah_stok),0);

-- 9.2 Status alert harus sesuai saldo, stok minimum, dan reorder point.
SELECT id_material, kode_sku, stok_aktual, stok_minimum, reorder_point, status_alert
FROM material
WHERE status_alert <> CASE
    WHEN stok_aktual = 0 THEN 'Habis'
    WHEN stok_aktual <= stok_minimum THEN 'Kritis'
    WHEN stok_aktual <= reorder_point THEN 'Reorder'
    ELSE 'Aman'
END;

-- 9.3 Total PO harus sama dengan jumlah subtotal seluruh detail PO.
SELECT po.id_po, po.nomor_po, po.total_harga,
       COALESCE(SUM(dpo.subtotal),0) AS total_detail
FROM purchase_order po
LEFT JOIN detail_po dpo ON dpo.id_po = po.id_po
GROUP BY po.id_po, po.nomor_po, po.total_harga
HAVING po.total_harga <> COALESCE(SUM(dpo.subtotal),0);

-- 9.4 Jumlah alokasi tidak boleh melebihi jumlah barang kondisi BAIK.
SELECT dbm.id_detail_masuk, dbm.jumlah_diterima,
       COALESCE(SUM(abm.jumlah_dialokasikan),0) AS total_alokasi
FROM detail_barang_masuk dbm
LEFT JOIN alokasi_barang_masuk abm ON abm.id_detail_masuk = dbm.id_detail_masuk
WHERE dbm.jenis_kondisi = 'BAIK'
GROUP BY dbm.id_detail_masuk, dbm.jumlah_diterima
HAVING COALESCE(SUM(abm.jumlah_dialokasikan),0) <> dbm.jumlah_diterima;

-- 9.5 Stok tidak boleh negatif/melebihi maksimum; minimum tidak boleh melebihi maksimum.
SELECT id_material, kode_sku, stok_aktual, stok_minimum, stok_maksimum
FROM material
WHERE stok_aktual < 0 OR stok_aktual > stok_maksimum OR stok_minimum > stok_maksimum;

-- 9.6 Kapasitas rak tidak boleh terlampaui.
SELECT r.id_rak, r.kode_rak, r.kapasitas_rak,
       COALESCE(SUM(sl.jumlah_stok),0) AS total_stok_rak
FROM rak_gudang r
LEFT JOIN stok_lokasi sl ON sl.id_rak = r.id_rak
GROUP BY r.id_rak, r.kode_rak, r.kapasitas_rak
HAVING COALESCE(SUM(sl.jumlah_stok),0) > r.kapasitas_rak;

-- 9.7 Revisi PO yang disetujui harus sama dengan nilai aktif detail PO.
SELECT r.nomor_revisi, d.id_detail_po, d.jumlah_baru, po_detail.jumlah_dipesan,
       d.harga_baru, po_detail.harga_satuan_po
FROM revisi_po r
JOIN detail_revisi_po d ON d.id_revisi_po = r.id_revisi_po
JOIN detail_po po_detail ON po_detail.id_detail_po = d.id_detail_po
WHERE r.status_revisi = 'Disetujui'
  AND (d.jumlah_baru <> po_detail.jumlah_dipesan OR d.harga_baru <> po_detail.harga_satuan_po);

-- 9.8 Semua tabel berisi data (jumlah baris ditampilkan untuk audit awal).
SELECT 'user' AS nama_tabel, COUNT(*) AS jumlah_data FROM user
UNION ALL SELECT 'admin_gudang', COUNT(*) FROM admin_gudang
UNION ALL SELECT 'staf_gudang', COUNT(*) FROM staf_gudang
UNION ALL SELECT 'purchasing', COUNT(*) FROM purchasing
UNION ALL SELECT 'kategori_material', COUNT(*) FROM kategori_material
UNION ALL SELECT 'rak_gudang', COUNT(*) FROM rak_gudang
UNION ALL SELECT 'proyek_kapal', COUNT(*) FROM proyek_kapal
UNION ALL SELECT 'material', COUNT(*) FROM material
UNION ALL SELECT 'stok_lokasi', COUNT(*) FROM stok_lokasi
UNION ALL SELECT 'kelompok_pengadaan', COUNT(*) FROM kelompok_pengadaan
UNION ALL SELECT 'histori_kelompok_pengadaan', COUNT(*) FROM histori_kelompok_pengadaan
UNION ALL SELECT 'purchase_request', COUNT(*) FROM purchase_request
UNION ALL SELECT 'detail_pr', COUNT(*) FROM detail_pr
UNION ALL SELECT 'purchase_order', COUNT(*) FROM purchase_order
UNION ALL SELECT 'detail_po', COUNT(*) FROM detail_po
UNION ALL SELECT 'revisi_po', COUNT(*) FROM revisi_po
UNION ALL SELECT 'detail_revisi_po', COUNT(*) FROM detail_revisi_po
UNION ALL SELECT 'barang_masuk', COUNT(*) FROM barang_masuk
UNION ALL SELECT 'detail_barang_masuk', COUNT(*) FROM detail_barang_masuk
UNION ALL SELECT 'alokasi_barang_masuk', COUNT(*) FROM alokasi_barang_masuk
UNION ALL SELECT 'bap_penerimaan', COUNT(*) FROM bap_penerimaan
UNION ALL SELECT 'detail_bap', COUNT(*) FROM detail_bap
UNION ALL SELECT 'retur_supplier', COUNT(*) FROM retur_supplier
UNION ALL SELECT 'detail_retur', COUNT(*) FROM detail_retur
UNION ALL SELECT 'barang_keluar', COUNT(*) FROM barang_keluar
UNION ALL SELECT 'detail_barang_keluar', COUNT(*) FROM detail_barang_keluar
UNION ALL SELECT 'transfer_stok', COUNT(*) FROM transfer_stok
UNION ALL SELECT 'detail_transfer_stok', COUNT(*) FROM detail_transfer_stok
UNION ALL SELECT 'stock_opname', COUNT(*) FROM stock_opname
UNION ALL SELECT 'detail_opname', COUNT(*) FROM detail_opname
UNION ALL SELECT 'histori_stok', COUNT(*) FROM histori_stok;

-- 9.9 Setiap histori stok wajib memiliki tepat satu sumber transaksi.
SELECT id_histori, id_alokasi_masuk, id_detail_keluar,
       id_detail_transfer, id_detail_opname
FROM histori_stok
WHERE (id_alokasi_masuk IS NOT NULL)
    + (id_detail_keluar IS NOT NULL)
    + (id_detail_transfer IS NOT NULL)
    + (id_detail_opname IS NOT NULL) <> 1;

-- 9.10 Semua tabel harus berisi minimal 1 dan maksimal 30 baris.
SELECT *
FROM (
    SELECT 'user' AS nama_tabel, COUNT(*) AS jumlah_data FROM user
    UNION ALL SELECT 'admin_gudang', COUNT(*) FROM admin_gudang
    UNION ALL SELECT 'staf_gudang', COUNT(*) FROM staf_gudang
    UNION ALL SELECT 'purchasing', COUNT(*) FROM purchasing
    UNION ALL SELECT 'kategori_material', COUNT(*) FROM kategori_material
    UNION ALL SELECT 'rak_gudang', COUNT(*) FROM rak_gudang
    UNION ALL SELECT 'proyek_kapal', COUNT(*) FROM proyek_kapal
    UNION ALL SELECT 'material', COUNT(*) FROM material
    UNION ALL SELECT 'stok_lokasi', COUNT(*) FROM stok_lokasi
    UNION ALL SELECT 'kelompok_pengadaan', COUNT(*) FROM kelompok_pengadaan
    UNION ALL SELECT 'histori_kelompok_pengadaan', COUNT(*) FROM histori_kelompok_pengadaan
    UNION ALL SELECT 'purchase_request', COUNT(*) FROM purchase_request
    UNION ALL SELECT 'detail_pr', COUNT(*) FROM detail_pr
    UNION ALL SELECT 'purchase_order', COUNT(*) FROM purchase_order
    UNION ALL SELECT 'detail_po', COUNT(*) FROM detail_po
    UNION ALL SELECT 'revisi_po', COUNT(*) FROM revisi_po
    UNION ALL SELECT 'detail_revisi_po', COUNT(*) FROM detail_revisi_po
    UNION ALL SELECT 'barang_masuk', COUNT(*) FROM barang_masuk
    UNION ALL SELECT 'detail_barang_masuk', COUNT(*) FROM detail_barang_masuk
    UNION ALL SELECT 'alokasi_barang_masuk', COUNT(*) FROM alokasi_barang_masuk
    UNION ALL SELECT 'bap_penerimaan', COUNT(*) FROM bap_penerimaan
    UNION ALL SELECT 'detail_bap', COUNT(*) FROM detail_bap
    UNION ALL SELECT 'retur_supplier', COUNT(*) FROM retur_supplier
    UNION ALL SELECT 'detail_retur', COUNT(*) FROM detail_retur
    UNION ALL SELECT 'barang_keluar', COUNT(*) FROM barang_keluar
    UNION ALL SELECT 'detail_barang_keluar', COUNT(*) FROM detail_barang_keluar
    UNION ALL SELECT 'transfer_stok', COUNT(*) FROM transfer_stok
    UNION ALL SELECT 'detail_transfer_stok', COUNT(*) FROM detail_transfer_stok
    UNION ALL SELECT 'stock_opname', COUNT(*) FROM stock_opname
    UNION ALL SELECT 'detail_opname', COUNT(*) FROM detail_opname
    UNION ALL SELECT 'histori_stok', COUNT(*) FROM histori_stok
) AS audit_jumlah_tabel
WHERE jumlah_data < 1 OR jumlah_data > 30;

-- 9.11 Nilai ROP harus sesuai rumus pemakaian rata-rata harian x lead time + safety stock.
SELECT id_material, kode_sku, reorder_point,
       (pemakaian_rata_harian * lead_time_hari + safety_stock) AS rop_seharusnya
FROM material
WHERE ABS(reorder_point -
          (pemakaian_rata_harian * lead_time_hari + safety_stock)) > 0.01;

-- Batas penerimaan: stok_aktual + jumlah_barang_baik <= stok_maksimum.
-- Kapasitas rak: total stok pada rak tidak boleh melebihi kapasitas_rak.
-- Data rusak tidak dialokasikan ke rak dan tidak menambah saldo stok.
-- Mutasi stok hanya dilakukan setelah persetujuan/serah-terima sesuai status transaksi.
-- Transaksi historis menggunakan ON DELETE RESTRICT agar jejak audit tetap aman.
-- Catatan validasi aplikasi:
-- 1) Histori kelompok: id_purchasing_lama <> id_purchasing_baru.
-- 2) Transfer: id_rak_asal <> id_rak_tujuan.
-- 3) Histori stok: tepat satu dari empat FK sumber harus terisi.
-- 4) Validasi jumlah positif, min <= stok <= max, kapasitas rak, dan status persetujuan
--    dilakukan dalam transaksi aplikasi agar konsisten antarbaris/tabel.
-- Selesai.

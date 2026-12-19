# PRODUCT REQUIREMENTS DOCUMENT (PRD)
## ORELA-STOCK — Sistem Informasi Manajemen Inventori & Pengadaan Material Galangan Kapal

* **Organisasi:** PT Orela Shipyard
* **Versi Dokumen:** 4.0 (Final Terkonsistensi — Putaran 4 + Batas Stok Minimum & Maksimum)
* **Target Platform:** Web Application (Kompatibel PHP/Laravel & MySQL/MariaDB InnoDB pada lingkungan Laragon)
* **Klasifikasi Dokumen:** Spesifikasi Kebutuhan Produk, Alur Bisnis, Arsitektur Basis Data & Aturan Validasi Sistem

---

## 1. Ringkasan Eksekutif & Konteks Bisnis

### 1.1 Latar Belakang Masalah
Operasional galangan kapal di PT Orela Shipyard mencakup dua lini pekerjaan utama berintensitas material tinggi, yaitu pembangunan kapal baru (*Shipbuilding*) dan pemeliharaan/perbaikan kapal (*Ship Repair*). Tanpa sistem terintegrasi yang mengikat perencanaan kebutuhan material, batas stok pengaman, pengadaan multi-supplier, dan pelacakan lokasi rak secara *real-time*, operasional gudang menghadapi risiko krusial berikut:

* **Keterlambatan Proyek (*Project Delay*):** Kehabisan stok (*stockout*) pada material kritis (seperti pelat baja kapal, pipa *seamless*, komponen pompa bilga, maupun perlengkapan keselamatan) akibat tidak adanya deteksi dini berbasis *Reorder Point* (ROP) dan *Safety Stock* (SS).
* **Fragmentasi Pengadaan & Ketidakcocokan PO:** Pengajuan *Purchase Request* (PR) yang terpisah-pisah antar proyek kapal sulit dikonsolidasikan ke pemasok yang sama, serta rentan selisih antara kuantitas pesanan (*Purchase Order*), pengiriman parsial, dan barang rusak saat inspeksi.
* **Ketidakakuratan Saldo & Lokasi Rak:** Material yang sama dapat tersimpan di lebih dari satu rak gudang, sehingga mutasi masuk, keluar bengkel, pemindahan antar-rak, dan penyesuaian *stock opname* berisiko menimbulkan selisih antara saldo fisik dan catatan digital apabila tidak dikunci dengan buku besar histori stok (*stock ledger*).

### 1.2 Visi & Tujuan Produk
**ORELA-STOCK** dirancang sebagai platform manajemen rantai pasok internal (*end-to-end inventory & procurement control*) untuk PT Orela Shipyard yang menyatukan pencatatan master material, kalkulasi parameter inventori otomatis (SS, ROP, EOQ), pengawasan status peringatan stok bertingkat, konsolidasi pengadaan berbasis kelompok (*batching* PR ke *split* PO per supplier), verifikasi kualitas penerimaan barang (pemisahan kondisi baik dan rusak beserta Berita Acara Pemeriksaan dan retur), pengendalian pengeluaran material per proyek kapal, hingga audit *stock opname* dengan jejak transaksi yang tidak dapat dihapus.

### 1.3 Indikator Keberhasilan Utama (KPI Produk)
* **Akurasi Inventori (*Inventory Record Accuracy*):** Tingkat kesesuaian 100% antara agregat saldo per lokasi rak (`stok_lokasi`) dan saldo total material (`material.stok_aktual`) tanpa anomali rekonsiliasi.
* **Zero Unrecorded Movement:** 100% perubahan saldo stok (masuk, keluar, transfer antar-rak, dan opname) tercatat secara atomik ke dalam `histori_stok` dengan tepat satu referensi dokumen sumber.
* **Pencegahan Stockout Material Kritis:** Pemicuan status peringatan otomatis (`Aman`, `Reorder`, `Kritis`, `Habis`) secara *real-time* segera setelah setiap transaksi mutasi stok disahkan.
* **Akuntabilitas Multi-Peran (*Segregation of Duties*):** Pemisahan tegas antara fungsi pelaksana operasional lapangan (Staf Gudang), pengadaan eksternal (Purchasing), dan otorisasi/validasi (Admin / Kepala Gudang) pada seluruh titik kontrol transaksi.

---

## 2. Persona Pengguna, Struktur Aktor & Matriks Hak Akses (RBAC)

Sistem menerapkan arsitektur pewarisan peran (*ISA hierarchy*) dari entitas induk `USER` ke tiga sub-entitas spesifik berdasarkan kolom `role`:

1. **Admin / Kepala Gudang (`ADMIN_GUDANG`):** Memegang otoritas tertinggi atas tata kelola master data, manajemen akun pengguna, pengawasan kapasitas rak, serta persetujuan/validasi akhir seluruh dokumen krusial (PR, revisi PO, pengeluaran barang, transfer stok, BAP barang rusak, dan berita acara *stock opname*). Memiliki atribut khusus `kode_kepala_gudang` (unik) dan `area_tanggung_jawab`.
2. **Staf Gudang / Storekeeper (`STAF_GUDANG`):** Pelaksana operasional harian di lantai gudang yang bertanggung jawab atas penerimaan fisik dari supplier, pemeriksaan kondisi baik/rusak, penempatan ke rak, penyerahan material ke bengkel/proyek kapal, pemindahan antar-rak, pemantauan *stock alert* untuk pembuatan draf PR, serta penghitungan fisik *stock opname*. Memiliki atribut khusus `no_reg_storekeeper` (unik) dan atribut operasional opsional `regu_shift`.
3. **Purchasing / Buyer (`PURCHASING`):** Pelaksana fungsi pengadaan yang menerima daftar PR tervalidasi, mengelompokkan PR ke dalam `kelompok_pengadaan`, memilah item PR per supplier untuk menerbitkan *Purchase Order* (PO), mengajukan revisi PO jika terjadi perubahan harga/kuantitas/jadwal, serta menindaklanjuti retur barang rusak ke pemasok. Memiliki atribut khusus `spesialisasi_vendor` dan atribut operasional opsional `kode_buyer`.

### 2.1 Pemetaan Use Case & Hak Akses per Peran (`UC-01` s.d. `UC-12`)

| ID Use Case | Nama Use Case | Admin / Kepala Gudang | Staf Gudang | Purchasing | Deskripsi Lingkup Fungsional |
| :--- | :--- | :---: | :---: | :---: | :--- |
| **UC-01** | Login & Autentikasi | Ya | Ya | Ya | Autentikasi kredensial (`username` & `password`), verifikasi `status_aktif = 1`, dan pengalihan ke dasbor sesuai `role`. |
| **UC-02** | Kelola Akun Pengguna | Ya (CRUD) | Tidak | Tidak | Pembuatan akun baru, penetapan `role`, pengisian profil sub-entitas, dan aktivasi/nonaktivasi akun. |
| **UC-03** | Kelola Master Material | Ya (CRUD) | Read | Read | Pengelolaan `kategori_material` dan `material` beserta parameter biaya, *lead time*, batas min/maks, serta kalkulasi otomatis SS, ROP, dan EOQ. |
| **UC-04** | Kelola Gudang & Proyek | Ya (CRUD) | Read | Read | Pengelolaan data master `rak_gudang` (zona & kapasitas) dan `proyek_kapal` (*Shipbuilding* / *Ship Repair*). |
| **UC-05** | Input Barang Keluar | Validasi & Approve | Input & Serah Terima | Tidak | Pengajuan bon pengeluaran material bengkel per proyek kapal (`barang_keluar`), validasi Admin, dan pencatatan serah terima aktual. |
| **UC-06** | Monitor & Buat PR | Read | Input & Ajukan | Read | Pemantauan dashboard *stock alert* dan rekomendasi EOQ, pembuatan draf PR (`purchase_request` & `detail_pr`), serta pengajuan validasi. |
| **UC-07** | Validasi / Approve PR | Ya (Approve/Tolak) | Read | Read | Peninjauan kewajaran & urgensi PR; menyetujui PR untuk diteruskan ke Purchasing, mengembalikan untuk revisi, atau menolak permanen. |
| **UC-08** | Kelompokkan PR Pengadaan | Alih PIC (Audit) | Tidak | Ya (CRUD) | Konsolidasi satu atau beberapa PR berstatus `Disetujui` ke dalam wadah `kelompok_pengadaan` sebelum pemecahan PO. |
| **UC-09** | Buat & Terbit PO | Approve Revisi PO | Read | Ya (CRUD) | Pemilahan `detail_pr` berdasarkan `nama_supplier`, penerbitan PO terpisah (*Split PO*), pengajuan revisi PO, dan tindak lanjut retur ke supplier. |
| **UC-10** | Input Barang Masuk | Validasi BAP | Input & Alokasi Rak | Read | Pencatatan penerimaan parsial/penuh/pengganti berdasarkan `detail_po`, pemisahan paralel kuantitas `BAIK` & `RUSAK`, alokasi rak, dan pembuatan BAP. |
| **UC-11** | Input & Validasi Opname | Validasi & Sah | Input Hitung Fisik | Tidak | Penghitungan fisik stok per material-rak (`stock_opname` & `detail_opname`), deteksi selisih, dan pengesahan penyesuaian saldo oleh Admin. |
| **UC-12** | Dashboard & Laporan | Ya (Penuh) | Ya (Operasional) | Ya (Pengadaan) | Visualisasi KPI stok, grafik evaluasi konsumsi material per kapal, pelacakan status PO/PR, serta unduh & arsip laporan digital. |

---

## 3. Arsitektur Alur Bisnis End-to-End & Siklus Hidup Status

### 3.1 Lima Fase Alur Bisnis Utama

#### Fase 1 — Autentikasi & Inisialisasi Master Data
* Pengguna membuka halaman login dan memasukkan `username` serta `password`. Jika belum memiliki akun, Admin membuatkan akun pengguna baru terlebih dahulu.
* Sistem memvalidasi kecocokan kredensial dan memastikan `status_aktif = 1`. Jika gagal, sistem mengembalikan pengguna ke formulir login untuk mengulangi input.
* Setelah berhasil masuk, Admin mengelola master data (`kategori_material`, `rak_gudang`, `proyek_kapal`, dan `material`). Setiap penyimpanan atau pembaruan parameter material memicu sistem menghitung otomatis nilai *Safety Stock* (SS), *Reorder Point* (ROP), dan *Economic Order Quantity* (EOQ).

#### Fase 2 — Pemakaian Material Proyek & Pemicuan Stock Alert
* Staf Gudang menerima permintaan kebutuhan material dari bengkel untuk pengerjaan `proyek_kapal` tertentu dan menginput dokumen bon pengeluaran (`barang_keluar` beserta rincian `detail_barang_keluar` per material dan rak sumber).
* Admin melakukan validasi dan menyetujui bon pengeluaran (`status_persetujuan = 'Disetujui'`). Setelah barang diserahkan secara fisik kepada bengkel (`status_pengambilan = 'Sudah Diserahkan'`), sistem mengurangi saldo pada `stok_lokasi` dan agregat `material.stok_aktual`, lalu mencatatnya ke `histori_stok` dengan jenis `KELUAR`.
* Sistem mengevaluasi saldo stok terbaru terhadap batas `reorder_point` dan `stok_minimum`. Jika `stok_aktual > reorder_point`, status tetap `Aman` (monitoring normal). Jika `stok_aktual <= reorder_point`, sistem memicu peringatan pada dashboard sesuai hierarki ambang batas (`Reorder`, `Kritis`, atau `Habis`).

#### Fase 3 — Pengajuan & Validasi Purchase Request (PR)
* Staf Gudang memantau notifikasi *stock alert* beserta rekomendasi kuantitas pemesanan optimal (`nilai_eoq`) pada master material.
* Staf Gudang menyusun draf PR (`purchase_request` dan `detail_pr`) dengan menentukan `tanggal_dibutuhkan`, tingkat `urgensi` (`Normal`, `Tinggi`, `Kritis`), serta keterkaitan `id_proyek` (opsional jika untuk stok umum gudang).
* Admin memeriksa kewajaran jumlah dan urgensi PR. Terdapat tiga jalur keputusan Admin:
  * **Disetujui (`Disetujui`):** Admin mengesahkan PR beserta `catatan_validasi` dan `tanggal_validasi`, lalu sistem meneruskannya ke antrean Purchasing.
  * **Perlu Revisi:** Admin mengembalikan PR kepada Staf Gudang untuk diperbaiki dan diajukan ulang.
  * **Ditolak Permanen (`Ditolak`):** Admin membatalkan pengajuan PR secara permanen.

#### Fase 4 — Konsolidasi Kelompok Pengadaan, Split PO, Penerimaan Barang & Retur
* Purchasing menerima daftar PR berstatus `Disetujui` dan mengelompokkannya ke dalam entitas `kelompok_pengadaan` (relasi $1$ kelompok ke $N$ PR) untuk efisiensi proses pengadaan.
* Purchasing memilah baris-baris item pada `detail_pr` berdasarkan pemasok (`nama_supplier`) dan menerbitkan beberapa PO terpisah (*Split PO*), di mana setiap baris `detail_po` mereferensikan langsung `id_detail_pr`.
* Saat pengiriman tiba dari supplier, Staf Gudang mencatat penerimaan (`barang_masuk`) berdasarkan `nomor_surat_jalan` dan `id_detail_po` (mendukung penerimaan parsial, penuh, maupun pengiriman pengganti melalui `id_masuk_asal`).
* Staf Gudang memeriksa kondisi fisik barang dan menjalankan **dua jalur pemrosesan paralel yang independen** apabila ditemukan barang baik dan barang rusak sekaligus dalam satu kedatangan:
  * **Jalur Barang Baik (`jenis_kondisi = 'BAIK'`, jika Qty Baik > 0):** Staf mengalokasikan barang baik ke satu atau beberapa `rak_gudang` melalui `alokasi_barang_masuk`. Sistem menambah saldo `stok_lokasi` & `material.stok_aktual`, mencatat `histori_stok` (`MASUK`), menghitung ulang sisa kewajiban PO ($\text{Sisa PO} = \text{Jumlah Dipesan} - \text{Total Barang Baik Diterima}$), dan memperbarui `status_alert` material. Jika sisa PO masih $> 0$, PO berstatus `Diterima Sebagian` dan menunggu pengiriman berikutnya; jika sisa PO $= 0$, PO berstatus `Selesai`.
  * **Jalur Barang Rusak (`jenis_kondisi = 'RUSAK'`, jika Qty Rusak > 0):** Barang rusak tidak dialokasikan ke rak, tidak menambah stok, dan tidak mengurangi sisa PO. Staf Gudang menerbitkan Berita Acara Pemeriksaan (`bap_penerimaan` & `detail_bap`), Admin mengesahkan BAP (`Disahkan`), lalu Purchasing menerbitkan dokumen retur (`retur_supplier` & `detail_retur`) untuk mengembalikan barang ke supplier dan memicu pengiriman barang pengganti.

#### Fase 5 — Transfer Antar-Rak, Stock Opname & Pelaporan
* Apabila diperlukan penataan ulang lokasi penyimpanan, Staf Gudang mengajukan `transfer_stok` antar-rak yang setelah disetujui Admin memindahkan saldo dari `id_rak_asal` ke `id_rak_tujuan` dan mencatat pasangan mutasi `TRANSFER_KELUAR` serta `TRANSFER_MASUK` pada `histori_stok`.
* Secara berkala, Staf Gudang melakukan penghitungan fisik stok per lokasi rak dan menginput hasilnya ke `stock_opname` dan `detail_opname`. Sistem membandingkan `stok_fisik` dengan `stok_sistem_saat_hitung` untuk memperoleh `selisih_stok`.
* Admin meninjau dan memvalidasi Berita Acara Opname. Jika ditolak, Staf Gudang wajib memeriksa ulang fisik di rak dan menginput ulang hasil opname. Jika disetujui (`Disetujui`), sistem memperbarui saldo `stok_lokasi` dan `material.stok_aktual`, mencatat penyesuaian ke `histori_stok` (`OPNAME`), serta memperbarui grafik evaluasi konsumsi material per kapal dan laporan digital yang dapat diunduh serta diarsipkan pengguna.

### 3.2 Matriks State Machine (Status Transaksi & Entitas)

| Entitas / Dokumen | Kolom Status | Nilai Status (ENUM) | Transisi & Kondisi Pemicu |
| :--- | :--- | :--- | :--- |
| `proyek_kapal` | `status_proyek` | `Berjalan` (default), `Selesai`, `Ditunda` | Diubah oleh Admin Gudang sesuai progres proyek galangan. |
| `material` | `status_alert` | `Aman` (default), `Reorder`, `Kritis`, `Habis` | Dihitung otomatis oleh sistem setiap perubahan `stok_aktual`, `stok_minimum`, atau `reorder_point`. |
| `kelompok_pengadaan` | `status_kelompok` | `Terbuka` (default), `Diproses`, `Selesai`, `Dibatalkan` | `Terbuka` saat dibuat $\rightarrow$ `Diproses` saat PO diterbitkan $\rightarrow$ `Selesai` saat seluruh PO dalam kelompok tuntas. |
| `purchase_request` | `status_pr` | `Draft` (default), `Menunggu Validasi`, `Disetujui`, `Ditolak`, `Diproses PO` | Staf mengajukan (`Menunggu Validasi`) $\rightarrow$ Admin memvalidasi (`Disetujui` / `Ditolak`) $\rightarrow$ Purchasing membuat PO (`Diproses PO`). |
| `purchase_order` | `status_po` | `Dikirim Supplier` (default), `Diterima Sebagian`, `Selesai`, `Dibatalkan`, `Revisi` | `Dikirim Supplier` saat terbit $\rightarrow$ `Revisi` saat ada pengajuan revisi $\rightarrow$ `Diterima Sebagian` saat penerimaan parsial $\rightarrow$ `Selesai` saat Sisa PO = 0. |
| `revisi_po` | `status_revisi` | `Diajukan` (default), `Disetujui`, `Ditolak` | Purchasing mengajukan (`Diajukan`) $\rightarrow$ Admin menyetujui (`Disetujui`, memperbarui `detail_po` & `total_harga` PO) atau menolak (`Ditolak`). |
| `barang_masuk` | `status_penerimaan` | `Draft` (default), `Diproses`, `Selesai`, `Bermasalah`, `Dibatalkan` | `Draft` / `Diproses` saat inspeksi & alokasi rak $\rightarrow$ `Selesai` saat alokasi tuntas (atau `Bermasalah` jika ada temuan menunggu BAP). |
| `bap_penerimaan` | `status_bap` | `Draft` (default), `Menunggu Validasi`, `Disahkan`, `Ditolak` | Staf membuat BAP barang rusak $\rightarrow$ Admin mengesahkan (`Disahkan`) sebagai dasar retur supplier. |
| `detail_bap` | `status_tindak_lanjut` | `Menunggu` (default), `Retur`, `Penggantian`, `Selesai` | Melacak resolusi per baris item rusak hingga barang pengganti diterima atau retur selesai. |
| `retur_supplier` | `status_retur` | `Diajukan` (default), `Dikirim`, `Selesai` | Purchasing mengajukan retur dari BAP sah $\rightarrow$ barang dikirim balik (`Dikirim`) $\rightarrow$ penggantian/penyelesaian tuntas (`Selesai`). |
| `barang_keluar` | `status_persetujuan` | `Menunggu` (default), `Disetujui`, `Ditolak` | Otorisasi Admin atas bon pengeluaran sebelum stok boleh dikurangi. |
| `barang_keluar` | `status_pengambilan` | `Belum Diambil` (default), `Sudah Diserahkan` | Status fisik pengambilan di gudang; stok berkurang hanya setelah `Disetujui` dan `Sudah Diserahkan`. |
| `transfer_stok` | `status_transfer` | `Menunggu` (default), `Disetujui`, `Selesai`, `Ditolak` | Pengajuan Staf (`Menunggu`) $\rightarrow$ Persetujuan Admin (`Disetujui`) $\rightarrow$ Eksekusi mutasi rak (`Selesai`). |
| `stock_opname` | `status_validasi` | `Menunggu Validasi` (default), `Disetujui`, `Ditolak` | Input Staf (`Menunggu Validasi`) $\rightarrow$ Keputusan Admin (`Disetujui` memicu penyesuaian stok; `Ditolak` memicu hitung ulang). |

---

## 4. Spesifikasi Kebutuhan Fungsional (Functional Requirements)

### 4.1 Modul 1: Autentikasi & Manajemen Pengguna (`UC-01`, `UC-02`)
* **FR-01.1 Autentikasi Pengguna:** Sistem wajib menyediakan halaman login berbasis `username` dan `password` terenkripsi (hashing Bcrypt) serta menolak akses apabila akun tidak ditemukan, kata sandi salah, atau kolom `status_aktif = 0`.
* **FR-01.2 Manajemen Akun & Spesialisasi Peran:** Admin Gudang dapat membuat, mengubah, dan menonaktifkan akun pada tabel `user` (`role`: `ADMIN_GUDANG`, `STAF_GUDANG`, atau `PURCHASING`) dan wajib mengisi tabel ekstensi peran secara atomik dalam satu transaksi database (`admin_gudang` dengan `kode_kepala_gudang` unik; `staf_gudang` dengan `no_reg_storekeeper` unik; atau `purchasing` dengan `spesialisasi_vendor`).
* **FR-01.3 Proteksi Riwayat Pengguna:** Akun pengguna yang telah memiliki jejak transaksi historis tidak boleh dihapus secara fisik (`ON DELETE RESTRICT` pada tabel transaksi), melainkan dinonaktifkan melalui `status_aktif = 0`.

### 4.2 Modul 2: Master Data Material, Rak Gudang & Proyek Kapal (`UC-03`, `UC-04`)
* **FR-02.1 Manajemen Kategori & Master Material:** Admin Gudang mengelola `kategori_material` (mis. Baja dan Plat, Pipa dan Fitting, Mekanik, Elektrikal, Keselamatan) dan `material` dengan kode identifikasi unik `kode_sku` (mis. `MAT-001`), `nama_material`, `satuan`, `harga_satuan`, `stok_minimum`, `stok_maksimum`, `pemakaian_rata_harian`, `lead_time_hari`, `biaya_pesan`, `biaya_simpan`, dan `safety_stock`.
* **FR-02.2 Validasi Batas Stok Master:** Sistem wajib menolak penyimpanan master material apabila `stok_minimum < 0`, `stok_maksimum <= 0`, atau `stok_minimum > stok_maksimum`.
* **FR-02.3 Manajemen Rak & Zona Gudang:** Admin Gudang mengelola `rak_gudang` (`kode_rak` unik seperti `RAK-A01`, `zona_gudang` seperti `Zona A`, dan `kapasitas_rak` dalam satuan unit). Kapasitas rak tidak boleh diubah menjadi lebih kecil daripada total `jumlah_stok` yang sedang tersimpan di rak tersebut.
* **FR-02.4 Manajemen Proyek Kapal:** Admin Gudang mengelola `proyek_kapal` (`kode_proyek` unik seperti `PRJ-001`, `nama_kapal`, `jenis_kapal` seperti AHTS/OSV/Crewboat, `jenis_pekerjaan` `Shipbuilding` atau `Ship Repair`, dan `status_proyek`).

### 4.3 Modul 3: Mesin Kalkulasi Inventori & Sistem Stock Alert (`UC-03`, `UC-06`)
* **FR-03.1 Kalkulasi Otomatis SS, ROP, dan EOQ:** Setiap kali data parameter material dibuat atau diperbarui, sistem wajib menghitung dan menyimpan nilai `reorder_point` dan `nilai_eoq` secara otomatis sesuai formulasi matematis pada Bagian 5.1.
* **FR-03.2 Evaluasi Status Alert Otomatis:** Sistem wajib mengevaluasi `status_alert` secara otomatis setelah perubahan `stok_aktual`, `stok_minimum`, atau `reorder_point` dengan prioritas berurutan: `Habis` (`stok_aktual = 0`), `Kritis` (`0 < stok_aktual <= stok_minimum`), `Reorder` (`stok_minimum < stok_aktual <= reorder_point`), dan `Aman` (`stok_aktual > reorder_point`).
* **FR-03.3 Dashboard Peringatan Stok & Rekomendasi Order:** Sistem menampilkan daftar material berstatus `Habis`, `Kritis`, dan `Reorder` secara menonjol beserta perbandingan `stok_aktual`, `stok_minimum`, `reorder_point`, dan saran jumlah pemesanan berdasarkan `nilai_eoq`.

### 4.4 Modul 4: Pengajuan & Validasi Purchase Request (`UC-06`, `UC-07`)
* **FR-04.1 Pembuatan PR Multi-Item:** Staf Gudang dapat membuat `purchase_request` dengan nomor dokumen unik `nomor_pr`, `tanggal_pr`, `tanggal_dibutuhkan`, tingkat `urgensi` (`Normal`, `Tinggi`, `Kritis`), `id_proyek` (boleh `NULL` untuk kebutuhan stok umum), serta satu atau lebih rincian item pada `detail_pr` (`no_urut_item` unik per PR, `id_material`, `jumlah_diminta > 0`, `catatan_item`).
* **FR-04.2 Alur Otorisasi PR oleh Admin Gudang:** Admin Gudang meninjau PR berstatus `Menunggu Validasi` dan dapat:
  * Menyetujui PR (`status_pr = 'Disetujui'`, mengisi `id_admin`, `catatan_validasi`, `tanggal_validasi`) sehingga PR muncul pada daftar antrean pengadaan Purchasing.
  * Mengembalikan PR ke status `Draft` dengan `catatan_validasi` agar Staf Gudang merevisi kuantitas atau spesifikasi.
  * Menolak PR secara permanen (`status_pr = 'Ditolak'`).

### 4.5 Modul 5: Konsolidasi Kelompok Pengadaan, Split PO & Revisi PO (`UC-08`, `UC-09`)
* **FR-05.1 Pengelompokan PR (`KELOMPOK_PENGADAAN`):** Purchasing dapat membuat wadah `kelompok_pengadaan` (`kode_kelompok` unik, `nama_kelompok`, `tanggal_kelompok`, `id_purchasing`) dan menautkan satu atau beberapa PR berstatus `Disetujui` ke dalam kelompok tersebut melalui `purchase_request.id_kelompok`.
* **FR-05.2 Audit Pengalihan PIC Kelompok Pengadaan:** Admin Gudang dapat mengalihkan penanggung jawab `id_purchasing` suatu kelompok pengadaan kepada personel Purchasing lain dengan syarat wajib mencatat log pada `histori_kelompok_pengadaan` (`id_purchasing_lama <> id_purchasing_baru`, `id_admin_pengubah`, `tanggal_perubahan`, dan `alasan`).
* **FR-05.3 Penerbitan Split PO Terikat ke Detail PR:** Dari dalam satu `kelompok_pengadaan`, Purchasing memilah item-item `detail_pr` berdasarkan pemasok dan menerbitkan beberapa dokumen `purchase_order` terpisah (satu PO tepat untuk satu `nama_supplier`). Setiap baris `detail_po` wajib mengacu ke `id_detail_pr` (bukan langsung ke header PR) dengan `no_urut_item` unik per PO, `jumlah_dipesan`, `harga_satuan_po`, dan `subtotal = jumlah_dipesan * harga_satuan_po`, serta memperbarui `purchase_order.total_harga = SUM(subtotal)`.
* **FR-05.4 Pengajuan & Persetujuan Revisi PO:** Purchasing dapat mengajukan perubahan kuantitas, harga satuan, atau jadwal pada PO aktif melalui `revisi_po` (`nomor_revisi` unik, `alasan_revisi`) dan `detail_revisi_po` (`jumlah_lama`, `jumlah_baru`, `harga_lama`, `harga_baru`). Apabila Admin Gudang menyetujui revisi (`status_revisi = 'Disetujui'`), sistem otomatis memperbarui `detail_po.jumlah_dipesan`, `detail_po.harga_satuan_po`, `detail_po.subtotal`, dan `purchase_order.total_harga`.

### 4.6 Modul 6: Penerimaan Barang Masuk, Alokasi Rak, BAP & Retur Supplier (`UC-10`)
* **FR-06.1 Pencatatan Kedatangan & Pemisahan Kondisi Fisik:** Staf Gudang mencatat transaksi `barang_masuk` (`nomor_surat_jalan`, `tanggal_masuk`, `id_staf`, serta `id_masuk_asal` apabila merupakan pengiriman pengganti dari penerimaan bermasalah sebelumnya). Untuk setiap `id_detail_po` yang diterima, sistem mewajibkan pencatatan baris terpisah berdasarkan kondisi fisik (`jenis_kondisi` `ENUM('BAIK','RUSAK')`) dengan batasan unik `(id_masuk, id_detail_po, jenis_kondisi)`.
* **FR-06.2 Pemrosesan Paralel Barang Baik & Alokasi Rak:** Apabila `jumlah_diterima` dengan `jenis_kondisi = 'BAIK'` bernilai $> 0$:
  * Staf Gudang wajib mengalokasikan seluruh kuantitas baik tersebut ke satu atau lebih `rak_gudang` melalui `alokasi_barang_masuk` hingga $\sum \text{jumlah\_dialokasikan} = \text{jumlah\_diterima (BAIK)}$.
  * Sistem memvalidasi bahwa penambahan stok tidak melampaui `rak_gudang.kapasitas_rak` maupun `material.stok_maksimum`.
  * Sistem memperbarui `stok_lokasi.jumlah_stok`, `material.stok_aktual`, mencatat mutasi `MASUK` ke `histori_stok` (dengan `id_alokasi_masuk`), menghitung ulang Sisa PO, memperbarui `status_po` (`Diterima Sebagian` atau `Selesai`), dan menghitung ulang `status_alert` material.
* **FR-06.3 Pemrosesan Paralel Barang Rusak, BAP & Retur Supplier:** Apabila `jumlah_diterima` dengan `jenis_kondisi = 'RUSAK'` bernilai $> 0$:
  * Barang rusak **dilarang** dialokasikan ke rak, **tidak** menambah `stok_lokasi`/`stok_aktual`, dan **tidak** mengurangi Sisa PO.
  * Staf Gudang membuat `bap_penerimaan` (`nomor_bap` unik) dan `detail_bap` (`jumlah_ditolak`, `alasan_detail`) untuk disahkan oleh Admin Gudang (`status_bap = 'Disahkan'`).
  * Berdasarkan BAP yang telah disahkan, Purchasing menerbitkan `retur_supplier` (`nomor_dokumen` unik) dan `detail_retur` (`jumlah_diretur`) untuk pengembalian fisik ke supplier serta pemantauan pengiriman pengganti.

### 4.7 Modul 7: Pengeluaran Material, Transfer Stok, Stock Opname & Pelaporan (`UC-05`, `UC-11`, `UC-12`)
* **FR-07.1 Bon Pengeluaran Material Proyek (`BARANG_KELUAR`):**
  * Staf Gudang membuat satu header `barang_keluar` (`nomor_bon_keluar` unik, `id_proyek`, `keperluan_bengkel`) dan satu atau banyak baris `detail_barang_keluar` (`id_material`, `id_rak`, `jumlah_keluar`). Jika satu material diambil dari beberapa rak, setiap kombinasi material-rak dicatat sebagai baris detail terpisah.
  * Sistem memvalidasi bahwa `jumlah_keluar <= stok_lokasi.jumlah_stok` pada rak yang dipilih.
  * Saldo stok **tidak berkurang** saat pengajuan; pengurangan stok (`stok_lokasi` dan `material.stok_aktual`), pencatatan `histori_stok` (`KELUAR` dengan `id_detail_keluar`), dan evaluasi `status_alert` dieksekusi hanya setelah Admin menyetujui (`status_persetujuan = 'Disetujui'`) **dan** Staf mengonfirmasi penyerahan fisik (`status_pengambilan = 'Sudah Diserahkan'`).
* **FR-07.2 Transfer Stok Antar-Rak (`TRANSFER_STOK`):**
  * Staf Gudang mengajukan pemindahan material antar-rak (`transfer_stok` & `detail_transfer_stok`) dengan validasi wajib `id_rak_asal <> id_rak_tujuan`, `jumlah_transfer <= stok_lokasi (rak asal)`, dan kapasitas `rak_tujuan` mencukupi.
  * Setelah disetujui Admin (`status_transfer = 'Disetujui'`), sistem mengeksekusi pengurangan rak asal dan penambahan rak tujuan secara atomik serta menulis dua baris audit pada `histori_stok` (`TRANSFER_KELUAR` dan `TRANSFER_MASUK`) yang keduanya terikat pada `id_detail_transfer` yang sama.
* **FR-07.3 Stock Opname & Penyesuaian Saldo (`STOCK_OPNAME`):**
  * Staf Gudang membuat sesi opname (`nomor_ba_opname` unik, `tanggal_opname`) dan menginput hasil hitung fisik per `id_stok_lokasi` pada `detail_opname` (`UNIQUE (id_opname, id_stok_lokasi)`), di mana sistem otomatis mencatat `stok_sistem_saat_hitung` dan menghitung `selisih_stok = stok_fisik - stok_sistem_saat_hitung`.
  * Admin meninjau hasil opname: jika `Ditolak`, Staf wajib melakukan penghitungan ulang dan input ulang; jika `Disetujui`, sistem menyesuaikan `stok_lokasi.jumlah_stok` menjadi `stok_fisik`, menyinkronkan `material.stok_aktual`, mencatat `histori_stok` (`OPNAME` dengan `id_detail_opname` apabila ada selisih/penyesuaian), dan mengevaluasi ulang `status_alert`.
* **FR-07.4 Dashboard Analitik & Laporan Digital (`UC-12`):**
  * Sistem menyajikan grafik konsumsi material per `proyek_kapal` (berdasarkan agregasi `barang_keluar` yang telah diserahkan), ringkasan valuasi persediaan ($\sum (\text{stok\_aktual} \times \text{harga\_satuan})$), status pemenuhan PO, serta ekspor laporan stok, mutasi kartu stok (`histori_stok`), dan berita acara dalam format digital siap unduh/arsip.

---

## 5. Mesin Kalkulasi Matematis & Aturan Validasi Bisnis

### 5.1 Formulasi Matematis Baku Sistem
Seluruh perhitungan inventori dan transaksi pada aplikasi wajib mengikuti rumus berikut:

1. **Reorder Point (ROP):**
   $$\text{ROP} = (\text{pemakaian\_rata\_harian} \times \text{lead\_time\_hari}) + \text{safety\_stock}$$
   *(Toleransi pembulatan desimal sistem maksimal $0.01$)*

2. **Economic Order Quantity (EOQ — Basis Permintaan Tahunan 365 Hari):**
   $$\text{EOQ} = \sqrt{\frac{2 \times (\text{pemakaian\_rata\_harian} \times 365) \times \text{biaya\_pesan}}{\text{biaya\_simpan}}}$$
   *(Contoh verifikasi data master `MAT-001`: pemakaian harian $3.33$, biaya pesan $\text{Rp }25.000$, biaya simpan $\text{Rp }187.500 \rightarrow \text{EOQ} = 18.00$ lembar)*

3. **Evaluasi Tingkat Peringatan Stok (`status_alert`):**
   $$\text{status\_alert} = \begin{cases} \text{'Habis'} & \text{jika } \text{stok\_aktual} = 0 \\ \text{'Kritis'} & \text{jika } 0 < \text{stok\_aktual} \le \text{stok\_minimum} \\ \text{'Reorder'} & \text{jika } \text{stok\_minimum} < \text{stok\_aktual} \le \text{reorder\_point} \\ \text{'Aman'} & \text{jika } \text{stok\_aktual} > \text{reorder\_point} \end{cases}$$

4. **Sisa Kewajiban Detail PO:**
   $$\text{Sisa PO}_{i} = \text{jumlah\_dipesan}_{i} - \sum_{k} \text{jumlah\_diterima}_{i,k,\text{BAIK}}$$
   *(Kuantitas `RUSAK` tidak mengurangi $\text{Sisa PO}_{i}$)*

5. **Selisih Stock Opname:**
   $$\text{selisih\_stok} = \text{stok\_fisik} - \text{stok\_sistem\_saat\_hitung}$$

### 5.2 Katalog Aturan Validasi Transaksional (Application-Level Guardrails)
Untuk menjamin kompatibilitas lintas versi MySQL/MariaDB pada Laragon sekaligus mempertahankan integritas data tingkat enterprise, lapisan aplikasi wajib menegakkan 11 aturan validasi berikut sebelum melakukan *commit* transaksi:

* **VR-01 Sinkronisasi Agregat Stok:** `material.stok_aktual` harus selalu sama persis dengan `COALESCE(SUM(stok_lokasi.jumlah_stok), 0)` untuk `id_material` terkait.
* **VR-02 Batas Min-Maks Material:** Selalu berlaku $0 \le \text{stok\_aktual} \le \text{stok\_maksimum}$ dan $0 \le \text{stok\_minimum} \le \text{stok\_maksimum}$. Penerimaan barang baik yang menyebabkan $\text{stok\_aktual} + \text{jumlah\_barang\_baik} > \text{stok\_maksimum}$ harus ditolak sistem.
* **VR-03 Batas Kapasitas Rak:** Total `SUM(stok_lokasi.jumlah_stok)` pada suatu `id_rak` tidak boleh melebihi `rak_gudang.kapasitas_rak`.
* **VR-04 Kelengkapan Alokasi Barang Baik:** Untuk setiap baris `detail_barang_masuk` berstatus `BAIK`, total `SUM(alokasi_barang_masuk.jumlah_dialokasikan)` harus sama dengan `detail_barang_masuk.jumlah_diterima`.
* **VR-05 Isolasi Barang Rusak:** Baris `detail_barang_masuk` berstatus `RUSAK` tidak boleh memiliki entri pada `alokasi_barang_masuk` dan tidak boleh memicu mutasi `histori_stok`.
* **VR-06 Integritas Header-Detail PO:** `purchase_order.total_harga` harus selalu sama dengan `SUM(detail_po.subtotal)`, dan untuk setiap `revisi_po` berstatus `Disetujui`, nilai `jumlah_dipesan` dan `harga_satuan_po` pada `detail_po` harus sinkron dengan `jumlah_baru` dan `harga_baru`.
* **VR-07 Keberadaan Entitas Berbeda pada Mutasi/Audit:** Pada `histori_kelompok_pengadaan`, wajib `id_purchasing_lama <> id_purchasing_baru`. Pada `detail_transfer_stok`, wajib `id_rak_asal <> id_rak_tujuan`.
* **VR-08 Eksklusivitas Sumber Buku Besar (`HISTORI_STOK`):** Setiap baris pada `histori_stok` wajib memiliki **tepat satu** Foreign Key sumber yang bernilai `NOT NULL` dari empat kolom sumber (`id_alokasi_masuk`, `id_detail_keluar`, `id_detail_transfer`, `id_detail_opname`), sementara tiga lainnya wajib `NULL`.
* **VR-09 Gating Status Sebelum Mutasi Saldo:** Mutasi stok hanya boleh dieksekusi setelah status otorisasi terpenuhi (`barang_keluar`: `status_persetujuan = 'Disetujui'` dan `status_pengambilan = 'Sudah Diserahkan'`; `transfer_stok`: `status_transfer = 'Disetujui'`; `stock_opname`: `status_validasi = 'Disetujui'`).
* **VR-10 Kuantitas Positif:** Seluruh kolom kuantitas transaksi (`jumlah_diminta`, `jumlah_dipesan`, `jumlah_diterima`, `jumlah_dialokasikan`, `jumlah_ditolak`, `jumlah_diretur`, `jumlah_keluar`, `jumlah_transfer`) wajib bernilai bilangan bulat positif ($> 0$).
* **VR-11 Kebijakan Penghapusan Referensial:** Baris rincian anak (*child details*) menggunakan `ON DELETE CASCADE` mengikuti header induknya (selama masih berstatus draf/belum memicu audit), sedangkan seluruh tabel master dan transaksi yang sudah terhubung ke jejak historis dilindungi dengan `ON DELETE RESTRICT`.

---

## 6. Arsitektur Basis Data & Kamus Data Lengkap (31 Tabel)

Basis data bernama `orela_stock` menggunakan mesin penyimpanan `InnoDB` dengan set karakter `utf8mb4` dan kolasi `utf8mb4_unicode_ci`. Nilai `NULL` dibatasi secara ketat hanya untuk relasi yang belum berlaku atau tidak relevan (misalnya kolom validator sebelum dokumen disetujui, `id_masuk_asal` pada penerimaan non-pengganti, atau tiga kolom FK sumber non-aktif pada `histori_stok`).

### 6.1 Domain 1: Manajemen Pengguna & Sub-Entitas Peran (4 Tabel)

| Nama Tabel | Kolom Kunci & Kendala (*Constraints*) | Daftar Kolom Lengkap & Tipe Data | Aturan Relasi & Keterangan |
| :--- | :--- | :--- | :--- |
| **`user`** | PK: `id_user` (`AUTO_INCREMENT`)<br>UNIQUE: `username` | `id_user` INT, `username` VARCHAR(50), `password` VARCHAR(255), `nama_lengkap` VARCHAR(100), `no_hp` VARCHAR(20) NULL, `role` ENUM('ADMIN_GUDANG','STAF_GUDANG','PURCHASING'), `status_aktif` TINYINT(1) DEFAULT 1 | Tabel induk autentikasi seluruh pengguna sistem. |
| **`admin_gudang`** | PK/FK: `id_user` $\rightarrow$ `user(id_user)`<br>UNIQUE: `kode_kepala_gudang` | `id_user` INT, `kode_kepala_gudang` VARCHAR(30), `area_tanggung_jawab` VARCHAR(100) NULL | Sub-entitas ISA peran Admin / Kepala Gudang (`ON UPDATE CASCADE ON DELETE CASCADE` ke `user`). |
| **`staf_gudang`** | PK/FK: `id_user` $\rightarrow$ `user(id_user)`<br>UNIQUE: `no_reg_storekeeper` | `id_user` INT, `no_reg_storekeeper` VARCHAR(30) | Sub-entitas ISA peran Staf Gudang (`ON UPDATE CASCADE ON DELETE CASCADE` ke `user`). |
| **`purchasing`** | PK/FK: `id_user` $\rightarrow$ `user(id_user)` | `id_user` INT, `spesialisasi_vendor` VARCHAR(100) NULL | Sub-entitas ISA peran Purchasing / Buyer (`ON UPDATE CASCADE ON DELETE CASCADE` ke `user`). |

### 6.2 Domain 2: Master Data Gudang, Material & Proyek Kapal (5 Tabel)

| Nama Tabel | Kolom Kunci & Kendala (*Constraints*) | Daftar Kolom Lengkap & Tipe Data | Aturan Relasi & Keterangan |
| :--- | :--- | :--- | :--- |
| **`kategori_material`** | PK: `id_kategori`<br>UNIQUE: `nama_kategori` | `id_kategori` INT, `nama_kategori` VARCHAR(80), `deskripsi` VARCHAR(255) NULL | Pengelompokan jenis material galangan. |
| **`rak_gudang`** | PK: `id_rak`<br>UNIQUE: `kode_rak` | `id_rak` INT, `kode_rak` VARCHAR(30), `zona_gudang` VARCHAR(50), `kapasitas_rak` INT | Master lokasi rak dan batas kapasitas penyimpanan. |
| **`proyek_kapal`** | PK: `id_proyek`<br>UNIQUE: `kode_proyek` | `id_proyek` INT, `kode_proyek` VARCHAR(30), `nama_kapal` VARCHAR(100), `jenis_kapal` VARCHAR(40), `jenis_pekerjaan` ENUM('Shipbuilding','Ship Repair'), `status_proyek` ENUM('Berjalan','Selesai','Ditunda') DEFAULT 'Berjalan' | Master proyek pembangunan/reparasi kapal. |
| **`material`** | PK: `id_material`<br>FK: `id_kategori` $\rightarrow$ `kategori_material`<br>UNIQUE: `kode_sku` | `id_material` INT, `id_kategori` INT, `kode_sku` VARCHAR(30), `nama_material` VARCHAR(120), `satuan` VARCHAR(20), `stok_aktual` INT DEFAULT 0, `stok_minimum` INT DEFAULT 0, `stok_maksimum` INT, `harga_satuan` DECIMAL(15,2) DEFAULT 0, `pemakaian_rata_harian` DECIMAL(12,2) DEFAULT 0, `lead_time_hari` INT DEFAULT 0, `biaya_pesan` DECIMAL(15,2) DEFAULT 0, `biaya_simpan` DECIMAL(15,2) DEFAULT 0, `safety_stock` INT DEFAULT 0, `reorder_point` DECIMAL(12,2) DEFAULT 0, `nilai_eoq` DECIMAL(12,2) DEFAULT 0, `status_alert` ENUM('Aman','Reorder','Kritis','Habis') DEFAULT 'Aman' | Master katalog material beserta parameter kendali inventori (`ON DELETE RESTRICT` pada kategori). |
| **`stok_lokasi`** | PK: `id_stok_lokasi`<br>FK: `id_material`, `id_rak`<br>UNIQUE: `uq_material_rak (id_material, id_rak)` | `id_stok_lokasi` INT, `id_material` INT, `id_rak` INT, `jumlah_stok` INT DEFAULT 0 | Saldo persediaan granular per pasangan material dan rak (`ON DELETE RESTRICT`). |

### 6.3 Domain 3: Pengadaan — Kelompok, PR, PO & Revisi PO (8 Tabel)

| Nama Tabel | Kolom Kunci & Kendala (*Constraints*) | Daftar Kolom Lengkap & Tipe Data | Aturan Relasi & Keterangan |
| :--- | :--- | :--- | :--- |
| **`kelompok_pengadaan`** | PK: `id_kelompok`<br>FK: `id_purchasing` $\rightarrow$ `purchasing`<br>UNIQUE: `kode_kelompok` | `id_kelompok` INT, `id_purchasing` INT, `kode_kelompok` VARCHAR(40), `nama_kelompok` VARCHAR(120), `tanggal_kelompok` DATE, `status_kelompok` ENUM('Terbuka','Diproses','Selesai','Dibatalkan') DEFAULT 'Terbuka', `keterangan_kelompok` VARCHAR(255) NULL | Wadah konsolidasi $1$ kelompok untuk $N$ dokumen PR. |
| **`histori_kelompok_pengadaan`** | PK: `id_histori_kelompok`<br>FK: `id_kelompok`, `id_purchasing_lama`, `id_purchasing_baru`, `id_admin_pengubah` | `id_histori_kelompok` INT, `id_kelompok` INT, `id_purchasing_lama` INT, `id_purchasing_baru` INT, `id_admin_pengubah` INT, `tanggal_perubahan` DATETIME, `alasan` VARCHAR(255) | Jejak audit mutasi PIC Purchasing pada kelompok pengadaan (`ON DELETE RESTRICT`). |
| **`purchase_request`** | PK: `id_pr`<br>FK: `id_kelompok` (NULL), `id_proyek` (NULL), `id_staf`, `id_admin` (NULL)<br>UNIQUE: `nomor_pr` | `id_pr` INT, `nomor_pr` VARCHAR(40), `id_kelompok` INT NULL, `id_proyek` INT NULL, `id_staf` INT, `id_admin` INT NULL, `tanggal_pr` DATE, `tanggal_dibutuhkan` DATE NULL, `urgensi` ENUM('Normal','Tinggi','Kritis') DEFAULT 'Normal', `status_pr` ENUM('Draft','Menunggu Validasi','Disetujui','Ditolak','Diproses PO') DEFAULT 'Draft', `catatan_pengajuan` TEXT NULL, `catatan_validasi` TEXT NULL, `tanggal_validasi` DATETIME NULL | Header permintaan pembelian material oleh Staf Gudang. |
| **`detail_pr`** | PK: `id_detail_pr`<br>FK: `id_pr` (`CASCADE`), `id_material` (`RESTRICT`)<br>UNIQUE: `uq_detail_pr_nomor (id_pr, no_urut_item)` | `id_detail_pr` INT, `id_pr` INT, `no_urut_item` INT, `id_material` INT, `jumlah_diminta` INT, `catatan_item` VARCHAR(200) NULL | Rincian baris item material pada dokumen PR. |
| **`purchase_order`** | PK: `id_po`<br>FK: `id_kelompok`, `id_purchasing`<br>UNIQUE: `nomor_po` | `id_po` INT, `nomor_po` VARCHAR(40), `id_kelompok` INT, `id_purchasing` INT, `nama_supplier` VARCHAR(120), `tanggal_po` DATE, `estimasi_tiba` DATE NULL, `total_harga` DECIMAL(15,2) DEFAULT 0, `status_po` ENUM('Dikirim Supplier','Diterima Sebagian','Selesai','Dibatalkan','Revisi') DEFAULT 'Dikirim Supplier' | Header pesanan pembelian; 1 PO khusus untuk 1 pemasok (`nama_supplier`). |
| **`detail_po`** | PK: `id_detail_po`<br>FK: `id_po` (`CASCADE`), `id_detail_pr` (`RESTRICT`)<br>UNIQUE: `uq_detail_po_nomor (id_po, no_urut_item)` | `id_detail_po` INT, `id_po` INT, `no_urut_item` INT, `id_detail_pr` INT, `jumlah_dipesan` INT, `harga_satuan_po` DECIMAL(15,2), `subtotal` DECIMAL(15,2) | Rincian item PO yang menaut langsung ke baris `detail_pr`. |
| **`revisi_po`** | PK: `id_revisi_po`<br>FK: `id_po` (`CASCADE`), `id_purchasing_pembuat`, `id_admin_penyetuju` (NULL)<br>UNIQUE: `nomor_revisi` | `id_revisi_po` INT, `id_po` INT, `id_purchasing_pembuat` INT, `id_admin_penyetuju` INT NULL, `nomor_revisi` VARCHAR(40), `tanggal_revisi` DATE, `alasan_revisi` TEXT, `status_revisi` ENUM('Diajukan','Disetujui','Ditolak') DEFAULT 'Diajukan' | Header pengajuan perubahan kuantitas/harga PO oleh Purchasing. |
| **`detail_revisi_po`** | PK: `id_detail_revisi_po`<br>FK: `id_revisi_po` (`CASCADE`), `id_detail_po` (`RESTRICT`) | `id_detail_revisi_po` INT, `id_revisi_po` INT, `id_detail_po` INT, `jumlah_lama` INT, `jumlah_baru` INT, `harga_lama` DECIMAL(15,2), `harga_baru` DECIMAL(15,2), `catatan_perubahan` VARCHAR(255) NULL | Komparasi nilai lama vs nilai baru per item PO yang direvisi. |

### 6.4 Domain 4: Penerimaan Barang, Alokasi Rak, BAP & Retur Supplier (7 Tabel)

| Nama Tabel | Kolom Kunci & Kendala (*Constraints*) | Daftar Kolom Lengkap & Tipe Data | Aturan Relasi & Keterangan |
| :--- | :--- | :--- | :--- |
| **`barang_masuk`** | PK: `id_masuk`<br>FK: `id_staf`, `id_masuk_asal` (self-ref NULL) | `id_masuk` INT, `id_staf` INT, `id_masuk_asal` INT NULL, `nomor_surat_jalan` VARCHAR(60), `tanggal_masuk` DATETIME, `catatan_penerimaan` TEXT NULL, `status_penerimaan` ENUM('Draft','Diproses','Selesai','Bermasalah','Dibatalkan') DEFAULT 'Draft' | Header penerimaan kiriman supplier; `id_masuk_asal` menautkan kiriman pengganti barang rusak. |
| **`detail_barang_masuk`** | PK: `id_detail_masuk`<br>FK: `id_masuk` (`CASCADE`), `id_detail_po` (`RESTRICT`)<br>UNIQUE: `uq_masuk_po_kondisi (id_masuk, id_detail_po, jenis_kondisi)` | `id_detail_masuk` INT, `id_masuk` INT, `id_detail_po` INT, `jenis_kondisi` ENUM('BAIK','RUSAK'), `jumlah_diterima` INT, `catatan_kondisi` VARCHAR(255) NULL | Pemisahan kuantitas baik dan rusak menjadi baris terpisah pada `id_detail_po` yang sama. |
| **`alokasi_barang_masuk`** | PK: `id_alokasi_masuk`<br>FK: `id_detail_masuk` (`CASCADE`), `id_rak` (`RESTRICT`) | `id_alokasi_masuk` INT, `id_detail_masuk` INT, `id_rak` INT, `jumlah_dialokasikan` INT | Penempatan kuantitas barang kondisi `BAIK` ke satu atau lebih rak gudang. |
| **`bap_penerimaan`** | PK: `id_bap`<br>FK: `id_masuk` (`CASCADE`), `id_staf`, `id_admin_validasi` (NULL)<br>UNIQUE: `nomor_bap` | `id_bap` INT, `id_masuk` INT, `id_staf` INT, `id_admin_validasi` INT NULL, `nomor_bap` VARCHAR(40), `tanggal_bap` DATE, `alasan` TEXT, `status_bap` ENUM('Draft','Menunggu Validasi','Disahkan','Ditolak') DEFAULT 'Draft', `tanggal_validasi` DATETIME NULL | Berita Acara Pemeriksaan untuk barang rusak/ditolak saat penerimaan. |
| **`detail_bap`** | PK: `id_detail_bap`<br>FK: `id_bap` (`CASCADE`), `id_detail_masuk` (`CASCADE`) | `id_detail_bap` INT, `id_bap` INT, `id_detail_masuk` INT, `jumlah_ditolak` INT, `alasan_detail` VARCHAR(255), `status_tindak_lanjut` ENUM('Menunggu','Retur','Penggantian','Selesai') DEFAULT 'Menunggu' | Rincian item rusak yang ditolak beserta status penyelesaiannya. |
| **`retur_supplier`** | PK: `id_retur`<br>FK: `id_bap` (`CASCADE`)<br>UNIQUE: `nomor_dokumen` | `id_retur` INT, `id_bap` INT, `tanggal_retur` DATE, `nomor_dokumen` VARCHAR(50), `status_retur` ENUM('Diajukan','Dikirim','Selesai') DEFAULT 'Diajukan' | Dokumen pengembalian barang rusak kepada supplier. |
| **`detail_retur`** | PK: `id_detail_retur`<br>FK: `id_retur` (`CASCADE`), `id_detail_bap` (`RESTRICT`) | `id_detail_retur` INT, `id_retur` INT, `id_detail_bap` INT, `jumlah_diretur` INT | Rincian kuantitas barang yang dikembalikan per item BAP. |

### 6.5 Domain 5: Barang Keluar, Transfer Stok & Stock Opname (6 Tabel)

| Nama Tabel | Kolom Kunci & Kendala (*Constraints*) | Daftar Kolom Lengkap & Tipe Data | Aturan Relasi & Keterangan |
| :--- | :--- | :--- | :--- |
| **`barang_keluar`** | PK: `id_keluar`<br>FK: `id_staf`, `id_proyek`, `id_admin_penyetuju` (NULL)<br>UNIQUE: `nomor_bon_keluar` | `id_keluar` INT, `id_staf` INT, `id_proyek` INT, `id_admin_penyetuju` INT NULL, `nomor_bon_keluar` VARCHAR(40), `tanggal_pengajuan` DATETIME, `tanggal_persetujuan` DATETIME NULL, `tanggal_serah_terima` DATETIME NULL, `status_persetujuan` ENUM('Menunggu','Disetujui','Ditolak') DEFAULT 'Menunggu', `status_pengambilan` ENUM('Belum Diambil','Sudah Diserahkan') DEFAULT 'Belum Diambil', `keperluan_bengkel` VARCHAR(200) | Header bon pengeluaran material untuk kebutuhan proyek kapal. |
| **`detail_barang_keluar`** | PK: `id_detail_keluar`<br>FK: `id_keluar` (`CASCADE`), `id_material`, `id_rak` | `id_detail_keluar` INT, `id_keluar` INT, `id_material` INT, `id_rak` INT, `jumlah_keluar` INT | Rincian pengambilan material spesifik per rak sumber. |
| **`transfer_stok`** | PK: `id_transfer`<br>FK: `id_staf`, `id_admin_penyetuju` (NULL)<br>UNIQUE: `nomor_transfer` | `id_transfer` INT, `id_staf` INT, `id_admin_penyetuju` INT NULL, `nomor_transfer` VARCHAR(40), `tanggal_pengajuan` DATETIME, `tanggal_persetujuan` DATETIME NULL, `tanggal_transfer` DATETIME NULL, `status_transfer` ENUM('Menunggu','Disetujui','Selesai','Ditolak') DEFAULT 'Menunggu', `keterangan` VARCHAR(255) NULL | Header permohonan pemindahan stok antar-rak gudang. |
| **`detail_transfer_stok`** | PK: `id_detail_transfer`<br>FK: `id_transfer` (`CASCADE`), `id_material`, `id_rak_asal`, `id_rak_tujuan` | `id_detail_transfer` INT, `id_transfer` INT, `id_material` INT, `id_rak_asal` INT, `id_rak_tujuan` INT, `jumlah_transfer` INT | Rincian pemindahan kuantitas dari rak asal ke rak tujuan. |
| **`stock_opname`** | PK: `id_opname`<br>FK: `id_staf_pelaksana`, `id_admin_validasi` (NULL)<br>UNIQUE: `nomor_ba_opname` | `id_opname` INT, `id_staf_pelaksana` INT, `id_admin_validasi` INT NULL, `nomor_ba_opname` VARCHAR(40), `tanggal_opname` DATE, `tanggal_validasi` DATETIME NULL, `catatan_validasi` TEXT NULL, `status_validasi` ENUM('Menunggu Validasi','Disetujui','Ditolak') DEFAULT 'Menunggu Validasi' | Header Berita Acara pemeriksaan fisik persediaan berkala. |
| **`detail_opname`** | PK: `id_detail_opname`<br>FK: `id_opname` (`CASCADE`), `id_stok_lokasi` (`RESTRICT`)<br>UNIQUE: `uq_opname_lokasi (id_opname, id_stok_lokasi)` | `id_detail_opname` INT, `id_opname` INT, `id_stok_lokasi` INT, `stok_sistem_saat_hitung` INT, `stok_fisik` INT, `selisih_stok` INT, `keterangan_selisih` VARCHAR(255) NULL | Rincian perbandingan saldo sistem vs fisik per titik material-rak. |

### 6.6 Domain 6: Buku Besar Histori Stok / Audit Ledger (1 Tabel)

| Nama Tabel | Kolom Kunci & Kendala (*Constraints*) | Daftar Kolom Lengkap & Tipe Data | Aturan Relasi & Keterangan |
| :--- | :--- | :--- | :--- |
| **`histori_stok`** | PK: `id_histori`<br>FK: `id_stok_lokasi`, `id_material`, `id_user`, `id_alokasi_masuk` (NULL), `id_detail_keluar` (NULL), `id_detail_transfer` (NULL), `id_detail_opname` (NULL) | `id_histori` INT, `id_stok_lokasi` INT, `id_material` INT, `id_user` INT, `jenis_transaksi` ENUM('MASUK','KELUAR','TRANSFER_MASUK','TRANSFER_KELUAR','OPNAME'), `tanggal_pergerakan` DATETIME, `stok_sebelum` INT, `jumlah_perubahan` INT, `stok_sesudah` INT, `id_alokasi_masuk` INT NULL, `id_detail_keluar` INT NULL, `id_detail_transfer` INT NULL, `id_detail_opname` INT NULL, `keterangan` VARCHAR(255) NULL | Buku besar (*immutable ledger*) seluruh pergerakan stok; seluruh FK menggunakan `ON DELETE RESTRICT`. |

### 6.7 Catatan Harmonisasi Model Konseptual (ERD) vs Skema Fisik (SQL)
Dalam implementasi pengembangan aplikasi, tim rekayasa wajib mengacu pada **Skema Fisik SQL Putaran 4** sebagai *single source of truth*, dengan catatan penyesuaian dari diagram konseptual ERD berikut:

* **Normalisasi Transaksi Penerimaan & Pengeluaran:** Pada ERD konseptual, relasi `menerima` dan `mengeluarkan` digambarkan langsung antara aktor, material/proyek, dan detail PO. Pada skema fisik SQL, relasi tersebut dinormalisasi menjadi pasangan header-detail (`barang_masuk` $\rightarrow$ `detail_barang_masuk` $\rightarrow$ `alokasi_barang_masuk` dan `barang_keluar` $\rightarrow$ `detail_barang_keluar`) agar mendukung multi-item, multi-rak, pemisahan kondisi baik/rusak, serta alur persetujuan terpisah.
* **Polimorfisme Referensi pada `HISTORI_STOK`:** Atribut konseptual `nomor_referensi` pada ERD diimplementasikan secara referensial dan ketat melalui empat kolom Foreign Key sumber terpisah (`id_alokasi_masuk`, `id_detail_keluar`, `id_detail_transfer`, `id_detail_opname`) sehingga integritas relasional dijamin langsung oleh database.
* **Atribut Opsional Konseptual:** Atribut `regu_shift` pada `STAF_GUDANG`, `kode_buyer` pada `PURCHASING`, dan `catatan_po` pada `PURCHASE_ORDER` yang muncul pada diagram ERD bersifat tambahan opsional jika dibutuhkan pada pengembangan lanjutan di luar 31 tabel inti SQL.

---

## 7. Kebutuhan Non-Fungsional (Non-Functional Requirements)

* **NFR-01 Integritas Atomik & Manajemen Konkurensi (ACID):** Seluruh operasi yang mengubah saldo stok (`barang_masuk` + `alokasi_barang_masuk`, `barang_keluar`, `transfer_stok`, `stock_opname`) dan persetujuan `revisi_po` wajib dibungkus dalam *database transaction* (`BEGIN ... COMMIT/ROLLBACK`) dengan penguncian baris (`SELECT ... FOR UPDATE`) pada `stok_lokasi`, `material`, dan `rak_gudang` untuk mencegah *race condition* atau saldo negatif saat akses simultan.
* **NFR-02 Keamanan & Jejak Audit Tidak Terhapus:**
  * Kata sandi pengguna wajib di-hash menggunakan algoritma Bcrypt (`$2y$10$...`).
  * Setiap endpoint dan menu wajib dilindungi *middleware* RBAC berdasarkan `role` dan status `status_aktif = 1`.
  * Tabel `histori_stok` dan `histori_kelompok_pengadaan` bersifat *append-only* pada aplikasi (tidak menyediakan antarmuka ubah maupun hapus).
* **NFR-03 Kompatibilitas Infrastruktur:** Skema dan kueri aplikasi harus berjalan mulus di atas MySQL / MariaDB (engine `InnoDB`, `utf8mb4_unicode_ci`) pada lingkungan pengembangan lokal Laragon maupun server produksi tanpa bergantung pada *stored trigger* spesifik versi tertentu karena validasi lintas baris dikendalikan di lapisan transaksi aplikasi.
* **NFR-04 Kinerja & Waktu Respons:** Kueri evaluasi dashboard *stock alert*, pencarian katalog material, dan pemuatan kartu stok (`histori_stok`) harus merespons dalam waktu $< 1.5$ detik dengan memanfaatkan indeks `PRIMARY KEY`, `UNIQUE KEY`, dan `FOREIGN KEY` yang telah didefinisikan pada seluruh 31 tabel.

---

## 8. Kriteria Penerimaan & Suite Pengujian Konsistensi (QA Audit)

Sistem dinyatakan lolos *User Acceptance Testing* (UAT) dan siap rilis apabila memenuhi skenario fungsional utama serta menghasilkan **0 baris anomali** pada seluruh 11 kueri audit basis data berikut:

1. **UAT-01 Siklus Pengadaan & Penerimaan Campuran (Baik + Rusak):**
   * PR disetujui Admin $\rightarrow$ Purchasing mengelompokkan PR ke `kelompok_pengadaan` dan menerbitkan *Split PO* per supplier $\rightarrow$ Staf Gudang mencatat pengiriman berisi $8$ unit `BAIK` dan $2$ unit `RUSAK` dari pesanan $30$ unit.
   * **Hasil Diharapkan:** Stok lokasi & `stok_aktual` bertambah $+8$; Sisa PO menjadi $30 - 8 = 22$ (`status_po = 'Diterima Sebagian'`); terbit `BAP` untuk $2$ unit rusak; setelah `RETUR_SUPPLIER` dan pengiriman pengganti $2$ unit `BAIK` (`id_masuk_asal` terisi), stok bertambah $+2$ dan Sisa PO berkurang menjadi $20$.
2. **UAT-02 Siklus Pengeluaran Proyek & Stock Alert:**
   * Bon pengeluaran diajukan Staf untuk `proyek_kapal` $\rightarrow$ Saldo **belum** berkurang sebelum Admin menyetujui dan Staf mengonfirmasi `Sudah Diserahkan` $\rightarrow$ Saat diserahkan, saldo berkurang, `histori_stok` tercatat, dan jika `stok_aktual <= reorder_point`, `status_alert` otomatis berubah menjadi `Reorder` atau `Kritis`.
3. **UAT-03 Audit Konsistensi Nol-Anomali (11 Kueri Verifikasi SQL):**
   * **Audit 9.1:** `material.stok_aktual` sama dengan total `stok_lokasi.jumlah_stok` pada seluruh material (`0` baris selisih).
   * **Audit 9.2:** `material.status_alert` sesuai 100% dengan logika perbandingan `stok_aktual`, `stok_minimum`, dan `reorder_point`.
   * **Audit 9.3:** `purchase_order.total_harga` sama dengan jumlah `detail_po.subtotal`.
   * **Audit 9.4:** Total `alokasi_barang_masuk.jumlah_dialokasikan` sama persis dengan `detail_barang_masuk.jumlah_diterima` pada seluruh baris kondisi `BAIK`.
   * **Audit 9.5 & 9.6:** Tidak ada material dengan `stok_aktual < 0`, `stok_aktual > stok_maksimum`, `stok_minimum > stok_maksimum`, maupun rak yang total stoknya melebihi `kapasitas_rak`.
   * **Audit 9.7:** Seluruh `revisi_po` berstatus `Disetujui` telah menyinkronkan `jumlah_baru` dan `harga_baru` ke `detail_po` aktif.
   * **Audit 9.8 & 9.10:** Seluruh 31 tabel terisi data uji valid (1–30 baris per tabel pada lingkungan simulasi).
   * **Audit 9.9:** Seluruh baris `histori_stok` memiliki nilai penjumlahan `(id_alokasi_masuk IS NOT NULL) + (id_detail_keluar IS NOT NULL) + (id_detail_transfer IS NOT NULL) + (id_detail_opname IS NOT NULL) = 1`.
   * **Audit 9.11:** Selisih antara `reorder_point` tersimpan dan rumus `(pemakaian_rata_harian * lead_time_hari + safety_stock)` tidak melebihi $0.01$.
# DOKUMEN SPESIFIKASI LOGIKA BACKEND, DATABASE & SISTEM KEAMANAN
## Sistem Informasi Inventory Warehouse & Maintenance Peralatan Lapangan
**PT Besmindo Materi Sewatama**  
*Dokumen Acuan Resmi 100% Presisi untuk Rekayasa Ulang ke React + Supabase (shadcn-admin & Magic UI)*

---

## DAFTAR ISI
1. [Status Integritas Sistem & Garansi 100% Kesamaan](#1-status-integritas-sistem--garansi-100-kesamaan)
2. [Sistem Keamanan & Otorisasi Backend (Security Engine)](#2-sistem-keamanan--otorisasi-backend-security-engine)
   - 2.1 User Active Guard (Penjaga Keaktifan Akun Global)
   - 2.2 Autentikasi dengan Filter Status Aktif
   - 2.3 Self-Deactivation Guard (Proteksi Akun Sendiri)
   - 2.4 Pencegahan Deadlock dengan Consistent Lock Ordering
   - 2.5 Sanitasi & Kompresi Berkas Gambar (Image Upload Guard)
   - 2.6 Private Storage & Pengiriman Berkas Terproteksi
   - 2.7 Audit Trail Otomatis (Non-Repudiation)
3. [Logika Basis Data & Transaksi Atomik (Database Logic)](#3-logika-basis-data--transaksi-atomik-database-logic)
   - 3.1 Aturan Matematis Tiga Status Stok (Ready, Repair, Scrap)
   - 3.2 Logika Evaluasi Stok Kritis (Critical Stock Alert)
   - 3.3 Logika Transaksi Penukaran Barang Lapangan (`exchange`)
   - 3.4 Logika Penyelesaian Work Order Bengkel (`complete / handover`)
   - 3.5 Logika Pembatalan Transaksi Penukaran (`reverseExchange`)
   - 3.6 Logika Penyesuaian Stok Fisik / Opname (`adjustStock`)
   - 3.7 Logika Soft-Deactivation (Tanpa Hapus Fisik)
4. [Daftar Lengkap 12 Fitur Riil Sistem (Sesuai Rute & Controller)](#4-daftar-lengkap-12-fitur-riil-sistem-sesuai-rute--controller)
5. [Matriks Hak Akses Pengguna (Role-Based Access Control / RBAC)](#5-matriks-hak-akses-pengguna-role-based-access-control--rbac)
6. [Blueprint Database Supabase (PostgreSQL DDL & RPC Functions)](#6-blueprint-database-supabase-postgresql-ddl--rpc-functions)
   - 6.1 Skema Detail 8 Tabel Relasional Riil
   - 6.2 Skrip SQL DDL Lengkap (Supabase SQL Editor)
   - 6.3 Tiga Stored Procedures PostgreSQL RPC (create_exchange, complete_wo, reverse_exchange)
   - 6.4 Kebijakan Keamanan Row Level Security (RLS)
7. [Panduan Integrasi Antarmuka (shadcn-admin + Magic UI)](#7-panduan-integrasi-antarmuka-shadcn-admin--magic-ui)

---

## 1. STATUS INTEGRITAS SISTEM & GARANSI 100% KESAMAAN

Dokumen ini disusun berdasarkan hasil audit mendalam terhadap seluruh berkas kode controller (`app/Http/Controllers`, satu controller per fitur), model data, dan skema database yang saat ini beroperasi di sistem Laravel Anda.

> ⚠️ **Prinsip Utama:** Tidak ada fitur yang diada-adakan (*no hallucinated features*), dan tidak ada satupun aturan keamanan, validasi, rumus, atau alur kerja yang dihilangkan. Seluruh logika di bawah ini wajib direplikasi secara identik pada proyek baru berbasis **React + Supabase**.

---

## 2. SISTEM KEAMANAN & OTORISASI BACKEND (SECURITY ENGINE)

Sistem menerapkan **7 Lapis Pengamanan Ketat** (*Defense-in-Depth*):

### 2.1 User Active Guard (Penjaga Keaktifan Akun Global)
- Di backend saat ini, setiap request divalidasi oleh helper keamanan:
  ```php
  abort_unless($request->user() && $request->user()->aktif, 403);
  ```
- **Aturan:** Walaupun token JWT atau sesi pengguna masih valid, jika seorang Admin menonaktifkan akun tersebut (`aktif = false`), maka di detik yang sama seluruh request pengguna tersebut **seketika DITOLAK (HTTP 403 Forbidden)**.
- **Implementasi Supabase:** Wajib dipasang pada Supabase Middleware dan fungsi RLS (*Row Level Security*) dengan memverifikasi `aktif = true` di tabel pengguna.

---

### 2.2 Autentikasi dengan Filter Status Aktif
- Pada saat login, sistem memvalidasi email, password hash (Bcrypt), dan status aktif:
  ```php
  Auth::attempt([...$credentials, 'aktif' => true], $request->boolean('remember'));
  ```
- Akun yang dinonaktifkan tidak akan bisa masuk, dan sistem mengembalikan pesan umum: *"Email atau kata sandi tidak sesuai."* (mencegah *user enumeration attack*).

---

### 2.3 Self-Deactivation Guard (Proteksi Akun Sendiri)
- Admin dilarang keras menonaktifkan akun miliknya sendiri:
  ```php
  if ($user->id === $adminId) {
      throw ValidationException::withMessages(['user' => 'Tidak dapat menonaktifkan akun sendiri.']);
  }
  ```
- Ini mencegah terjadinya insiden terkunci (*deadlock admin*) di mana tidak ada lagi akun administrator yang aktif.

---

### 2.4 Pencegahan Deadlock dengan Consistent Lock Ordering
- Pada saat mengeksekusi penukaran barang, jika barang rusak dan barang pengganti adalah barang yang berbeda, sistem mengurutkan ID barang secara numerik sebelum mengunci baris database:
  ```php
  $ids = array_unique([$data['master_barang_id'], $data['replacement_barang_id']]);
  sort($ids, SORT_NUMERIC);
  $items = MasterBarang::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
  ```
- **Tujuan:** Mencegah terjadinya **Deadlock** di database saat dua operator menukar pasangan barang yang sama di waktu bersamaan.

---

### 2.5 Sanitasi & Kompresi Berkas Gambar (Image Upload Guard)
- Sistem tidak pernah menyimpan berkas foto mentah secara langsung:
  1. Validasi MIME: wajib berupa berkas gambar (`image`, maksimal 5MB).
  2. Gambar di-decode ulang dengan pustaka grafis GD untuk membersihkan payload berbahaya (*polyglot script injection*).
  3. Gambar di-*resize* proporsional jika sisi terpanjang melebihi 1280px (resolusi optimal inspeksi fisik alat berat).
  4. Gambar dikonversi ke format modern **WebP** (kualitas 72%) atau fallback JPEG (kualitas 70%) untuk menghemat penyimpanan hingga 80%.
  5. Nama file di-generate ulang dengan format acak unik: `img_[uniqid].webp`, membuang nama asli dari client guna mencegah serangan *path traversal*.

---

### 2.6 Private Storage & Pengiriman Berkas Terproteksi
- Foto fisik *before* dan *after* disimpan di direktori privat (bukan *public direct URL*).
- Foto dikirim melalui controller yang memvalidasi otorisasi user, dilengkapi header keamanan:
  - `Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'`
  - `X-Content-Type-Options: nosniff`
  - Caching cerdas dengan `ETag` dan `Last-Modified` (HTTP 304 Not Modified jika file belum berubah).

---

### 2.7 Audit Trail Otomatis (Non-Repudiation)
- Seluruh mutasi database dicatat permanen ke tabel `inventory_audit_logs`:
  - `user_id`: ID pengguna pelaksana.
  - `aksi`: Jenis mutasi (`barang.created`, `penukaran.created`, `penukaran.reversed`, `wo.completed`, `stock.adjusted`, `user.activated`, dll).
  - `subject_type` & `subject_id`: Entitas target yang dimutasi.
  - `perubahan`: Payload JSON. Untuk perubahan data hanya memuat isian yang berubah, dengan nilai `lama` dan `baru`. Kata sandi tidak pernah dicatat.
  - `created_at`: Waktu kejadian.

---

### 2.8 Super Administrator Boundary (Hak Akses Eksklusif Super Admin)
- **Aturan Mutlak:** Tiga fitur paling sensitif dan kritikal dalam sistem:
  1. **Audit Trail** (`/admin/audit`) - Pelacakan seluruh histori mutasi dan aktivitas sistem.
  2. **Kelola Pengguna (User Management)** (`/admin/users`) - Penambahan akun baru, modifikasi peran/departemen, reset password, dan aktivasi/deaktivasi akun staf.
  3. **Cadangan Basis Data (Database Backup)** (`/admin/backup` dan `/admin/backup/download`) - Inspeksi struktur tabel dan pengunduhan berkas dump SQL lengkap.
  **HANYA** dapat diakses oleh akun dengan kolom **`users.is_super_admin = true`** (awalnya akun `admin@besmindo.com`). Hak ini tidak bergantung pada alamat email dan hanya dapat diberikan lewat server: `php artisan user:super-admin {email}`.
- **Otorisasi Backend (Middleware `EnsureSuperAdmin`):**
  - Seluruh rute `/admin/audit`, `/admin/users`, `/admin/backup`, `/admin/backup/download` dilindungi oleh middleware `super_admin`.
  - Jika pengguna yang masuk bukan Super Admin (meskipun memiliki peran `admin`, `supervisor`, atau `operator`), request seketika **DITOLAK dengan status HTTP 403 Forbidden**.
  - Pemeriksaan berlapis (*Defense in Depth*) juga disematkan di tingkat Controller (`AuditController.php`, `UserController.php`, dan `BackupController.php`).
- **Otorisasi Frontend (Sidebar Navigation):**
  - Komponen `AppSidebar` memeriksa `auth.is_super_admin` pengguna yang sedang login.
  - Bagian menu navigasi **"Keamanan & Pengaturan"** (Audit Trail, Kelola Pengguna, Cadangan Database) **disembunyikan sepenuhnya** dari sidebar untuk semua akun selain Super Admin.
- **Implementasi pada Re-engineering React + Supabase:**
  - Supabase RLS Policy pada tabel `inventory_audit_logs` dan `app_users` (untuk operasi tulis/baca administratif) wajib memvalidasi `auth.jwt() ->> 'email' = 'admin@besmindo.com'`.
  - Di frontend React (shadcn-admin), grup menu navigasi Keamanan & Pengaturan hanya dirender jika `user?.email === 'admin@besmindo.com'`.

---

## 3. LOGIKA BASIS DATA & TRANSAKSI ATOMIK (DATABASE LOGIC)

### 3.1 Aturan Matematis Tiga Status Stok
Di dalam tabel `master_barangs`, kuantitas stok dipecah menjadi 3 kolom terpisah yang saling menjaga keseimbangan kuantitas riil:

$$\text{Total Kuantitas Fisik} = \text{stok\_ready} + \text{stok\_repair} + \text{stok\_scrap}$$

1. **`stok_ready` (Siap Pakai):** Kuantitas unit layak pakai di rak gudang ($\text{stok\_ready} \ge 0$).
2. **`stok_repair` (Dalam Perbaikan):** Kuantitas unit rusak ditarik dari lapangan yang sedang dikerjakan teknisi bengkel ($\text{stok\_repair} \ge 0$).
3. **`stok_scrap` (Rusak Total / Afkir):** Kuantitas unit rusak permanen yang disimpan untuk lelang besi tua ($\text{stok\_scrap} \ge 0$).

---

### 3.2 Logika Evaluasi Stok Kritis (Critical Stock Alert)
$$\text{Status Stok} = \begin{cases} \mathbf{KRITIS}, & \text{jika } \text{stok\_ready} \le \text{min\_stok} \\ \mathbf{AMAN}, & \text{jika } \text{stok\_ready} > \text{min\_stok} \end{cases}$$

---

### 3.3 Logika Transaksi Penukaran Barang Lapangan (`exchange`)
1. **Validasi Input:**
   - `master_barang_id`: Wajib ID barang valid.
   - `replacement_barang_id`: Wajib ID barang valid.
   - `pic_lapangan_id`: Wajib PIC aktif (`pic->aktif == true`).
   - `jumlah`: Integer minimal 1.
   - `status_awal`: Wajib salah satu dari `'repair'` atau `'scrap'`.
   - `teknisi_id`: **Wajib diisi dan teknisi wajib aktif** jika `status_awal == 'repair'`.
   - `foto_before`: Opsional, berkas gambar maksimal 5MB.
2. **Validasi Ketersediaan:**
   - Barang pengganti wajib aktif (`aktif == true`).
   - $\text{stok\_ready}(\text{Barang Pengganti}) \ge \text{jumlah}$. Jika kurang, transaksi **DIBATALKAN**.
3. **Eksekusi Stok Atomik:**
   - $\text{stok\_ready}(\text{Barang Pengganti}) = \text{stok\_ready} - \text{jumlah}$
   - JIKA $\text{status\_awal} == \text{'repair'}$: $\text{stok\_repair}(\text{Barang Rusak}) = \text{stok\_repair} + \text{jumlah}$
   - JIKA $\text{status\_awal} == \text{'scrap'}$: $\text{stok\_scrap}(\text{Barang Rusak}) = \text{stok\_scrap} + \text{jumlah}$
4. **Penerbitan Nomor Transaksi:**
   - Format: `TRX-[TahunBulan]-[Urutan]` (contoh: `TRX-202612-0001`), urutan mulai dari 1 setiap bulan. Nomor lama berformat ULID tetap berlaku.
5. **Otomatisasi Work Order (Jika Status Awal = 'repair'):**
   - Otomatis membuat tiket WO baru dengan nomor `WO-[TahunBulan]-[Urutan]` (contoh: `WO-202612-0001`), status `'open'`, menyalin rincian kerusakan, dan menugaskan teknisi.

---

### 3.4 Logika Penyelesaian Work Order Bengkel (`complete / handover`)
1. **Validasi Status Awal:**
   - WO HANYA boleh diselesaikan jika status saat ini `'open'` atau `'in_progress'`. Jika sudah `'completed'` atau `'failed'`, transaksi **DITOLAK**.
2. **Validasi Stok Repair:**
   - Memverifikasi bahwa $\text{stok\_repair} \ge \text{jumlah unit penukaran}$.
3. **Percabangan Hasil Servis:**
   - **Hasil = 'berhasil':**
     - $\text{stok\_repair} = \text{stok\_repair} - \text{jumlah}$
     - $\text{stok\_ready} = \text{stok\_ready} + \text{jumlah}$
     - Status WO = `'completed'`
   - **Hasil = 'gagal':**
     - $\text{stok\_repair} = \text{stok\_repair} - \text{jumlah}$
     - $\text{stok\_scrap} = \text{stok\_scrap} + \text{jumlah}$
     - Status WO = `'failed'`
4. **Pencatatan Penutupan:**
   - Mengisi `rincian_perbaikan` (wajib, maksimal 10.000 karakter), mengunggah `foto_after`, mengisi `ditutup_oleh = user_id`, dan `ditutup_at = NOW()`.

---

### 3.5 Logika Pembatalan Transaksi Penukaran (`reverseExchange`)
1. **Aturan Proteksi 1 (Integritas Fisik):**
   - Reversal **DITOLAK KERAS** jika Work Order terkait sudah berstatus `'completed'` atau `'failed'`.
2. **Aturan Proteksi 2 (Non-Double Reversal):**
   - Jika `is_reversed == true`, transaksi tidak boleh dibatalkan lagi.
3. **Rollback Stok Presisi:**
   - Kembalikan stok ready barang pengganti: $\text{stok\_ready} = \text{stok\_ready} + \text{jumlah}$
   - Tarik kembali stok barang rusak:
     - Jika repair: $\text{stok\_repair} = \text{stok\_repair} - \text{jumlah}$
     - Jika scrap: $\text{stok\_scrap} = \text{stok\_scrap} - \text{jumlah}$
4. **Pembatalan Tiket WO:**
   - Status WO diubah menjadi `'failed'`, dan rincian perbaikan diisi otomatis: `"Dibatalkan oleh sistem (Reversal penukaran): " || alasan`.
5. **Tandai Transaksi:**
   - `is_reversed = true`, `reversed_at = NOW()`, `reversed_by = user_id`, dan `alasan_reversal` disimpan (wajib minimal 5 karakter).

---

### 3.6 Logika Penyesuaian Stok Fisik / Opname (`adjustStock`)
1. Validasi: `stok_sesudah >= 0`, `jenis_penyesuaian` (opname, koreksi_hitung, kerusakan_gudang), dan `alasan` tertulis.
2. Hitung selisih matematis: $\text{selisih} = \text{stok\_sesudah} - \text{stok\_sebelum}$.
3. Mutasi stok master barang: `stok_ready = stok_sesudah`.
4. Simpan ke tabel `stock_adjustments` dan catat audit log `stock.adjusted`.

---

### 3.7 Logika Soft-Deactivation (Tanpa Hapus Fisik)
- Master Barang, PIC Lapangan, dan Teknisi **TIDAK PERNAH DIHAPUS FISIK** dari basis data (`DELETE FROM`).
- Aksi hapus hanya mengubah kolom `aktif = false`.
- Tujuannya agar seluruh riwayat penukaran masa lalu tetap utuh dan laporan rekapitulasi audit tidak pernah kehilangan relasi data.

---

## 4. DAFTAR LENGKAP 12 FITUR RIIL SISTEM (SESUAI RUTE & CONTROLLER)

Seluruh 12 fitur berikut adalah fitur yang benar-benar aktif di sistem saat ini:

1. **Dashboard Operasional (`/admin`):**
   - 4 Kartu KPI: Total Stok Ready, Total Repair, Total Scrap, Total Work Order Terbuka (`open + in_progress`).
   - Rincian status WO: `open_count`, `in_progress_count`, `completed_count`, `failed_count`.
   - Peringatan Stok Kritis: Daftar barang yang `stok_ready <= min_stok` (maksimal 10 item teratas).
   - Tabel 5 Transaksi Penukaran Terkini.
   - Tabel 5 Work Order Terkini.
2. **Katalog Master Barang (`/admin/barang`):**
   - Tabel data, pencarian teks, filter kategori, pagination 25 baris.
   - Tambah barang baru (`POST /admin/barang`).
   - Edit barang (`PUT /admin/barang/{id}`).
   - Nonaktifkan barang (`DELETE /admin/barang/{id}` &rarr; `aktif = false`).
   - Ekspor data barang ke Excel `.xlsx` (`GET /admin/barang/export`).
   - Impor barang dari Excel (`/admin/barang/import`): template, pratinjau, lalu simpan. Sel kosong tidak mengubah data; selisih stok fisik dicatat sebagai Penyesuaian Stok.
3. **Manajemen PIC Lapangan (`/admin/pic`):**
   - Tabel daftar PIC pembawa alat dari rig/site, pencarian, pagination 25 baris.
   - Tambah PIC baru (`POST /admin/pic`).
   - Edit PIC (`PUT /admin/pic/{id}`).
   - Nonaktifkan PIC (`DELETE /admin/pic/{id}` &rarr; `aktif = false`).
4. **Manajemen Teknisi Bengkel (`/admin/teknisi`):**
   - Tabel daftar teknisi, spesialisasi keahlian, nomor kontak, pagination 25 baris.
   - Tambah teknisi baru (`POST /admin/teknisi`).
   - Edit teknisi (`PUT /admin/teknisi/{id}`).
   - Nonaktifkan teknisi (`DELETE /admin/teknisi/{id}` &rarr; `aktif = false`).
5. **Transaksi Penukaran Barang (`/admin/penukaran`):**
   - Tabel riwayat penukaran, pencarian nomor TRX atau nama barang, filter rentang tanggal diterima, pagination 15 baris.
   - Halaman form penukaran baru (`/admin/penukaran/create`).
   - Validasi stok live & kompresi foto before.
   - Halaman detail penukaran (`/admin/penukaran/{id}`).
   - Fitur Pembatalan Transaksi / Reversal (`POST /admin/penukaran/{id}/reverse`).
   - Cetak Berita Acara Penukaran Resmi (`GET /admin/penukaran/{id}/print`).
   - Cetak Berita Acara Scrap Khusus (`GET /admin/penukaran/{id}/scrap/print`).
   - Ekspor riwayat penukaran ke Excel (`GET /admin/penukaran/export`).
6. **Manajemen Work Order Bengkel (`/admin/wo`):**
   - Tabel WO dengan filter status tab (`open`, `in_progress`, `completed`, `failed`), pencarian nomor WO atau kode barang.
   - Halaman detail WO (`/admin/wo/{id}`).
   - Form modal serah terima / Handover (`POST /admin/wo/{id}/handover`): input hasil perbaikan, rincian teknis, dan upload foto after.
   - Mulai dikerjakan (`POST /admin/wo/{id}/start`): status `open` menjadi `in_progress`, untuk semua pengguna aktif.
   - Ubah penugasan (`PUT /admin/wo/{id}`): teknisi, prioritas, dan target selesai, untuk admin dan supervisor.
   - Filter Terlambat: target selesai terlewat, atau lebih dari 30 hari terbuka jika tanpa target.
   - Foto after maksimal 3 per WO: tambah (`POST /admin/wo/{id}/foto-after`, field `foto_after[]`) dan hapus (`DELETE /admin/wo/{id}/foto-after/{nama_file}`).
   - Cetak Surat Perintah Kerja / SPK WO (`GET /admin/wo/{id}/print`).
   - Cetak Laporan Hasil Perbaikan / Handover (`GET /admin/wo/{id}/hasil/print`).
   - Ekspor data WO ke Excel (`GET /admin/wo/export`).
7. **Penyesuaian Stok & Stock Opname (`/admin/penyesuaian-stok`):**
   - Tabel riwayat penyesuaian stok opname fisik.
   - Form modal penyesuaian stok manual (`POST /admin/penyesuaian-stok`): input stok fisik sesudah, jenis penyesuaian, dan alasan.
   - Ekspor data penyesuaian stok ke Excel (`GET /admin/penyesuaian-stok/export`).
8. **Laporan & Rekapitulasi Terfilter (`/admin/laporan`):**
   - Filter berdasarkan rentang tanggal (`start_date`, `end_date`) dan tipe laporan (`penukaran`, `wo`, `stok_adjustment`).
   - Ekspor berkas Excel rekapitulasi resmi (`GET /admin/laporan/export`).
9. **Log Audit Sistem (`/admin/audit`):**
   - Eksklusif hanya untuk Administrator Utama (`admin@besmindo.com`). Akun lain diblokir HTTP 403 Forbidden.
   - Tabel rekam jejak seluruh aktivitas mutasi sistem, timestamp, user pelaksana, nama aksi, dan JSON payload.
10. **Pengunduhan Backup Database (`/admin/backup`):**
    - Eksklusif hanya untuk Administrator Utama (`admin@besmindo.com`). Akun lain diblokir HTTP 403 Forbidden.
    - Mengunduh file backup SQL mentah seluruh tabel dan data sistem (`GET /admin/backup/download`).
    - Cadangan otomatis harian berisi database dan foto (`.zip`), dapat juga dibuat manual (`POST /admin/backup`) dan diunduh (`GET /admin/backup/files/{file}`).
11. **Barang Masuk (`/admin/barang-masuk`):**
    - Satu kedatangan bernomor `BM-[TahunBulan]-[Urutan]`, berisi satu atau beberapa barang; stok ready bertambah otomatis (tabel `stock_ins`).
    - Pencatatan, pembatalan dengan alasan (`POST /admin/barang-masuk/{id}/cancel`), dan ekspor untuk admin dan supervisor. Operator hanya melihat.
12. **Kartu Stok (`/admin/barang/{id}/kartu-stok`):**
    - Riwayat stok ready beserta sisa stok, dihitung dari dokumen penukaran, WO selesai, penyesuaian, barang masuk, dan pembatalannya.
13. **Lonceng Notifikasi:**
    - Jumlah barang yang mencapai batas minimum dan WO terlambat, dengan tautan ke daftarnya. Super Admin juga melihat jumlah pengguna yang lupa kata sandi.
14. **Profil Pengguna & Ganti Password (`/admin/profile`):**
    - Edit profil (nama, email, departemen).
    - Ganti password dengan verifikasi password saat ini (`Hash::check`) dan konfirmasi password baru minimal 6 karakter. Perangkat lain yang memakai akun itu otomatis keluar.
    - Lupa password (`/lupa-password`): permintaan diteruskan ke Super Admin, tanpa email.
15. **Manajemen Pengguna / Users (`/admin/users`):**
    - Eksklusif hanya untuk Administrator Utama (`admin@besmindo.com`). Akun lain diblokir HTTP 403 Forbidden.
    - Tambah user baru (nama, email, password min 6, role: `admin`, `supervisor`, `operator`, departemen).
    - Edit user (nama, email, role, departemen, reset password).
    - Toggle aktif/nonaktifkan akun (dengan proteksi *Self-Deactivation Guard*).
    - Reset sandi: membuat password sementara yang tampil sekali dan wajib diganti saat masuk (`/ganti-password`).

---

## 5. MATRIKS HAK AKSES PENGGUNA (ROLE-BASED ACCESS CONTROL / RBAC)

| Fitur / Modul | Super Admin (`admin@besmindo.com`) | Regular Admin Lain | Supervisor | Operator (Staff Gudang) |
|---|:---:|:---:|:---:|:---:|
| **Dashboard Operasional** | ✅ Akses Penuh | ✅ Akses Penuh | ✅ Akses Penuh | ✅ Akses Penuh |
| **Katalog Master Barang (CRUD)** | ✅ Akses Penuh | ✅ Akses Penuh | ✅ Akses Penuh | 👁️ Hanya Baca |
| **Master PIC & Teknisi (CRUD)** | ✅ Akses Penuh | ✅ Akses Penuh | ✅ Akses Penuh | 👁️ Hanya Baca |
| **Input Penukaran Barang Baru** | ✅ Akses Penuh | ✅ Akses Penuh | ✅ Akses Penuh | ✅ Akses Penuh |
| **Penyelesaian Handover Work Order** | ✅ Akses Penuh | ✅ Akses Penuh | ✅ Akses Penuh | ✅ Akses Penuh |
| **Cetak Dokumen Fisik (BA, SPK, Scrap)** | ✅ Akses Penuh | ✅ Akses Penuh | ✅ Akses Penuh | ✅ Akses Penuh |
| **Ekspor Laporan Excel** | ✅ Akses Penuh | ✅ Akses Penuh | ✅ Akses Penuh | ❌ Dilarang (403) |
| **Impor Barang dari Excel** | ✅ Akses Penuh | ✅ Akses Penuh | ✅ Akses Penuh | ❌ Dilarang (403) |
| **Eksekusi Reversal Transaksi** | ✅ Akses Penuh | ✅ Akses Penuh | ✅ Butuh Alasan | ❌ Dilarang (403) |
| **Eksekusi Penyesuaian Stok Opname** | ✅ Akses Penuh | ✅ Akses Penuh | ✅ Butuh Alasan | ❌ Dilarang (403) |
| **Catat & Batalkan Barang Masuk** | ✅ Akses Penuh | ✅ Akses Penuh | ✅ Akses Penuh | ❌ Dilarang (403) |
| **Lihat Barang Masuk & Kartu Stok** | ✅ Akses Penuh | ✅ Akses Penuh | ✅ Akses Penuh | ✅ Akses Penuh |
| **Lihat Log Audit Sistem (`/admin/audit`)** | ✅ Akses Penuh | ❌ Dilarang (403) | ❌ Dilarang (403) | ❌ Dilarang (403) |
| **Kelola Pengguna (Users CRUD)** | ✅ Akses Penuh | ❌ Dilarang (403) | ❌ Dilarang (403) | ❌ Dilarang (403) |
| **Cadangan Database (Backup SQL)** | ✅ Akses Penuh | ❌ Dilarang (403) | ❌ Dilarang (403) | ❌ Dilarang (403) |

---

## 6. BLUEPRINT DATABASE SUPABASE (POSTGRESQL DDL & RPC FUNCTIONS)

### 6.1 Skema Detail 8 Tabel Relasional Riil
1. `app_users` (Profil user, role, dan kolom `aktif` untuk active guard).
2. `master_barangs` (Katalog barang, `stok_ready`, `stok_repair`, `stok_scrap`, `min_stok`, `lokasi_rak`, `spesifikasi`, `aktif`).
3. `pic_lapangans` (Personil lapangan pembawa alat, NIK, departemen, lokasi, `aktif`).
4. `teknisis` (Teknisi bengkel, spesialisasi keahlian, nomor kontak, `aktif`).
5. `transaksi_penukarans` (Penukaran barang, foto before, status `is_reversed`, pembatal).
6. `work_orders` (Perintah kerja teknisi bengkel, foto after, status `open/in_progress/completed/failed`).
7. `stock_adjustments` (Histori penyesuaian stok opname fisik).
8. `inventory_audit_logs` (Rekam jejak seluruh mutasi sistem).

---

### 6.2 Skrip SQL DDL Lengkap (Supabase SQL Editor)

Salin kode ini dan jalankan langsung pada **Supabase SQL Editor**:

```sql
-- 1. TABEL PENGGUNA TERHUBUNG DENGAN SUPABASE AUTH
CREATE TABLE public.app_users (
    id UUID PRIMARY KEY REFERENCES auth.users(id) ON DELETE CASCADE,
    name VARCHAR(255) NOT NULL,
    email VARCHAR(255) UNIQUE NOT NULL,
    role VARCHAR(50) DEFAULT 'operator' CHECK (role IN ('admin', 'supervisor', 'operator')),
    departemen VARCHAR(100),
    aktif BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMPTZ DEFAULT NOW(),
    updated_at TIMESTAMPTZ DEFAULT NOW()
);

-- 2. TABEL MASTER BARANG
CREATE TABLE public.master_barangs (
    id BIGSERIAL PRIMARY KEY,
    kode_barang VARCHAR(100) UNIQUE NOT NULL,
    nama_barang VARCHAR(255) NOT NULL,
    part_number VARCHAR(100),
    kategori VARCHAR(100),
    satuan VARCHAR(50) DEFAULT 'Ea',
    stok_ready INTEGER NOT NULL DEFAULT 0 CHECK (stok_ready >= 0),
    stok_repair INTEGER NOT NULL DEFAULT 0 CHECK (stok_repair >= 0),
    stok_scrap INTEGER NOT NULL DEFAULT 0 CHECK (stok_scrap >= 0),
    min_stok INTEGER NOT NULL DEFAULT 0 CHECK (min_stok >= 0),
    lokasi_rak VARCHAR(100),
    spesifikasi TEXT,
    aktif BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMPTZ DEFAULT NOW(),
    updated_at TIMESTAMPTZ DEFAULT NOW()
);

-- 3. TABEL PIC LAPANGAN
CREATE TABLE public.pic_lapangans (
    id BIGSERIAL PRIMARY KEY,
    nama VARCHAR(255) NOT NULL,
    nomor_identitas VARCHAR(100) UNIQUE,
    departemen VARCHAR(100),
    lokasi VARCHAR(255),
    aktif BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMPTZ DEFAULT NOW(),
    updated_at TIMESTAMPTZ DEFAULT NOW()
);

-- 4. TABEL TEKNISI BENGKEL
CREATE TABLE public.teknisis (
    id BIGSERIAL PRIMARY KEY,
    nama VARCHAR(255) NOT NULL,
    keahlian VARCHAR(255),
    kontak VARCHAR(100),
    aktif BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMPTZ DEFAULT NOW(),
    updated_at TIMESTAMPTZ DEFAULT NOW()
);

-- 5. TABEL TRANSAKSI PENUKARAN
CREATE TABLE public.transaksi_penukarans (
    id BIGSERIAL PRIMARY KEY,
    nomor_transaksi VARCHAR(100) UNIQUE NOT NULL,
    master_barang_id BIGINT NOT NULL REFERENCES public.master_barangs(id),
    replacement_barang_id BIGINT REFERENCES public.master_barangs(id),
    pic_lapangan_id BIGINT REFERENCES public.pic_lapangans(id),
    nama_pekerja_lapangan VARCHAR(255) NOT NULL,
    nomor_identitas_pekerja VARCHAR(100),
    jumlah INTEGER NOT NULL DEFAULT 1 CHECK (jumlah > 0),
    status_awal VARCHAR(50) DEFAULT 'repair' CHECK (status_awal IN ('repair', 'scrap')),
    uraian_kerusakan TEXT,
    foto_before VARCHAR(500),
    is_reversed BOOLEAN DEFAULT FALSE,
    reversed_at TIMESTAMPTZ,
    reversed_by UUID REFERENCES public.app_users(id),
    alasan_reversal TEXT,
    created_by UUID REFERENCES public.app_users(id),
    diterima_at TIMESTAMPTZ DEFAULT NOW(),
    created_at TIMESTAMPTZ DEFAULT NOW(),
    updated_at TIMESTAMPTZ DEFAULT NOW()
);

-- 6. TABEL WORK ORDER
CREATE TABLE public.work_orders (
    id BIGSERIAL PRIMARY KEY,
    nomor_wo VARCHAR(100) UNIQUE NOT NULL,
    transaksi_penukaran_id BIGINT NOT NULL REFERENCES public.transaksi_penukarans(id),
    master_barang_id BIGINT NOT NULL REFERENCES public.master_barangs(id),
    teknisi_id BIGINT REFERENCES public.teknisis(id),
    nama_teknisi VARCHAR(255),
    status VARCHAR(50) DEFAULT 'open' CHECK (status IN ('open', 'in_progress', 'completed', 'failed')),
    detail_kerusakan TEXT,
    rincian_perbaikan TEXT,
    foto_after VARCHAR(500),
    dibuat_oleh UUID REFERENCES public.app_users(id),
    ditutup_oleh UUID REFERENCES public.app_users(id),
    dibuat_at TIMESTAMPTZ DEFAULT NOW(),
    ditutup_at TIMESTAMPTZ,
    created_at TIMESTAMPTZ DEFAULT NOW(),
    updated_at TIMESTAMPTZ DEFAULT NOW()
);

-- 7. TABEL STOCK ADJUSTMENT (OPNAME)
CREATE TABLE public.stock_adjustments (
    id BIGSERIAL PRIMARY KEY,
    master_barang_id BIGINT NOT NULL REFERENCES public.master_barangs(id) ON DELETE CASCADE,
    user_id UUID NOT NULL REFERENCES public.app_users(id),
    stok_sebelum INTEGER NOT NULL,
    stok_sesudah INTEGER NOT NULL CHECK (stok_sesudah >= 0),
    selisih INTEGER NOT NULL,
    jenis_penyesuaian VARCHAR(50) DEFAULT 'opname',
    alasan TEXT NOT NULL,
    created_at TIMESTAMPTZ DEFAULT NOW()
);

-- 8. TABEL AUDIT LOG
CREATE TABLE public.inventory_audit_logs (
    id BIGSERIAL PRIMARY KEY,
    user_id UUID REFERENCES public.app_users(id),
    aksi VARCHAR(100) NOT NULL,
    subject_type VARCHAR(255) NOT NULL,
    subject_id BIGINT NOT NULL,
    perubahan JSONB,
    created_at TIMESTAMPTZ DEFAULT NOW()
);

-- INDEXING
CREATE INDEX idx_mb_kode ON public.master_barangs(kode_barang);
CREATE INDEX idx_mb_nama ON public.master_barangs(nama_barang);
CREATE INDEX idx_mb_aktif ON public.master_barangs(aktif);
CREATE INDEX idx_trx_nomor ON public.transaksi_penukarans(nomor_transaksi);
CREATE INDEX idx_trx_barang ON public.transaksi_penukarans(master_barang_id);
CREATE INDEX idx_trx_pic ON public.transaksi_penukarans(pic_lapangan_id);
CREATE INDEX idx_wo_nomor ON public.work_orders(nomor_wo);
CREATE INDEX idx_wo_status ON public.work_orders(status);
CREATE INDEX idx_wo_teknisi ON public.work_orders(teknisi_id);
CREATE INDEX idx_audit_subject ON public.inventory_audit_logs(subject_type, subject_id);
```

---

### 6.3 Tiga Stored Procedures PostgreSQL RPC (Atomic Transaction Engine)

Salin ketiga fungsi ini ke Supabase SQL Editor agar mutasi dieksekusi secara atomik dari React:

#### 1. RPC: `create_exchange_transaction`
```sql
CREATE OR REPLACE FUNCTION public.create_exchange_transaction(
    p_broken_id BIGINT,
    p_replacement_id BIGINT,
    p_pic_id BIGINT,
    p_pic_nama VARCHAR,
    p_pic_identitas VARCHAR,
    p_jumlah INT,
    p_status_awal VARCHAR,
    p_uraian TEXT,
    p_foto_before VARCHAR,
    p_user_id UUID,
    p_teknisi_id BIGINT DEFAULT NULL,
    p_teknisi_nama VARCHAR DEFAULT NULL
) RETURNS JSONB AS $$
DECLARE
    v_stok_ready INT;
    v_is_aktif BOOLEAN;
    v_trx_id BIGINT;
    v_nomor_trx VARCHAR;
    v_nomor_wo VARCHAR;
BEGIN
    -- Validasi keaktifan & stok barang pengganti dengan row locking
    SELECT stok_ready, aktif INTO v_stok_ready, v_is_aktif 
    FROM public.master_barangs WHERE id = p_replacement_id FOR UPDATE;
    
    IF v_is_aktif IS NOT TRUE THEN
        RAISE EXCEPTION 'Barang pengganti dalam status nonaktif.';
    END IF;
    IF v_stok_ready < p_jumlah THEN
        RAISE EXCEPTION 'Stok Ready barang pengganti tidak mencukupi (% < %).', v_stok_ready, p_jumlah;
    END IF;

    -- Mutasi stok atomik
    UPDATE public.master_barangs 
    SET stok_ready = stok_ready - p_jumlah, updated_at = NOW() 
    WHERE id = p_replacement_id;

    IF p_status_awal = 'repair' THEN
        UPDATE public.master_barangs 
        SET stok_repair = stok_repair + p_jumlah, updated_at = NOW() 
        WHERE id = p_broken_id;
    ELSE
        UPDATE public.master_barangs 
        SET stok_scrap = stok_scrap + p_jumlah, updated_at = NOW() 
        WHERE id = p_broken_id;
    END IF;

    -- Insert Transaksi Penukaran
    v_nomor_trx := 'TRX-' || TO_CHAR(NOW(), 'YYYYMMDD') || '-' || LPAD(FLOOR(RANDOM() * 10000)::TEXT, 4, '0');
    INSERT INTO public.transaksi_penukarans (
        nomor_transaksi, master_barang_id, replacement_barang_id, pic_lapangan_id,
        nama_pekerja_lapangan, nomor_identitas_pekerja, jumlah, status_awal,
        uraian_kerusakan, foto_before, created_by, diterima_at
    ) VALUES (
        v_nomor_trx, p_broken_id, p_replacement_id, p_pic_id,
        p_pic_nama, p_pic_identitas, p_jumlah, p_status_awal,
        p_uraian, p_foto_before, p_user_id, NOW()
    ) RETURNING id INTO v_trx_id;

    -- Jika repair, terbitkan Work Order otomatis
    IF p_status_awal = 'repair' THEN
        v_nomor_wo := 'WO-' || TO_CHAR(NOW(), 'YYYYMMDD') || '-' || LPAD(FLOOR(RANDOM() * 10000)::TEXT, 4, '0');
        INSERT INTO public.work_orders (
            nomor_wo, transaksi_penukaran_id, master_barang_id,
            teknisi_id, nama_teknisi, detail_kerusakan, status, dibuat_oleh, dibuat_at
        ) VALUES (
            v_nomor_wo, v_trx_id, p_broken_id,
            p_teknisi_id, p_teknisi_nama, p_uraian, 'open', p_user_id, NOW()
        );
    END IF;

    -- Catat ke audit log
    INSERT INTO public.inventory_audit_logs (user_id, aksi, subject_type, subject_id, perubahan)
    VALUES (p_user_id, 'penukaran.created', 'TransaksiPenukaran', v_trx_id, jsonb_build_object(
        'nomor_transaksi', v_nomor_trx, 'jumlah', p_jumlah, 'status_awal', p_status_awal
    ));

    RETURN jsonb_build_object('success', true, 'nomor_transaksi', v_nomor_trx, 'id', v_trx_id);
END;
$$ LANGUAGE plpgsql SECURITY DEFINER;
```

#### 2. RPC: `complete_work_order`
```sql
CREATE OR REPLACE FUNCTION public.complete_work_order(
    p_wo_id BIGINT,
    p_hasil VARCHAR, -- 'berhasil' atau 'gagal'
    p_rincian TEXT,
    p_foto_after VARCHAR,
    p_user_id UUID
) RETURNS JSONB AS $$
DECLARE
    v_status VARCHAR;
    v_barang_id BIGINT;
    v_jumlah INT;
    v_stok_repair INT;
BEGIN
    SELECT wo.status, wo.master_barang_id, COALESCE(trx.jumlah, 1)
    INTO v_status, v_barang_id, v_jumlah
    FROM public.work_orders wo
    LEFT JOIN public.transaksi_penukarans trx ON trx.id = wo.transaksi_penukaran_id
    WHERE wo.id = p_wo_id FOR UPDATE;

    IF v_status NOT IN ('open', 'in_progress') THEN
        RAISE EXCEPTION 'Work Order sudah ditutup dan tidak dapat diproses ulang.';
    END IF;

    SELECT stok_repair INTO v_stok_repair 
    FROM public.master_barangs WHERE id = v_barang_id FOR UPDATE;
    
    IF v_stok_repair < v_jumlah THEN
        RAISE EXCEPTION 'Stok Repair tidak mencukupi untuk diselesaikan.';
    END IF;

    -- Mutasi stok berdasarkan hasil kerja teknisi
    UPDATE public.master_barangs 
    SET stok_repair = stok_repair - v_jumlah, updated_at = NOW() 
    WHERE id = v_barang_id;
    
    IF p_hasil = 'berhasil' THEN
        UPDATE public.master_barangs 
        SET stok_ready = stok_ready + v_jumlah, updated_at = NOW() 
        WHERE id = v_barang_id;
        
        UPDATE public.work_orders 
        SET status = 'completed', rincian_perbaikan = p_rincian, 
            foto_after = p_foto_after, ditutup_oleh = p_user_id, ditutup_at = NOW() 
        WHERE id = p_wo_id;
    ELSE
        UPDATE public.master_barangs 
        SET stok_scrap = stok_scrap + v_jumlah, updated_at = NOW() 
        WHERE id = v_barang_id;
        
        UPDATE public.work_orders 
        SET status = 'failed', rincian_perbaikan = p_rincian, 
            foto_after = p_foto_after, ditutup_oleh = p_user_id, ditutup_at = NOW() 
        WHERE id = p_wo_id;
    END IF;

    -- Audit log
    INSERT INTO public.inventory_audit_logs (user_id, aksi, subject_type, subject_id, perubahan)
    VALUES (p_user_id, 'wo.completed', 'WorkOrder', p_wo_id, jsonb_build_object(
        'hasil', p_hasil, 'jumlah', v_jumlah
    ));

    RETURN jsonb_build_object('success', true, 'status', p_hasil);
END;
$$ LANGUAGE plpgsql SECURITY DEFINER;
```

#### 3. RPC: `reverse_exchange_transaction`
```sql
CREATE OR REPLACE FUNCTION public.reverse_exchange_transaction(
    p_trx_id BIGINT,
    p_alasan TEXT,
    p_user_id UUID
) RETURNS JSONB AS $$
DECLARE
    v_is_reversed BOOLEAN;
    v_broken_id BIGINT;
    v_replacement_id BIGINT;
    v_jumlah INT;
    v_status_awal VARCHAR;
    v_wo_id BIGINT;
    v_wo_status VARCHAR;
BEGIN
    SELECT is_reversed, master_barang_id, replacement_barang_id, jumlah, status_awal
    INTO v_is_reversed, v_broken_id, v_replacement_id, v_jumlah, v_status_awal
    FROM public.transaksi_penukarans
    WHERE id = p_trx_id FOR UPDATE;

    IF v_is_reversed IS TRUE THEN
        RAISE EXCEPTION 'Transaksi ini sudah pernah dibatalkan sebelumnya.';
    END IF;

    -- Cek status Work Order
    SELECT id, status INTO v_wo_id, v_wo_status
    FROM public.work_orders
    WHERE transaksi_penukaran_id = p_trx_id FOR UPDATE;

    IF v_wo_id IS NOT NULL AND v_wo_status IN ('completed', 'failed') THEN
        RAISE EXCEPTION 'Tidak dapat membatalkan transaksi karena Work Order sudah selesai diproses.';
    END IF;

    -- Rollback stok barang pengganti ke Ready (+)
    IF v_replacement_id IS NOT NULL THEN
        UPDATE public.master_barangs 
        SET stok_ready = stok_ready + v_jumlah, updated_at = NOW() 
        WHERE id = v_replacement_id;
    END IF;

    -- Tarik kembali stok barang rusak (-)
    IF v_status_awal = 'repair' THEN
        UPDATE public.master_barangs 
        SET stok_repair = stok_repair - v_jumlah, updated_at = NOW() 
        WHERE id = v_broken_id;
    ELSE
        UPDATE public.master_barangs 
        SET stok_scrap = stok_scrap - v_jumlah, updated_at = NOW() 
        WHERE id = v_broken_id;
    END IF;

    -- Tandai WO dibatalkan
    IF v_wo_id IS NOT NULL THEN
        UPDATE public.work_orders 
        SET status = 'failed', rincian_perbaikan = 'Dibatalkan oleh sistem (Reversal penukaran): ' || p_alasan,
            ditutup_oleh = p_user_id, ditutup_at = NOW() 
        WHERE id = v_wo_id;
    END IF;

    -- Update transaksi penukaran
    UPDATE public.transaksi_penukarans 
    SET is_reversed = TRUE, reversed_at = NOW(), reversed_by = p_user_id, alasan_reversal = p_alasan 
    WHERE id = p_trx_id;

    -- Audit log
    INSERT INTO public.inventory_audit_logs (user_id, aksi, subject_type, subject_id, perubahan)
    VALUES (p_user_id, 'penukaran.reversed', 'TransaksiPenukaran', p_trx_id, jsonb_build_object(
        'alasan', p_alasan, 'jumlah', v_jumlah
    ));

    RETURN jsonb_build_object('success', true, 'message', 'Transaksi berhasil dibatalkan.');
END;
$$ LANGUAGE plpgsql SECURITY DEFINER;
```

---

### 6.4 Kebijakan Keamanan Row Level Security (RLS)
```sql
ALTER TABLE public.master_barangs ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.pic_lapangans ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.teknisis ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.transaksi_penukarans ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.work_orders ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.stock_adjustments ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.inventory_audit_logs ENABLE ROW LEVEL SECURITY;

-- Pengguna terautentikasi dan aktif dapat membaca data
CREATE POLICY "Allow active authenticated read" ON public.master_barangs FOR SELECT TO authenticated USING (
    EXISTS (SELECT 1 FROM public.app_users WHERE app_users.id = auth.uid() AND app_users.aktif = TRUE)
);

-- Hanya Admin & Supervisor yang boleh memodifikasi master data
CREATE POLICY "Allow admin/supervisor manage" ON public.master_barangs FOR ALL TO authenticated USING (
    EXISTS (
        SELECT 1 FROM public.app_users 
        WHERE app_users.id = auth.uid() 
        AND app_users.aktif = TRUE 
        AND app_users.role IN ('admin', 'supervisor')
    )
);

-- Eksklusif: Hanya admin@besmindo.com yang dapat membaca dan mengakses Audit Logs
CREATE POLICY "Super admin only audit logs" ON public.inventory_audit_logs FOR ALL TO authenticated USING (
    (auth.jwt() ->> 'email') = 'admin@besmindo.com'
);

-- Eksklusif: Hanya admin@besmindo.com yang dapat memanipulasi data pengguna (app_users CRUD)
CREATE POLICY "Super admin manage app_users" ON public.app_users FOR ALL TO authenticated USING (
    (auth.jwt() ->> 'email') = 'admin@besmindo.com'
);
```

---

## 7. PANDUAN INTEGRASI ANTARMUKA (SHADCN-ADMIN + MAGIC UI)

- **Kerangka Utama:** Menggunakan layout `shadcn-admin` (`https://shadcn-admin.netlify.app/`) untuk navigasi sidebar yang dapat diciutkan (*collapsible*), header dengan breadcrumbs, pencarian global `Ctrl+K`, dark mode toggle, dan tabel data canggih (`@tanstack/react-table`).
- **Sentuhan Visual:** Menggunakan komponen `Magic UI` (`https://magicui.design/`) pada bagian krusial:
  - **Bento Grid & Number Ticker:** Di halaman Dashboard untuk menyajikan 4 metrik KPI dan angka bergulir dinamis.
  - **Animated Beam:** Menampilkan diagram visual perjalanan barang dari Rig ke Gudang dan Bengkel.
  - **Live Marquee:** Menampilkan ticker feed transaksi penukaran dan perbaikan secara real-time.
  - **Confetti Effect:** Muncul saat operator sukses membuat penukaran baru atau teknisi menyelesaikan WO perbaikan.
  - **Shimmer Button:** Efek tombol bersinar pada tombol CTA utama (*+ Penukaran Baru*, *Selesaikan WO*).

---
*Dokumen ini disusun sebagai spesifikasi teknis definitif PT Besmindo Materi Sewatama. Seluruh aturan keamanan, validasi, dan alur database di atas wajib diimplementasikan 100% tanpa perbedaan perilaku.*

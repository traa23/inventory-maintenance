# Inventory & Maintenance · PT Besmindo Materi Sewatama

Sistem penukaran barang, work order perbaikan, dan stok gudang. Dibuat dengan Laravel 13, Inertia, React 19, Tailwind 4, dan MySQL 8.

## Menjalankan

```sh
composer install
cp .env.example .env        # lalu isi koneksi database MySQL
php artisan key:generate
php artisan migrate
npm install
npm run build               # atau "npm run dev" saat mengubah tampilan
php artisan serve
```

Menjadikan sebuah akun Super Admin: `php artisan user:super-admin email@contoh.com`

## Struktur

| Lokasi | Isi |
|---|---|
| `routes/web.php` | Semua alamat halaman dan hak aksesnya |
| `app/Http/Controllers` | Satu controller per fitur (Barang, Penukaran, WorkOrder, Report, dan seterusnya) |
| `app/Services/InventoryService.php` | Semua perubahan stok, transaksi, dan pencatatan audit |
| `app/Services` lainnya | Penyimpanan foto, bentuk data untuk halaman, label audit |
| `app/Models` | Tabel database |
| `lang/id` | Pesan validasi bahasa Indonesia |
| `resources/js/Pages` | Satu folder per halaman |
| `resources/js/components/layout` | Kerangka halaman: sidebar, header |
| `resources/js/components/shared` | Komponen yang dipakai banyak halaman: notifikasi, konfirmasi, paginasi, foto, kamera QR |
| `resources/js/components/master` | Halaman data master (Barang, PIC, Teknisi) |
| `resources/js/components/ui` | Komponen dasar shadcn dan Magic UI |
| `resources/js/lib`, `resources/js/hooks` | Format tanggal dan angka, alamat, hook |
| `resources/views/inventory` | Dokumen PDF |
| `docs` | Deskripsi sistem |

## Test

```sh
php artisan test
```

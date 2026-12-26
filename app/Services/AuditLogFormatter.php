<?php

namespace App\Services;

/**
 * Turn raw audit log rows into labels and summaries for people.
 */
class AuditLogFormatter
{
    /** @var array<string, string> */
    private const array ACTION_LABELS = [
        'barang.created' => 'Tambah Barang',
        'barang.updated' => 'Ubah Barang',
        'barang.deactivated' => 'Nonaktifkan Barang',
        'pic.created' => 'Tambah PIC',
        'pic.updated' => 'Ubah PIC',
        'pic.deactivated' => 'Nonaktifkan PIC',
        'teknisi.created' => 'Tambah Teknisi',
        'teknisi.updated' => 'Ubah Teknisi',
        'teknisi.deactivated' => 'Nonaktifkan Teknisi',
        'penukaran.created' => 'Catat Penukaran',
        'penukaran.reversed' => 'Batalkan Penukaran (Reversal)',
        'wo.created' => 'Terbitkan Work Order',
        'wo.completed' => 'Selesaikan Work Order',
        'wo.updated' => 'Perbarui Work Order',
        'wo.started' => 'Mulai Kerjakan Work Order',
        'wo.assignment_updated' => 'Ubah Penugasan Work Order',
        'database.backup_created' => 'Buat Cadangan Database',
        'database.backup_downloaded' => 'Unduh Cadangan Database',
        'user.created' => 'Tambah Pengguna',
        'user.updated' => 'Perbarui Pengguna',
        'user.activated' => 'Aktifkan Pengguna',
        'user.deactivated' => 'Nonaktifkan Pengguna',
    ];

    /** @var array<string, string> */
    private const array SUBJECT_LABELS = [
        'App\\Models\\MasterBarang' => 'Master Barang',
        'App\\Models\\PicLapangan' => 'PIC Lapangan',
        'App\\Models\\Teknisi' => 'Teknisi Maintenance',
        'App\\Models\\TransaksiPenukaran' => 'Transaksi Penukaran',
        'App\\Models\\WorkOrder' => 'Work Order',
        'App\\Models\\User' => 'Pengguna Sistem',
    ];

    public function action(string $action): string
    {
        return self::ACTION_LABELS[$action] ?? $action;
    }

    public function subject(?string $type): string
    {
        return self::SUBJECT_LABELS[$type] ?? (class_basename($type ?? '') ?: '—');
    }

    /**
     * Format a raw JSON perubahan string into a human-readable summary without code leakage.
     */
    public function changes(?string $raw, string $action): string
    {
        if (! $raw) {
            return '—';
        }

        $decoded = json_decode($raw, true);
        if (! is_array($decoded) || empty($decoded)) {
            return '—';
        }

        if ($action === 'penukaran.created') {
            $jumlah = $decoded['jumlah'] ?? 1;
            $status = ($decoded['status_awal'] ?? '') === 'repair' ? 'Repair (Antrean Perbaikan)' : 'Scrap (Afkir)';
            $rusak = isset($decoded['barang_rusak_id']) ? "Barang Rusak #{$decoded['barang_rusak_id']}" : '';
            $pengganti = isset($decoded['barang_pengganti_id']) ? "Pengganti #{$decoded['barang_pengganti_id']}" : '';

            return "Jumlah: {$jumlah} unit · Alur: {$status}".($rusak ? " · {$rusak}" : '').($pengganti ? " · {$pengganti}" : '');
        }

        if ($action === 'wo.created') {
            $trxId = $decoded['transaksi_penukaran_id'] ?? null;

            return $trxId ? "Diterbitkan dari Transaksi Penukaran #{$trxId}" : 'Work order baru diterbitkan untuk penugasan perbaikan';
        }

        if ($action === 'wo.completed') {
            $hasil = ($decoded['hasil'] ?? '') === 'berhasil' ? 'Berhasil (Masuk Stok Siap Pakai)' : 'Gagal (Ditetapkan Scrap)';
            $brgId = $decoded['barang_id'] ?? null;

            return "Hasil Perbaikan: {$hasil}".($brgId ? " · Barang #{$brgId}" : '');
        }

        if ($action === 'barang.created') {
            $parts = [];
            if (! empty($decoded['kode_barang'])) {
                $parts[] = "Kode: {$decoded['kode_barang']}";
            }
            if (! empty($decoded['nama_barang'])) {
                $parts[] = "Nama: {$decoded['nama_barang']}";
            }
            if (! empty($decoded['satuan'])) {
                $parts[] = "Satuan: {$decoded['satuan']}";
            }
            if (isset($decoded['stok_ready'])) {
                $parts[] = "Stok Awal: {$decoded['stok_ready']}";
            }

            return ! empty($parts) ? implode(' · ', $parts) : 'Pendaftaran barang baru ke master inventaris';
        }

        if ($action === 'barang.updated') {
            $parts = [];
            if (! empty($decoded['nama_barang'])) {
                $parts[] = "Nama: {$decoded['nama_barang']}";
            }
            if (! empty($decoded['kode_barang'])) {
                $parts[] = "Kode: {$decoded['kode_barang']}";
            }
            if (! empty($decoded['satuan'])) {
                $parts[] = "Satuan: {$decoded['satuan']}";
            }
            if (isset($decoded['stok_ready'])) {
                $parts[] = "Stok: {$decoded['stok_ready']}";
            }

            return ! empty($parts) ? implode(' · ', $parts) : 'Pembaruan data master barang';
        }

        if ($action === 'barang.deactivated') {
            return 'Status barang diubah menjadi nonaktif';
        }

        if ($action === 'pic.created') {
            $parts = [];
            if (! empty($decoded['nama'])) {
                $parts[] = "Nama: {$decoded['nama']}";
            }
            if (! empty($decoded['departemen'])) {
                $parts[] = "Dept: {$decoded['departemen']}";
            }
            if (! empty($decoded['nomor_identitas'])) {
                $parts[] = "NIK: {$decoded['nomor_identitas']}";
            }

            return ! empty($parts) ? implode(' · ', $parts) : 'Pendaftaran PIC lapangan baru';
        }

        if ($action === 'pic.updated') {
            return 'Pembaruan informasi data PIC lapangan';
        }

        if ($action === 'pic.deactivated') {
            return 'Status PIC diubah menjadi nonaktif';
        }

        if ($action === 'teknisi.created') {
            $parts = [];
            if (! empty($decoded['nama'])) {
                $parts[] = "Nama: {$decoded['nama']}";
            }
            if (! empty($decoded['keahlian'])) {
                $parts[] = "Keahlian: {$decoded['keahlian']}";
            }
            if (! empty($decoded['kontak'])) {
                $parts[] = "Kontak: {$decoded['kontak']}";
            }

            return ! empty($parts) ? implode(' · ', $parts) : 'Pendaftaran teknisi maintenance baru';
        }

        if ($action === 'teknisi.updated') {
            return 'Pembaruan data teknisi maintenance';
        }

        if ($action === 'teknisi.deactivated') {
            return 'Status teknisi diubah menjadi nonaktif';
        }

        $readable = [];
        $keyLabels = [
            'kode_barang' => 'Kode',
            'nama_barang' => 'Nama',
            'satuan' => 'Satuan',
            'stok_ready' => 'Stok Ready',
            'stok_repair' => 'Stok Repair',
            'stok_scrap' => 'Stok Scrap',
            'nama' => 'Nama',
            'keahlian' => 'Keahlian',
            'kontak' => 'Kontak',
            'departemen' => 'Departemen',
            'lokasi' => 'Lokasi',
            'nomor_identitas' => 'NIK',
            'jumlah' => 'Jumlah',
            'hasil' => 'Hasil',
            'status' => 'Status',
        ];

        foreach ($decoded as $k => $v) {
            if (is_array($v)) {
                continue;
            }
            $label = $keyLabels[$k] ?? ucwords(str_replace('_', ' ', $k));
            $readable[] = "{$label}: {$v}";
        }

        return ! empty($readable) ? implode(' · ', $readable) : 'Aktivitas pembaruan data sistem';
    }
}

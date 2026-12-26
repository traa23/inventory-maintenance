<?php

namespace App\Services;

use App\Models\MasterBarang;
use App\Models\PicLapangan;
use App\Models\StockAdjustment;
use App\Models\StockIn;
use App\Models\Teknisi;
use App\Models\TransaksiPenukaran;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Support\Collection;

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
        'wo.started' => 'Mulai Kerjakan Work Order',
        'wo.assignment_updated' => 'Ubah Penugasan Work Order',
        'wo.updated' => 'Perbarui Work Order',
        'wo.completed' => 'Selesaikan Work Order',
        'stock.adjusted' => 'Sesuaikan Stok',
        'stock_in.created' => 'Catat Barang Masuk',
        'stock_in.cancelled' => 'Batalkan Barang Masuk',
        'user.created' => 'Tambah Pengguna',
        'user.updated' => 'Ubah Pengguna',
        'user.activated' => 'Aktifkan Pengguna',
        'user.deactivated' => 'Nonaktifkan Pengguna',
        'user.password_reset' => 'Beri Kata Sandi Sementara',
        'profile.updated' => 'Ubah Profil',
        'profile.password_changed' => 'Ganti Kata Sandi',
        'database.imported' => 'Impor Data Awal',
        'database.backup_created' => 'Buat Cadangan Database',
        'database.backup_downloaded' => 'Unduh Cadangan Database',
    ];

    /**
     * What to say about actions that are recorded without details.
     *
     * @var array<string, string>
     */
    private const array FIXED_SUMMARIES = [
        'barang.deactivated' => 'Status: Aktif → Nonaktif',
        'pic.deactivated' => 'Status: Aktif → Nonaktif',
        'teknisi.deactivated' => 'Status: Aktif → Nonaktif',
        'user.deactivated' => 'Status: Aktif → Nonaktif',
        'user.activated' => 'Status: Nonaktif → Aktif',
        'profile.password_changed' => 'Kata sandi akun diganti',
        'user.password_reset' => 'Kata sandi sementara dibuat, wajib diganti saat masuk',
    ];

    /** @var array<class-string, array{label: string, name: string|null}> */
    private const array SUBJECTS = [
        MasterBarang::class => ['label' => 'Master Barang', 'name' => 'nama_barang'],
        PicLapangan::class => ['label' => 'PIC Lapangan', 'name' => 'nama'],
        Teknisi::class => ['label' => 'Teknisi Maintenance', 'name' => 'nama'],
        TransaksiPenukaran::class => ['label' => 'Transaksi Penukaran', 'name' => 'nomor_transaksi'],
        WorkOrder::class => ['label' => 'Work Order', 'name' => 'nomor_wo'],
        StockAdjustment::class => ['label' => 'Penyesuaian Stok', 'name' => null],
        StockIn::class => ['label' => 'Barang Masuk', 'name' => 'nomor_masuk'],
        User::class => ['label' => 'Pengguna Sistem', 'name' => 'name'],
    ];

    /**
     * Fields that hold the id of another record, shown by that record's name.
     *
     * @var array<string, class-string>
     */
    private const array REFERENCES = [
        'transaksi_penukaran_id' => TransaksiPenukaran::class,
        'barang_id' => MasterBarang::class,
        'barang_rusak_id' => MasterBarang::class,
        'barang_pengganti_id' => MasterBarang::class,
    ];

    /**
     * Labels in the order that a summary shows them.
     *
     * @var array<string, string>
     */
    private const array FIELD_LABELS = [
        'transaksi_penukaran_id' => 'Dari penukaran',
        'kode_barang' => 'Kode',
        'nama_barang' => 'Nama',
        'nama' => 'Nama',
        'name' => 'Nama',
        'email' => 'Email',
        'password' => 'Kata sandi',
        'role' => 'Peran',
        'part_number' => 'Part number',
        'kategori' => 'Kategori',
        'satuan' => 'Satuan',
        'nomor_identitas' => 'NIK',
        'departemen' => 'Departemen',
        'lokasi' => 'Lokasi',
        'keahlian' => 'Keahlian',
        'kontak' => 'Kontak',
        'hasil' => 'Hasil perbaikan',
        'jumlah' => 'Jumlah',
        'status_awal' => 'Keputusan',
        'barang_id' => 'Barang',
        'barang_rusak_id' => 'Barang rusak',
        'barang_pengganti_id' => 'Pengganti',
        'stok_ready' => 'Stok ready',
        'selisih' => 'Selisih',
        'pemasok' => 'Pemasok',
        'nomor_dokumen' => 'Nomor dokumen',
        'min_stok' => 'Batas minimum',
        'lokasi_rak' => 'Lokasi rak',
        'spesifikasi' => 'Spesifikasi',
        'teknisi' => 'Teknisi',
        'prioritas' => 'Prioritas',
        'target_selesai' => 'Target selesai',
        'aktif' => 'Status',
        'alasan' => 'Alasan',
        'keterangan' => 'Keterangan',
        'catatan' => 'Catatan',
        'officers' => 'Petugas',
        'total_rows' => 'Jumlah data',
        'updated_fields' => 'Isian yang disimpan',
        'file' => 'Berkas',
        'database' => 'Database',
    ];

    /** @var array<string, array<string, string>> */
    private const array VALUE_LABELS = [
        'status_awal' => ['repair' => 'Repair (antrean perbaikan)', 'scrap' => 'Scrap (afkir)'],
        'hasil' => ['berhasil' => 'Berhasil (masuk stok siap pakai)', 'gagal' => 'Gagal (ditetapkan scrap)'],
        'role' => ['admin' => 'Admin', 'supervisor' => 'Supervisor', 'operator' => 'Operator'],
    ];

    public function action(string $action): string
    {
        return self::ACTION_LABELS[$action] ?? $action;
    }

    /**
     * Find the actions whose label contains the text, so that people can search for what they see.
     *
     * @return list<string>
     */
    public function actionsLabelled(string $text): array
    {
        return array_keys(array_filter(self::ACTION_LABELS, fn (string $label) => mb_stripos($label, $text) !== false));
    }

    public function subject(?string $type): string
    {
        return self::SUBJECTS[$type]['label'] ?? (class_basename($type ?? '') ?: '—');
    }

    /**
     * Look up the names of every record that the given log rows mention, with one query per kind of record.
     *
     * @param  Collection<int, object>  $logs
     * @return array<class-string, array<int, string>>
     */
    public function names(Collection $logs): array
    {
        $ids = [];
        foreach ($logs as $log) {
            $ids[$log->subject_type][] = $log->subject_id;
            foreach (array_intersect_key(self::REFERENCES, $this->decode($log->perubahan)) as $field => $type) {
                $ids[$type][] = $this->decode($log->perubahan)[$field];
            }
        }

        $names = [];
        foreach ($ids as $type => $keys) {
            if ($column = self::SUBJECTS[$type]['name'] ?? null) {
                $names[$type] = $type::query()->whereKey(array_unique($keys))->pluck($column, 'id')->all();
            }
        }

        return $names;
    }

    /**
     * Summarise what was recorded, with "old → new" for every field that has both.
     *
     * @param  array<class-string, array<int, string>>  $names
     */
    public function changes(?string $raw, string $action, array $names = []): string
    {
        if (isset(self::FIXED_SUMMARIES[$action])) {
            return self::FIXED_SUMMARIES[$action];
        }

        $changes = $this->decode($raw);
        if (isset($changes['stok_sebelum'], $changes['stok_sesudah'])) {
            $changes['stok_ready'] = ['lama' => $changes['stok_sebelum'], 'baru' => $changes['stok_sesudah']];
            unset($changes['stok_sebelum'], $changes['stok_sesudah'], $changes['barang_id']);
        }

        $order = array_flip(array_keys(self::FIELD_LABELS));
        uksort($changes, fn (string $a, string $b) => ($order[$a] ?? PHP_INT_MAX) <=> ($order[$b] ?? PHP_INT_MAX));

        $parts = [];
        foreach ($changes as $field => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            $isChange = is_array($value) && array_key_exists('lama', $value);
            $parts[] = $this->field($field).': '.($isChange
                ? $this->value($field, $value['lama'], $names).' → '.$this->value($field, $value['baru'], $names)
                : $this->value($field, $value, $names));
        }

        return implode(' · ', $parts) ?: '—';
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(?string $raw): array
    {
        $decoded = json_decode($raw ?? '', true);

        return is_array($decoded) ? $decoded : [];
    }

    private function field(string $field): string
    {
        return self::FIELD_LABELS[$field] ?? ucfirst(str_replace('_', ' ', $field));
    }

    /**
     * @param  array<class-string, array<int, string>>  $names
     */
    private function value(string $field, mixed $value, array $names): string
    {
        return match (true) {
            $value === null, $value === '' => 'kosong',
            $field === 'updated_fields' => implode(', ', array_map($this->field(...), (array) $value)),
            is_array($value) => implode(', ', array_filter($value, is_scalar(...))),
            $field === 'aktif' => $value ? 'Aktif' : 'Nonaktif',
            isset(self::REFERENCES[$field]) => $names[self::REFERENCES[$field]][$value] ?? "#{$value}",
            default => self::VALUE_LABELS[$field][$value] ?? (string) $value,
        };
    }
}

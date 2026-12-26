<?php

namespace App\Services;

use App\Models\MasterBarang;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The history of an item's ready stock, read from the documents that changed it.
 */
class StockCard
{
    /** @var array<string, string> */
    public const array KINDS = [
        'masuk' => 'Barang masuk',
        'masuk_batal' => 'Barang masuk dibatalkan',
        'penukaran' => 'Keluar untuk penukaran',
        'penukaran_batal' => 'Penukaran dibatalkan',
        'wo' => 'Selesai diperbaiki',
        'penyesuaian' => 'Penyesuaian stok',
    ];

    /**
     * Every movement within the dates, newest first, with the stock that was left after it.
     */
    public function movements(MasterBarang $barang, string $startDate = '', string $endDate = ''): Builder
    {
        $opening = $barang->stok_ready - (int) $this->all($barang)->sum('perubahan');
        $withBalance = $this->all($barang)
            ->select('gerak.*')
            ->selectRaw('? + SUM(perubahan) OVER (ORDER BY waktu, urutan, ref_id) as sisa', [$opening]);

        return $this->between(DB::query()->fromSub($withBalance, 'kartu'), $startDate, $endDate)
            ->leftJoin('users', 'users.id', '=', 'kartu.user_id')
            ->select('kartu.*', 'users.name as petugas')
            ->orderByDesc('waktu')->orderByDesc('urutan')->orderByDesc('ref_id');
    }

    /**
     * @return array{awal: int, masuk: int, keluar: int, akhir: int}
     */
    public function summary(MasterBarang $barang, string $startDate = '', string $endDate = ''): array
    {
        $sinceStart = (int) $this->between($this->all($barang), $startDate)->sum('perubahan');
        $period = $this->between($this->all($barang), $startDate, $endDate)
            ->selectRaw('COALESCE(SUM(CASE WHEN perubahan > 0 THEN perubahan END), 0) as masuk')
            ->selectRaw('COALESCE(SUM(CASE WHEN perubahan < 0 THEN -perubahan END), 0) as keluar')
            ->first();
        $opening = $barang->stok_ready - $sinceStart;

        return [
            'awal' => $opening,
            'masuk' => (int) $period->masuk,
            'keluar' => (int) $period->keluar,
            'akhir' => $opening + (int) $period->masuk - (int) $period->keluar,
        ];
    }

    private function between(Builder $query, string $startDate, string $endDate = ''): Builder
    {
        return $query
            ->when($startDate, fn (Builder $q) => $q->where('waktu', '>=', $startDate.' 00:00:00'))
            ->when($endDate, fn (Builder $q) => $q->where('waktu', '<=', $endDate.' 23:59:59'));
    }

    /**
     * Movements that happen in the same second are ordered by "urutan", so a cancellation follows its document.
     */
    private function all(MasterBarang $barang): Builder
    {
        $in = 'CAST(jumlah AS SIGNED)';
        $exchanges = fn () => DB::table('transaksi_penukarans')->where('replacement_barang_id', $barang->id);
        $deliveries = fn () => DB::table('stock_ins')->where('master_barang_id', $barang->id);

        $movements = $deliveries()
            ->selectRaw("'masuk' as jenis, 1 as urutan, id as ref_id, nomor_masuk as nomor, created_at as waktu, $in as perubahan, user_id, pemasok as keterangan")
            ->unionAll($exchanges()
                ->selectRaw("'penukaran', 2, id, nomor_transaksi, created_at, -$in, created_by, nama_pekerja_lapangan"))
            ->unionAll(DB::table('stock_adjustments')->where('master_barang_id', $barang->id)
                ->selectRaw("'penyesuaian', 3, id, NULL, created_at, selisih, user_id, alasan"))
            ->unionAll(DB::table('work_orders as w')->join('transaksi_penukarans as t', 't.id', '=', 'w.transaksi_penukaran_id')
                ->where('w.master_barang_id', $barang->id)->where('w.status', 'completed')
                ->selectRaw("'wo', 4, w.id, w.nomor_wo, w.ditutup_at, CAST(t.jumlah AS SIGNED), w.ditutup_oleh, w.nama_teknisi"))
            ->unionAll($exchanges()->where('is_reversed', true)
                ->selectRaw("'penukaran_batal', 5, id, nomor_transaksi, reversed_at, $in, reversed_by, alasan_reversal"))
            ->unionAll($deliveries()->whereNotNull('dibatalkan_at')
                ->selectRaw("'masuk_batal', 6, id, nomor_masuk, dibatalkan_at, -$in, dibatalkan_oleh, alasan_batal"));

        return DB::query()->fromSub($movements, 'gerak');
    }
}

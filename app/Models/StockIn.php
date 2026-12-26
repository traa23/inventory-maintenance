<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One item of a delivery that arrived at the warehouse.
 */
class StockIn extends Model
{
    protected $fillable = [
        'nomor_masuk', 'master_barang_id', 'user_id', 'jumlah', 'tanggal_masuk',
        'pemasok', 'nomor_dokumen', 'keterangan', 'dibatalkan_at', 'dibatalkan_oleh', 'alasan_batal',
    ];

    protected function casts(): array
    {
        return ['jumlah' => 'integer', 'tanggal_masuk' => 'date:Y-m-d', 'dibatalkan_at' => 'datetime'];
    }

    /**
     * @param  array{search: string, start_date: string, end_date: string}  $filters
     */
    public function scopeFilter(Builder $query, array $filters): void
    {
        $query
            ->when($filters['start_date'], fn (Builder $q, string $date) => $q->whereDate('tanggal_masuk', '>=', $date))
            ->when($filters['end_date'], fn (Builder $q, string $date) => $q->whereDate('tanggal_masuk', '<=', $date))
            ->when($filters['search'], fn (Builder $q, string $search) => $q->where(fn (Builder $q) => $q
                ->whereAny(['nomor_masuk', 'pemasok', 'nomor_dokumen'], 'like', "%$search%")
                ->orWhereHas('barang', fn (Builder $b) => $b->whereAny(['nama_barang', 'kode_barang', 'part_number'], 'like', "%$search%"))));
    }

    public function barang(): BelongsTo
    {
        return $this->belongsTo(MasterBarang::class, 'master_barang_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

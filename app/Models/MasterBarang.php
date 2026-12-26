<?php

namespace App\Models;

use App\Models\Concerns\HasActiveStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MasterBarang extends Model
{
    use HasActiveStatus, HasFactory;

    /** Highest quantity accepted by any stock input. */
    public const int MAX_STOCK = 1_000_000;

    protected $fillable = [
        'kode_barang', 'nama_barang', 'part_number', 'kategori_id', 'kategori',
        'satuan', 'stok_ready', 'stok_repair', 'stok_scrap', 'min_stok',
        'lokasi_rak', 'spesifikasi', 'aktif',
    ];

    protected function casts(): array
    {
        return [
            'aktif' => 'boolean',
            'stok_ready' => 'integer',
            'stok_repair' => 'integer',
            'stok_scrap' => 'integer',
            'min_stok' => 'integer',
        ];
    }

    /**
     * Active items whose ready stock has reached the minimum.
     */
    public function scopeLowStock(Builder $query): void
    {
        $query->where('aktif', true)->whereColumn('stok_ready', '<=', 'min_stok');
    }

    /**
     * @param  array{search: string, status: string}  $filters
     */
    public function scopeFilter(Builder $query, array $filters): void
    {
        $filters['status'] === 'menipis' ? $query->lowStock() : $query->filterStatus($filters['status']);
        $query->when($filters['search'], fn (Builder $q, string $search) => $q->whereAny(
            ['kode_barang', 'nama_barang', 'part_number', 'kategori', 'lokasi_rak', 'spesifikasi'], 'like', "%$search%",
        ));
    }

    public function transaksiPenukarans(): HasMany
    {
        return $this->hasMany(TransaksiPenukaran::class);
    }

    public function workOrders(): HasMany
    {
        return $this->hasMany(WorkOrder::class);
    }

    public function stockAdjustments(): HasMany
    {
        return $this->hasMany(StockAdjustment::class);
    }
}

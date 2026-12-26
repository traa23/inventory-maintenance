<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MasterBarang extends Model
{
    use HasFactory;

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

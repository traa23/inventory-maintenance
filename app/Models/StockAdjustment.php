<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockAdjustment extends Model
{
    use HasFactory;

    /** Columns of the Excel file, in the order of exportRow(). */
    public const array EXPORT_HEADINGS = [
        'ID', 'Waktu', 'Kode Barang', 'Nama Barang', 'Jenis Penyesuaian',
        'Stok Sebelum', 'Stok Sesudah', 'Selisih', 'Petugas', 'Alasan',
    ];

    protected $table = 'stock_adjustments';

    protected $fillable = [
        'master_barang_id',
        'user_id',
        'stok_sebelum',
        'stok_sesudah',
        'selisih',
        'jenis_penyesuaian',
        'alasan',
    ];

    protected $casts = [
        'stok_sebelum' => 'integer',
        'stok_sesudah' => 'integer',
        'selisih' => 'integer',
    ];

    public function barang(): BelongsTo
    {
        return $this->belongsTo(MasterBarang::class, 'master_barang_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return list<mixed>
     */
    public function exportRow(): array
    {
        return [
            $this->id, $this->created_at, $this->barang?->kode_barang ?? '-', $this->barang?->nama_barang ?? '-',
            strtoupper($this->jenis_penyesuaian), $this->stok_sebelum, $this->stok_sesudah, $this->selisih,
            $this->user?->name ?? 'Sistem', $this->alasan,
        ];
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class TransaksiPenukaran extends Model
{
    use HasFactory;

    protected $fillable = [
        'nomor_transaksi', 'master_barang_id', 'nama_pekerja_lapangan',
        'nomor_identitas_pekerja', 'jumlah', 'status_awal',
        'uraian_kerusakan', 'foto_before', 'created_by', 'diterima_at',
        'replacement_barang_id', 'pic_lapangan_id',
        'is_reversed', 'reversed_at', 'reversed_by', 'alasan_reversal',
    ];

    protected function casts(): array
    {
        return [
            'diterima_at' => 'datetime',
            'reversed_at' => 'datetime',
            'is_reversed' => 'boolean',
        ];
    }

    /**
     * @param  array{search: string, start_date: string, end_date: string}  $filters
     */
    public function scopeFilter(Builder $query, array $filters): void
    {
        $barang = fn (Builder $q) => $q->whereAny(['nama_barang', 'kode_barang'], 'like', "%{$filters['search']}%");

        $query
            ->when($filters['start_date'], fn (Builder $q, string $date) => $q->whereDate('diterima_at', '>=', $date))
            ->when($filters['end_date'], fn (Builder $q, string $date) => $q->whereDate('diterima_at', '<=', $date))
            ->when($filters['search'], fn (Builder $q, string $search) => $q->where(fn (Builder $q) => $q
                ->whereAny(['nomor_transaksi', 'nama_pekerja_lapangan', 'nomor_dokumen_pb'], 'like', "%$search%")
                ->orWhereDate('diterima_at', 'like', "%$search%")
                ->orWhereHas('picLapangan', fn (Builder $p) => $p->whereAny(['nama', 'departemen', 'nomor_identitas'], 'like', "%$search%"))
                ->orWhereHas('masterBarang', $barang)
                ->orWhereHas('barangPengganti', $barang)));
    }

    public function masterBarang(): BelongsTo
    {
        return $this->belongsTo(MasterBarang::class);
    }

    public function dibuatOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function workOrder(): HasOne
    {
        return $this->hasOne(WorkOrder::class);
    }

    public function barangPengganti(): BelongsTo
    {
        return $this->belongsTo(MasterBarang::class, 'replacement_barang_id');
    }

    public function picLapangan(): BelongsTo
    {
        return $this->belongsTo(PicLapangan::class);
    }

    public function dibatalkanOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reversed_by');
    }
}

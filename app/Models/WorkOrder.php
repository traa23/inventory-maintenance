<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkOrder extends Model
{
    use HasFactory;

    public const int MAX_AFTER_PHOTOS = 3;

    protected $fillable = [
        'nomor_wo', 'transaksi_penukaran_id', 'master_barang_id',
        'nama_teknisi', 'status', 'detail_kerusakan', 'rincian_perbaikan',
        'foto_after', 'dibuat_oleh', 'ditutup_oleh', 'dibuat_at', 'ditutup_at', 'teknisi_id',
    ];

    protected function casts(): array
    {
        return ['foto_after' => 'array', 'dibuat_at' => 'datetime', 'ditutup_at' => 'datetime'];
    }

    /**
     * Find the storage path of an after photo by its file name.
     */
    public function afterPhotoPath(string $photo): ?string
    {
        return collect($this->foto_after)->first(fn (string $path) => basename($path) === $photo);
    }

    public function transaksiPenukaran(): BelongsTo
    {
        return $this->belongsTo(TransaksiPenukaran::class);
    }

    public function masterBarang(): BelongsTo
    {
        return $this->belongsTo(MasterBarang::class);
    }

    public function dibuatOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuat_oleh');
    }

    public function ditutupOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ditutup_oleh');
    }

    public function teknisi(): BelongsTo
    {
        return $this->belongsTo(Teknisi::class);
    }
}

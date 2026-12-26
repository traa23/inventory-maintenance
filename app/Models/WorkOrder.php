<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkOrder extends Model
{
    use HasFactory;

    public const int MAX_AFTER_PHOTOS = 3;

    /** @var list<string> */
    public const array ACTIVE_STATUSES = ['open', 'in_progress'];

    /** @var array<string, string> */
    public const array PRIORITIES = ['low' => 'Rendah', 'medium' => 'Sedang', 'high' => 'Tinggi'];

    /**
     * A work order without a target date counts as overdue after this many days.
     */
    public const int DAYS_WITHOUT_TARGET = 30;

    protected $fillable = [
        'nomor_wo', 'transaksi_penukaran_id', 'master_barang_id',
        'nama_teknisi', 'status', 'detail_kerusakan', 'rincian_perbaikan',
        'foto_after', 'dibuat_oleh', 'ditutup_oleh', 'dibuat_at', 'ditutup_at', 'teknisi_id',
        'prioritas', 'target_selesai_at',
    ];

    protected function casts(): array
    {
        return ['foto_after' => 'array', 'dibuat_at' => 'datetime', 'ditutup_at' => 'datetime', 'target_selesai_at' => 'datetime'];
    }

    public function isActive(): bool
    {
        return in_array($this->status, self::ACTIVE_STATUSES, true);
    }

    public function isOverdue(): bool
    {
        return $this->isActive() && ($this->target_selesai_at
            ? $this->target_selesai_at->isPast()
            : $this->dibuat_at->lt(now()->subDays(self::DAYS_WITHOUT_TARGET)));
    }

    public function priorityLabel(): string
    {
        return self::PRIORITIES[$this->prioritas] ?? self::PRIORITIES['medium'];
    }

    /**
     * Keep this in step with isOverdue().
     */
    public function scopeOverdue(Builder $query): void
    {
        $query->whereIn('status', self::ACTIVE_STATUSES)
            ->where(fn (Builder $q) => $q->where('target_selesai_at', '<', now())
                ->orWhere(fn (Builder $q) => $q->whereNull('target_selesai_at')
                    ->where('dibuat_at', '<', now()->subDays(self::DAYS_WITHOUT_TARGET))));
    }

    /**
     * Apply the status filter of the work order list, where "overdue" is a computed status.
     */
    public function scopeFilterStatus(Builder $query, ?string $status): void
    {
        match ($status) {
            null, '', 'all' => null,
            'overdue' => $query->overdue(),
            default => $query->where('status', $status),
        };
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

<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

trait HasActiveStatus
{
    /**
     * Apply the "aktif" / "nonaktif" filter of a master data list. Any other value shows everything.
     */
    public function scopeFilterStatus(Builder $query, ?string $status): void
    {
        match ($status) {
            'aktif' => $query->where('aktif', true),
            'nonaktif' => $query->where('aktif', false),
            default => null,
        };
    }
}

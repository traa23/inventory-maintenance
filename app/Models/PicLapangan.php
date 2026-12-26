<?php

namespace App\Models;

use App\Models\Concerns\HasActiveStatus;
use Illuminate\Database\Eloquent\Model;

class PicLapangan extends Model
{
    use HasActiveStatus;

    protected $fillable = ['nama', 'nomor_identitas', 'departemen', 'lokasi', 'aktif'];

    protected function casts(): array
    {
        return ['aktif' => 'boolean'];
    }
}

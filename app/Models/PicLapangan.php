<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PicLapangan extends Model
{
    protected $fillable = ['nama', 'nomor_identitas', 'departemen', 'lokasi', 'aktif'];

    protected function casts(): array
    {
        return ['aktif' => 'boolean'];
    }
}

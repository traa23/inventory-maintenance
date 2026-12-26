<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Teknisi extends Model
{
    protected $fillable = ['nama', 'keahlian', 'kontak', 'aktif'];

    protected function casts(): array
    {
        return ['aktif' => 'boolean'];
    }
}

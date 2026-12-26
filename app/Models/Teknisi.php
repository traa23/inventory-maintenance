<?php

namespace App\Models;

use App\Models\Concerns\HasActiveStatus;
use Illuminate\Database\Eloquent\Model;

class Teknisi extends Model
{
    use HasActiveStatus;

    protected $fillable = ['nama', 'keahlian', 'kontak', 'aktif'];

    protected function casts(): array
    {
        return ['aktif' => 'boolean'];
    }
}

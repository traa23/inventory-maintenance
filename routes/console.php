<?php

use App\Models\User;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('user:super-admin {email}', function (string $email) {
    $user = User::where('email', $email)->first();

    if (! $user) {
        $this->error("Pengguna dengan email {$email} tidak ditemukan.");

        return 1;
    }

    $user->forceFill(['is_super_admin' => true])->save();
    $this->info("{$user->name} sekarang menjadi Super Admin.");
})->purpose('Jadikan pengguna sebagai Super Admin');

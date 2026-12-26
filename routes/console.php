<?php

use App\Models\User;
use App\Services\AccountPassword;
use App\Services\BackupArchive;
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

Artisan::command('user:reset-password {email}', function (AccountPassword $passwords, string $email) {
    $user = User::where('email', $email)->first();

    if (! $user) {
        $this->error("Pengguna dengan email {$email} tidak ditemukan.");

        return 1;
    }

    $this->info("Kata sandi sementara {$user->name}: {$passwords->issueTemporary($user, $user->id)}");
    $this->comment('Kata sandi ini wajib diganti saat masuk.');
})->purpose('Beri kata sandi sementara, misalnya saat Super Admin lupa kata sandinya');

Artisan::command('backup:run', function (BackupArchive $backups) {
    $this->info('Cadangan dibuat: '.$backups->path($backups->create()));
})->purpose('Buat cadangan database dan foto');

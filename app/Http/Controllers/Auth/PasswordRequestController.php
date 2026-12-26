<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PasswordRequestController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('Auth/ForgotPassword', ['status' => session('status')]);
    }

    /**
     * Pass the request on to the Super Admin. The answer never tells whether the account exists.
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'string', 'email', 'max:255']]);

        User::where('email', $data['email'])->where('aktif', true)
            ->whereNull('password_reset_requested_at')
            ->toBase()->update(['password_reset_requested_at' => now()]);

        return back()->with('status', 'Kalau email ini terdaftar, permintaan Anda sudah diteruskan ke Super Admin. Hubungi Super Admin untuk mendapatkan kata sandi sementara.');
    }
}

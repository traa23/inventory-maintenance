<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\AccountPassword;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The page that replaces a temporary password. Everyone else changes theirs from the profile page.
 */
class PasswordChangeController extends Controller
{
    public function edit(Request $request): Response|RedirectResponse
    {
        return $request->user()->must_change_password
            ? Inertia::render('Auth/ChangePassword')
            : redirect()->route('dashboard');
    }

    public function update(Request $request, AccountPassword $passwords): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->must_change_password, 403);
        $data = $request->validate(['password' => ['required', 'string', 'min:6', 'confirmed']]);

        if (Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['password' => 'Pilih kata sandi yang berbeda dari kata sandi sementara.']);
        }

        $passwords->change($user, $data['password']);

        return redirect()->route('dashboard')->with('success', 'Kata sandi baru Anda sudah tersimpan.');
    }
}

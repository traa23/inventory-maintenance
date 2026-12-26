<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\InventoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    public function __construct(private readonly InventoryService $inventory) {}

    public function edit(Request $request): Response
    {
        return Inertia::render('Profile/Edit', [
            'user' => $request->user(),
        ]);
    }

    public function update(Request $request): JsonResponse|RedirectResponse
    {
        $userId = $this->userId($request);
        $user = User::findOrFail($userId);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'departemen' => ['nullable', 'string', 'max:100'],
        ]);

        $user->update($data);
        $this->inventory->audit($userId, 'profile.updated', $user, ['updated_fields' => array_keys($data)]);

        return $this->respond($request, $user->refresh(), 200, 'Informasi profil akun Anda berhasil diperbarui.');
    }

    public function updatePassword(Request $request): JsonResponse|RedirectResponse
    {
        $userId = $this->userId($request);
        $user = User::findOrFail($userId);

        $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:6', 'confirmed'],
        ]);

        if (! Hash::check($request->current_password, $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'Kata sandi saat ini yang Anda masukkan tidak sesuai dengan catatan sistem.']);
        }

        $user->update(['password' => Hash::make($request->password)]);
        $this->inventory->audit($userId, 'profile.password_changed', $user);

        return $this->respond($request, ['message' => 'Kata sandi berhasil diperbarui.'], 200, 'Kata sandi akun Anda berhasil diperbarui dengan aman.');
    }
}

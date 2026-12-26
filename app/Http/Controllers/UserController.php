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

class UserController extends Controller
{
    public function __construct(private readonly InventoryService $inventory) {}

    public function index(Request $request): Response
    {
        abort_unless($request->user()?->isSuperAdmin(), 403, 'Akses ditolak. Fitur Kelola Pengguna hanya untuk Administrator Utama.');
        $query = User::query()->orderBy('name', 'asc');
        if ($search = $request->string('search')->trim()->toString()) {
            $query->where(fn ($q) => $q->where('name', 'like', "%$search%")
                ->orWhere('email', 'like', "%$search%")
                ->orWhere('departemen', 'like', "%$search%")
                ->orWhere('role', 'like', "%$search%"));
        }

        return Inertia::render('User/Index', [
            'users' => $query->paginate(15)->withQueryString(),
            'filters' => ['search' => $request->query('search', '')],
            'canManage' => true,
        ]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $adminId = $this->userId($request);
        abort_unless($request->user()?->isSuperAdmin(), 403, 'Akses ditolak. Fitur Kelola Pengguna hanya untuk Administrator Utama.');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:6'],
            'role' => ['required', Rule::in(['admin', 'supervisor', 'operator'])],
            'departemen' => ['nullable', 'string', 'max:100'],
            'aktif' => ['sometimes', 'boolean'],
        ]);

        $data['password'] = Hash::make($data['password']);
        $user = User::create($data);
        $this->inventory->audit($adminId, 'user.created', $user, ['name' => $user->name, 'email' => $user->email, 'role' => $user->role]);

        return $this->respond($request, $user, 201, 'Akun pengguna '.$user->name.' berhasil ditambahkan.');
    }

    public function update(Request $request, User $user): JsonResponse|RedirectResponse
    {
        $adminId = $this->userId($request);
        abort_unless($request->user()?->isSuperAdmin(), 403, 'Akses ditolak. Fitur Kelola Pengguna hanya untuk Administrator Utama.');
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => ['sometimes', 'required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => ['nullable', 'string', 'min:6'],
            'role' => ['sometimes', 'required', Rule::in(['admin', 'supervisor', 'operator'])],
            'departemen' => ['nullable', 'string', 'max:100'],
            'aktif' => ['sometimes', 'boolean'],
        ]);

        if ($user->id === $adminId && ! ($data['aktif'] ?? true)) {
            throw ValidationException::withMessages(['aktif' => 'Anda tidak dapat menonaktifkan akun yang sedang Anda gunakan.']);
        }

        if (! empty($data['password'])) {
            $data['password'] = Hash::make($data['password']);
        } else {
            unset($data['password']);
        }

        $user->update($data);
        $this->inventory->audit($adminId, 'user.updated', $user, ['updated_fields' => array_keys($data)]);

        return $this->respond($request, $user->refresh(), 200, 'Akun pengguna '.$user->name.' berhasil diperbarui.');
    }

    public function toggleActive(Request $request, User $user): JsonResponse|RedirectResponse
    {
        $adminId = $this->userId($request);
        abort_unless($request->user()?->isSuperAdmin(), 403, 'Akses ditolak. Fitur Kelola Pengguna hanya untuk Administrator Utama.');
        if ($user->id === $adminId) {
            throw ValidationException::withMessages(['user' => 'Demi keamanan sistem administrasi, Anda tidak dapat menonaktifkan akun yang sedang aktif digunakan.']);
        }

        $user->update(['aktif' => ! $user->aktif]);
        $this->inventory->audit($adminId, $user->aktif ? 'user.activated' : 'user.deactivated', $user);

        return $this->respond($request, $user->refresh(), 200, 'Akun pengguna '.$user->name.' berhasil '.($user->aktif ? 'diaktifkan.' : 'dinonaktifkan.'));
    }
}

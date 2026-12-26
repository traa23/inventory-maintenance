<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AccountPassword;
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
        $filters = $this->filters($request);
        $query = User::query()->orderByRaw('password_reset_requested_at is null')->orderBy('name', 'asc');
        if ($filters['status'] === 'lupa-sandi') {
            $query->where('aktif', true)->whereNotNull('password_reset_requested_at');
        }
        if ($search = $filters['search']) {
            $query->where(fn ($q) => $q->where('name', 'like', "%$search%")
                ->orWhere('email', 'like', "%$search%")
                ->orWhere('departemen', 'like', "%$search%")
                ->orWhere('role', 'like', "%$search%"));
        }

        return Inertia::render('User/Index', [
            'users' => $query->paginate(15)->withQueryString(),
            'filters' => $filters,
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

        $this->inventory->updateAudited($adminId, 'user.updated', $user, $data);
        if (isset($data['password'])) {
            $user->forceFill(['must_change_password' => false, 'password_reset_requested_at' => null])->save();
        }
        if ($user->is($request->user())) {
            $request->user()->refresh();
        }

        return $this->respond($request, $user->refresh(), 200, 'Akun pengguna '.$user->name.' berhasil diperbarui.');
    }

    /**
     * Answer a forgotten password. The temporary password is returned once and is not kept anywhere readable.
     */
    public function temporaryPassword(Request $request, User $user, AccountPassword $passwords): JsonResponse
    {
        $adminId = $this->userId($request);
        if ($user->id === $adminId) {
            throw ValidationException::withMessages(['user' => 'Ganti kata sandi akun Anda sendiri lewat halaman Profil.']);
        }
        if (! $user->aktif) {
            throw ValidationException::withMessages(['user' => 'Akun ini nonaktif. Aktifkan dulu sebelum memberi kata sandi.']);
        }

        return response()->json(['password' => $passwords->issueTemporary($user, $adminId)])
            ->header('Cache-Control', 'no-store');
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

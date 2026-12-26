<?php

namespace App\Http\Controllers;

use App\Models\Teknisi;
use App\Services\InventoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class TeknisiController extends Controller
{
    public function __construct(private readonly InventoryService $inventory) {}

    public function index(Request $request): Response
    {
        $query = Teknisi::query();
        if ($search = $request->string('search')->trim()->toString()) {
            $query->where(fn ($q) => $q->where('nama', 'like', "%$search%")
                ->orWhere('keahlian', 'like', "%$search%")
                ->orWhere('kontak', 'like', "%$search%"));
        }

        return Inertia::render('Teknisi/Index', ['teknisi' => $query->orderBy('nama')->paginate(15)->withQueryString(), 'filters' => ['search' => $search ?? ''], 'canManage' => (bool) $request->user()?->canManageInventory()]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $id = $this->userId($request);
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:150'],
            'keahlian' => ['nullable', 'string', 'max:150'],
            'kontak' => ['nullable', 'string', 'max:100'],
            'aktif' => ['sometimes', 'boolean'],
        ]);
        $tech = DB::transaction(function () use ($data, $id) {
            $tech = Teknisi::create($data);
            $this->inventory->audit($id, 'teknisi.created', $tech, $data);

            return $tech;
        });

        return $this->respond($request, $tech, 201, 'Data personel teknisi '.$tech->nama.' berhasil ditambahkan.');
    }

    public function update(Request $request, Teknisi $teknisi): JsonResponse|RedirectResponse
    {
        $id = $this->userId($request);
        $data = $request->validate([
            'nama' => ['sometimes', 'required', 'string', 'max:150'],
            'keahlian' => ['nullable', 'string', 'max:150'],
            'kontak' => ['nullable', 'string', 'max:100'],
            'aktif' => ['sometimes', 'boolean'],
        ]);
        DB::transaction(function () use ($teknisi, $data, $id) {
            $teknisi->update($data);
            $this->inventory->audit($id, 'teknisi.updated', $teknisi, $data);
        });

        return $this->respond($request, $teknisi->refresh(), 200, 'Data personel teknisi '.$teknisi->nama.' berhasil diperbarui.');
    }

    public function destroy(Request $request, Teknisi $teknisi): JsonResponse|RedirectResponse
    {
        $id = $this->userId($request);
        DB::transaction(function () use ($teknisi, $id) {
            $teknisi->update(['aktif' => false]);
            $this->inventory->audit($id, 'teknisi.deactivated', $teknisi);
        });

        return $this->respond($request, $teknisi->refresh(), 200, 'Status personel teknisi '.$teknisi->nama.' berhasil dinonaktifkan.');
    }
}

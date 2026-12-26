<?php

namespace App\Http\Controllers;

use App\Models\PicLapangan;
use App\Services\InventoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PicController extends Controller
{
    public function __construct(private readonly InventoryService $inventory) {}

    public function index(Request $request): Response
    {
        $query = PicLapangan::query();
        if ($search = $request->string('search')->trim()->toString()) {
            $query->where(fn ($q) => $q->where('nama', 'like', "%$search%")
                ->orWhere('nomor_identitas', 'like', "%$search%")
                ->orWhere('departemen', 'like', "%$search%")
                ->orWhere('lokasi', 'like', "%$search%"));
        }

        return Inertia::render('Pic/Index', ['pic' => $query->orderBy('nama')->paginate(15)->withQueryString(), 'filters' => ['search' => $search ?? ''], 'canManage' => (bool) $request->user()?->canManageInventory()]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $id = $this->userId($request);
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:150'],
            'nomor_identitas' => ['nullable', 'string', 'max:100', 'unique:pic_lapangans,nomor_identitas'],
            'departemen' => ['nullable', 'string', 'max:100'],
            'lokasi' => ['nullable', 'string', 'max:100'],
            'aktif' => ['sometimes', 'boolean'],
        ]);
        $pic = DB::transaction(function () use ($data, $id) {
            $pic = PicLapangan::create($data);
            $this->inventory->audit($id, 'pic.created', $pic, $data);

            return $pic;
        });

        return $this->respond($request, $pic, 201, 'Data personel PIC Lapangan '.$pic->nama.' berhasil ditambahkan.');
    }

    public function update(Request $request, PicLapangan $pic): JsonResponse|RedirectResponse
    {
        $id = $this->userId($request);
        $data = $request->validate([
            'nama' => ['sometimes', 'required', 'string', 'max:150'],
            'nomor_identitas' => ['nullable', 'string', 'max:100', Rule::unique('pic_lapangans', 'nomor_identitas')->ignore($pic->id)],
            'departemen' => ['nullable', 'string', 'max:100'],
            'lokasi' => ['nullable', 'string', 'max:100'],
            'aktif' => ['sometimes', 'boolean'],
        ]);
        DB::transaction(function () use ($pic, $data, $id) {
            $pic->update($data);
            $this->inventory->audit($id, 'pic.updated', $pic, $data);
        });

        return $this->respond($request, $pic->refresh(), 200, 'Data personel PIC Lapangan '.$pic->nama.' berhasil diperbarui.');
    }

    public function destroy(Request $request, PicLapangan $pic): JsonResponse|RedirectResponse
    {
        $id = $this->userId($request);
        DB::transaction(function () use ($pic, $id) {
            $pic->update(['aktif' => false]);
            $this->inventory->audit($id, 'pic.deactivated', $pic);
        });

        return $this->respond($request, $pic->refresh(), 200, 'Status personel PIC Lapangan '.$pic->nama.' berhasil dinonaktifkan.');
    }
}

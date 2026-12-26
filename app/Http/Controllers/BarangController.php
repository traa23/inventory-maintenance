<?php

namespace App\Http\Controllers;

use App\Models\MasterBarang;
use App\Services\InventoryPresenter;
use App\Services\InventoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BarangController extends Controller
{
    public function __construct(private readonly InventoryService $inventory, private readonly InventoryPresenter $presenter) {}

    public function index(Request $request): Response
    {
        $query = MasterBarang::query();
        if ($search = $request->string('search')->trim()->toString()) {
            $query->where(fn ($q) => $q->where('kode_barang', 'like', "%$search%")
                ->orWhere('nama_barang', 'like', "%$search%")
                ->orWhere('kategori', 'like', "%$search%")
                ->orWhere('spesifikasi', 'like', "%$search%"));
        }

        return Inertia::render('Barang/Index', [
            'barang' => $query->orderBy('kode_barang', 'asc')->paginate(15)->withQueryString()->through(fn ($item) => $this->presenter->barang($item)),
            'filters' => ['search' => $search ?? ''], 'canManage' => (bool) $request->user()?->canManageInventory(),
        ]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $id = $this->userId($request);
        $data = $request->validate([
            'kode_barang' => ['required', 'string', 'max:100', 'unique:master_barangs,kode_barang'],
            'nama_barang' => ['required', 'string', 'max:255'],
            'part_number' => ['nullable', 'string', 'max:100'],
            'kategori' => ['nullable', 'string', 'max:100'],
            'satuan' => ['required', 'string', 'max:50'],
            'spesifikasi' => ['nullable', 'string', 'max:10000'],
            'stok_ready' => ['sometimes', 'integer', 'min:0', 'max:'.MasterBarang::MAX_STOCK],
            'min_stok' => ['sometimes', 'integer', 'min:0', 'max:'.MasterBarang::MAX_STOCK],
            'lokasi_rak' => ['nullable', 'string', 'max:100'],
            'aktif' => ['sometimes', 'boolean'],
        ]);
        $item = DB::transaction(function () use ($data, $id) {
            $item = MasterBarang::create($data);
            $this->inventory->audit($id, 'barang.created', $item, $data);

            return $item;
        });

        return $this->respond($request, $item, 201, 'Data peralatan '.$item->nama_barang.' berhasil ditambahkan ke katalog Master Barang.');
    }

    public function update(Request $request, MasterBarang $barang): JsonResponse|RedirectResponse
    {
        $id = $this->userId($request);
        $data = $request->validate([
            'kode_barang' => ['sometimes', 'required', 'string', 'max:100', Rule::unique('master_barangs', 'kode_barang')->ignore($barang->id)],
            'nama_barang' => ['sometimes', 'required', 'string', 'max:255'],
            'part_number' => ['nullable', 'string', 'max:100'],
            'kategori' => ['nullable', 'string', 'max:100'],
            'satuan' => ['sometimes', 'required', 'string', 'max:50'],
            'spesifikasi' => ['nullable', 'string', 'max:10000'],
            'stok_ready' => ['prohibited'],
            'min_stok' => ['sometimes', 'integer', 'min:0', 'max:'.MasterBarang::MAX_STOCK],
            'lokasi_rak' => ['nullable', 'string', 'max:100'],
            'aktif' => ['sometimes', 'boolean'],
        ], [
            'stok_ready.prohibited' => 'Stok tidak dapat diubah dari form ini. Gunakan menu Penyesuaian Stok agar perubahannya tercatat.',
        ]);
        DB::transaction(function () use ($barang, $data, $id) {
            $barang->update($data);
            $this->inventory->audit($id, 'barang.updated', $barang, $data);
        });

        return $this->respond($request, $barang->refresh(), 200, 'Data peralatan '.$barang->nama_barang.' berhasil diperbarui.');
    }

    public function destroy(Request $request, MasterBarang $barang): JsonResponse|RedirectResponse
    {
        $id = $this->userId($request);
        DB::transaction(function () use ($barang, $id) {
            // Soft deactivation preserves stock, references and history.
            $barang->update(['aktif' => false]);
            $this->inventory->audit($id, 'barang.deactivated', $barang);
        });

        return $this->respond($request, $barang->refresh(), 200, 'Status operasional peralatan '.$barang->nama_barang.' berhasil dinonaktifkan.');
    }

    public function export(Request $request): StreamedResponse
    {
        $this->userId($request);
        $filename = 'rekap-master-barang-'.date('Ymd-His').'.csv';

        $query = MasterBarang::orderBy('kode_barang', 'asc');

        return response()->streamDownload(function () use ($query) {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF).chr(0xBB).chr(0xBF));
            fputcsv($handle, [
                'No', 'Kode Barang', 'Nama Barang', 'Part Number', 'Kategori', 'Satuan',
                'Stok Ready', 'Stok Repair', 'Stok Scrap', 'Total Stok Fisik', 'Batas Minimum Stok',
                'Status Stok', 'Lokasi Rak', 'Spesifikasi', 'Status Aktif',
            ]);

            $no = 1;
            $query->chunk(250, function ($records) use ($handle, &$no) {
                foreach ($records as $r) {
                    $total = $r->stok_ready + $r->stok_repair + $r->stok_scrap;
                    $statusStok = $r->stok_ready <= $r->min_stok ? 'KRITIS / MENIPIS' : 'AMAN';
                    fputcsv($handle, [
                        $no++,
                        $r->kode_barang,
                        $r->nama_barang,
                        $r->part_number ?: '-',
                        $r->kategori ?: 'General',
                        $r->satuan,
                        $r->stok_ready,
                        $r->stok_repair,
                        $r->stok_scrap,
                        $total,
                        $r->min_stok,
                        $statusStok,
                        $r->lokasi_rak ?: 'Gudang Utama',
                        $r->spesifikasi ?: '-',
                        $r->aktif ? 'AKTIF' : 'NONAKTIF',
                    ]);
                }
            });
            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }
}

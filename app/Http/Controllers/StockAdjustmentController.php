<?php

namespace App\Http\Controllers;

use App\Models\MasterBarang;
use App\Models\StockAdjustment;
use App\Services\InventoryService;
use App\Services\Spreadsheet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StockAdjustmentController extends Controller
{
    public function __construct(private readonly InventoryService $inventory) {}

    public function index(Request $request): Response
    {
        $query = StockAdjustment::with(['barang', 'user'])->latest();

        if ($search = $request->string('search')->trim()->toString()) {
            $query->where(function ($sub) use ($search) {
                $sub->whereHas('barang', function ($q) use ($search) {
                    $q->where('nama_barang', 'like', "%$search%")->orWhere('kode_barang', 'like', "%$search%");
                })->orWhere('alasan', 'like', "%$search%");
            });
        }

        $barangs = MasterBarang::where('aktif', true)->orderBy('nama_barang')->get(['id', 'kode_barang', 'nama_barang', 'stok_ready', 'satuan']);

        return Inertia::render('StockAdjustment/Index', [
            'adjustments' => $query->paginate(15)->withQueryString(),
            'barangs' => $barangs,
            'filters' => ['search' => $request->query('search', '')],
            'canManage' => (bool) $request->user()?->canManageInventory(),
        ]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $userId = $this->userId($request);
        $data = $request->validate([
            'master_barang_id' => ['required', 'exists:master_barangs,id'],
            'stok_sebelum' => ['nullable', 'integer', 'min:0'],
            'stok_sesudah' => ['required', 'integer', 'min:0', 'max:'.MasterBarang::MAX_STOCK],
            'jenis_penyesuaian' => ['required', 'string', 'max:50'],
            'alasan' => ['required', 'string', 'max:500'],
        ]);

        $adjustment = $this->inventory->adjustStock($data, $userId);

        return $this->respond($request, $adjustment, 201, 'Penyesuaian stok opname berhasil dibukukan dan diverifikasi.');
    }

    public function export(Request $request, Spreadsheet $spreadsheet): StreamedResponse
    {
        $this->userId($request);
        $query = StockAdjustment::with(['barang', 'user'])->latest('id');

        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(function ($sub) use ($s) {
                $sub->whereHas('barang', function ($q) use ($s) {
                    $q->where('nama_barang', 'like', "%{$s}%")->orWhere('kode_barang', 'like', "%{$s}%");
                })->orWhere('alasan', 'like', "%{$s}%");
            });
        }

        return $spreadsheet->download('rekap-penyesuaian-stok', StockAdjustment::EXPORT_HEADINGS, $query->lazy(250)->map->exportRow());
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\MasterBarang;
use App\Models\StockIn;
use App\Services\InventoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StockInController extends Controller
{
    public function __construct(private readonly InventoryService $inventory) {}

    public function index(Request $request): Response
    {
        $filters = $this->filters($request);

        return Inertia::render('StockIn/Index', [
            'stockIns' => StockIn::with(['barang:id,kode_barang,nama_barang,satuan', 'user:id,name'])
                ->filter($filters)->latest('id')->paginate(15)->withQueryString(),
            'filters' => $filters,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('StockIn/Create', [
            'barang' => MasterBarang::where('aktif', true)->orderBy('kode_barang')
                ->get(['id', 'kode_barang', 'nama_barang', 'part_number', 'lokasi_rak', 'satuan', 'stok_ready']),
        ]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $userId = $this->userId($request);
        $data = $request->validate([
            'tanggal_masuk' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'pemasok' => ['nullable', 'string', 'max:150'],
            'nomor_dokumen' => ['nullable', 'string', 'max:100'],
            'keterangan' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.master_barang_id' => ['required', 'integer', 'distinct', 'exists:master_barangs,id'],
            'items.*.jumlah' => ['required', 'integer', 'min:1', 'max:'.MasterBarang::MAX_STOCK],
        ], [
            'tanggal_masuk.before_or_equal' => 'Tanggal masuk tidak boleh setelah hari ini.',
            'items.*.master_barang_id.distinct' => 'Barang ini sudah ada di baris lain. Gabungkan jumlahnya.',
        ]);

        $stockIns = $this->inventory->receiveStock($data, $userId);

        if ($this->wantsInertia($request)) {
            return redirect()->route('stock-in.index')
                ->with('success', "Barang masuk {$stockIns->first()->nomor_masuk} berhasil dicatat dan stoknya sudah bertambah.");
        }

        return response()->json($stockIns, 201);
    }

    public function cancel(Request $request, StockIn $stockIn): JsonResponse|RedirectResponse
    {
        $userId = $this->userId($request);
        $data = $request->validate(['alasan' => ['required', 'string', 'min:5', 'max:1000']]);

        $cancelled = $this->inventory->cancelStockIn($stockIn, $data['alasan'], $userId);

        return $this->respond($request, $cancelled, 200, "{$cancelled->barang->nama_barang} dari {$cancelled->nomor_masuk} dibatalkan dan stoknya sudah dikurangi kembali.");
    }

    public function export(Request $request): StreamedResponse
    {
        $query = StockIn::with(['barang', 'user'])->filter($this->filters($request))->latest('id');

        return response()->streamDownload(function () use ($query) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, ['NOMOR', 'TANGGAL MASUK', 'KODE BARANG', 'NAMA BARANG', 'JUMLAH', 'SATUAN', 'PEMASOK', 'NOMOR DOKUMEN', 'KETERANGAN', 'PETUGAS', 'STATUS', 'ALASAN BATAL']);
            foreach ($query->lazy(250) as $row) {
                fputcsv($handle, [
                    $row->nomor_masuk, $row->tanggal_masuk->format('Y-m-d'), $row->barang->kode_barang, $row->barang->nama_barang,
                    $row->jumlah, $row->barang->satuan, $row->pemasok ?: '-', $row->nomor_dokumen ?: '-', $row->keterangan ?: '-',
                    $row->user->name, $row->dibatalkan_at ? 'DIBATALKAN' : 'AKTIF', $row->alasan_batal ?: '-',
                ]);
            }
            fclose($handle);
        }, 'rekap-barang-masuk-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\MasterBarang;
use App\Models\TransaksiPenukaran;
use App\Models\WorkOrder;
use App\Services\InventoryPresenter;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __construct(private readonly InventoryPresenter $presenter) {}

    public function index(Request $request): Response
    {
        $stock = MasterBarang::query()->selectRaw('COALESCE(SUM(stok_ready), 0) ready, COALESCE(SUM(stok_repair), 0) repair, COALESCE(SUM(stok_scrap), 0) scrap')->first();
        $woOpen = WorkOrder::whereIn('status', WorkOrder::ACTIVE_STATUSES)->count();
        $woCounts = WorkOrder::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $lowStockItems = MasterBarang::query()
            ->where('aktif', true)
            ->whereColumn('stok_ready', '<=', 'min_stok')
            ->orderBy('stok_ready', 'asc')
            ->limit(10)
            ->get(['id', 'kode_barang', 'nama_barang', 'stok_ready', 'min_stok', 'satuan', 'lokasi_rak', 'kategori']);

        return Inertia::render('Dashboard', [
            'stats' => [
                'ready' => (int) $stock->ready,
                'repair' => (int) $stock->repair,
                'scrap' => (int) $stock->scrap,
                'wo_open' => $woOpen,
                'wo_overdue' => WorkOrder::query()->overdue()->count(),
                'wo_open_count' => (int) ($woCounts['open'] ?? 0),
                'wo_in_progress' => (int) ($woCounts['in_progress'] ?? 0),
                'wo_completed' => (int) ($woCounts['completed'] ?? 0),
                'wo_failed' => (int) ($woCounts['failed'] ?? 0),
                'wo_cancelled' => (int) ($woCounts['cancelled'] ?? 0),
            ],
            'recentTransactions' => TransaksiPenukaran::with(InventoryPresenter::PENUKARAN_ROW_RELATIONS)->latest()->limit(5)->get()->map(fn ($trx) => $this->presenter->penukaranRow($trx)),
            'recentWorkOrders' => WorkOrder::with(InventoryPresenter::WO_ROW_RELATIONS)->latest()->limit(5)->get()->map(fn ($wo) => $this->presenter->woRow($wo)),
            'alerts' => $lowStockItems,
            'lowStockCount' => MasterBarang::where('aktif', true)->whereColumn('stok_ready', '<=', 'min_stok')->count(),
            'canManage' => (bool) $request->user()?->aktif,
        ]);
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\MasterBarang;
use App\Models\PicLapangan;
use App\Models\StockAdjustment;
use App\Models\Teknisi;
use App\Models\TransaksiPenukaran;
use App\Models\User;
use App\Models\WorkOrder;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class InventoryPageController extends Controller
{
    private function canManage(Request $request): bool
    {
        return (bool) $request->user()?->aktif;
    }

    private function canManageInventory(Request $request): bool
    {
        return (bool) $request->user()?->canManageInventory();
    }

    private function beforeUrl(TransaksiPenukaran $trx): ?string
    {
        if (! $trx->foto_before) {
            return null;
        }
        if (Storage::disk('local')->exists($trx->foto_before)) {
            return route('penukaran.before', $trx);
        }
        if (Storage::disk('public')->exists($trx->foto_before)) {
            return Storage::disk('public')->url($trx->foto_before);
        }

        return null;
    }

    private function afterUrl(WorkOrder $wo): ?string
    {
        if (! $wo->foto_after) {
            return null;
        }
        if (Storage::disk('local')->exists($wo->foto_after)) {
            return route('wo.after', $wo);
        }
        if (Storage::disk('public')->exists($wo->foto_after)) {
            return Storage::disk('public')->url($wo->foto_after);
        }

        return null;
    }

    private function barang(?MasterBarang $item): ?array
    {
        if (! $item) {
            return null;
        }

        return [
            ...$item->toArray(), 'kode' => $item->kode_barang, 'nama' => $item->nama_barang,
            'is_active' => $item->aktif,
        ];
    }

    private function pic(?PicLapangan $pic): ?array
    {
        return $pic ? [...$pic->toArray(), 'is_active' => $pic->aktif] : null;
    }

    private function penukaran(TransaksiPenukaran $trx): array
    {
        $trx->loadMissing(['masterBarang', 'barangPengganti', 'picLapangan', 'dibuatOleh', 'dibatalkanOleh', 'workOrder']);

        return [
            ...$trx->toArray(),
            'barang' => $this->barang($trx->masterBarang),
            'barang_rusak' => $this->barang($trx->masterBarang),
            'barang_pengganti' => $this->barang($trx->barangPengganti),
            'pic' => $this->pic($trx->picLapangan),
            'created_by' => $trx->dibuatOleh?->only('id', 'name'),
            'reversed_by' => $trx->dibatalkanOleh?->only('id', 'name'),
            'work_order' => $trx->workOrder?->only('id', 'nomor_wo', 'status'),
            'foto_before_url' => $this->beforeUrl($trx),
        ];
    }

    private function wo(WorkOrder $workOrder): array
    {
        $workOrder->loadMissing(['masterBarang', 'teknisi', 'transaksiPenukaran', 'dibuatOleh', 'ditutupOleh']);

        return [
            ...$workOrder->toArray(),
            'barang' => $this->barang($workOrder->masterBarang),
            'teknisi' => $workOrder->teknisi?->only('id', 'nama'),
            'penukaran' => $this->penukaran($workOrder->transaksiPenukaran),
            'created_by' => $workOrder->dibuatOleh?->only('id', 'name'),
            'closed_by' => $workOrder->ditutupOleh?->only('id', 'name'),
            'closed_at' => $workOrder->ditutup_at,
            'foto_after_url' => $this->afterUrl($workOrder),
        ];
    }

    public function dashboard(Request $request): Response
    {
        $stock = MasterBarang::query()->selectRaw('COALESCE(SUM(stok_ready), 0) ready, COALESCE(SUM(stok_repair), 0) repair, COALESCE(SUM(stok_scrap), 0) scrap')->first();
        $woOpen = WorkOrder::whereIn('status', ['open', 'in_progress'])->count();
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
                'wo_open_count' => (int) ($woCounts['open'] ?? 0),
                'wo_in_progress' => (int) ($woCounts['in_progress'] ?? 0),
                'wo_completed' => (int) ($woCounts['completed'] ?? 0),
                'wo_failed' => (int) ($woCounts['failed'] ?? 0),
                'wo_cancelled' => (int) ($woCounts['cancelled'] ?? 0),
            ],
            'recentTransactions' => TransaksiPenukaran::latest()->limit(5)->get()->map(fn ($trx) => $this->penukaran($trx)),
            'recentWorkOrders' => WorkOrder::latest()->limit(5)->get()->map(fn ($wo) => $this->wo($wo)),
            'alerts' => $lowStockItems,
            'lowStockCount' => MasterBarang::where('aktif', true)->whereColumn('stok_ready', '<=', 'min_stok')->count(),
            'canManage' => $this->canManage($request),
        ]);
    }

    public function barangIndex(Request $request): Response
    {
        $query = MasterBarang::query();
        if ($search = $request->string('search')->trim()->toString()) {
            $query->where(fn ($q) => $q->where('kode_barang', 'like', "%$search%")
                ->orWhere('nama_barang', 'like', "%$search%")
                ->orWhere('kategori', 'like', "%$search%")
                ->orWhere('spesifikasi', 'like', "%$search%"));
        }

        return Inertia::render('Barang/Index', [
            'barang' => $query->orderBy('kode_barang', 'asc')->paginate(15)->withQueryString()->through(fn ($item) => $this->barang($item)),
            'filters' => ['search' => $search ?? ''], 'canManage' => $this->canManageInventory($request),
        ]);
    }

    public function picIndex(Request $request): Response
    {
        $query = PicLapangan::query();
        if ($search = $request->string('search')->trim()->toString()) {
            $query->where(fn ($q) => $q->where('nama', 'like', "%$search%")
                ->orWhere('nomor_identitas', 'like', "%$search%")
                ->orWhere('departemen', 'like', "%$search%")
                ->orWhere('lokasi', 'like', "%$search%"));
        }

        return Inertia::render('Pic/Index', ['pic' => $query->orderBy('nama')->paginate(15)->withQueryString(), 'filters' => ['search' => $search ?? ''], 'canManage' => $this->canManageInventory($request)]);
    }

    public function teknisiIndex(Request $request): Response
    {
        $query = Teknisi::query();
        if ($search = $request->string('search')->trim()->toString()) {
            $query->where(fn ($q) => $q->where('nama', 'like', "%$search%")
                ->orWhere('keahlian', 'like', "%$search%")
                ->orWhere('kontak', 'like', "%$search%"));
        }

        return Inertia::render('Teknisi/Index', ['teknisi' => $query->orderBy('nama')->paginate(15)->withQueryString(), 'filters' => ['search' => $search ?? ''], 'canManage' => $this->canManageInventory($request)]);
    }

    public function penukaranIndex(Request $request): Response
    {
        $query = TransaksiPenukaran::query();
        if ($search = $request->string('search')->trim()->toString()) {
            $query->where(fn ($q) => $q->where('nomor_transaksi', 'like', "%$search%")
                ->orWhere('nama_pekerja_lapangan', 'like', "%$search%")
                ->orWhere('nomor_dokumen_pb', 'like', "%$search%")
                ->orWhereDate('created_at', 'like', "%$search%")
                ->orWhereDate('diterima_at', 'like', "%$search%")
                ->orWhereHas('picLapangan', fn ($p) => $p->where('nama', 'like', "%$search%")
                    ->orWhere('departemen', 'like', "%$search%")
                    ->orWhere('nomor_identitas', 'like', "%$search%"))
                ->orWhereHas('masterBarang', fn ($b) => $b->where('nama_barang', 'like', "%$search%")
                    ->orWhere('kode_barang', 'like', "%$search%"))
                ->orWhereHas('barangPengganti', fn ($b) => $b->where('nama_barang', 'like', "%$search%")
                    ->orWhere('kode_barang', 'like', "%$search%")));
        }

        return Inertia::render('Penukaran/Index', [
            'penukaran' => $query->latest('id')->paginate(15)->withQueryString()->through(fn ($trx) => $this->penukaran($trx)),
            'filters' => ['search' => $search ?? ''], 'canManage' => $this->canManage($request),
        ]);
    }

    public function penukaranCreate(Request $request): Response
    {
        abort_unless($this->canManage($request), 403);

        return Inertia::render('Penukaran/Create', [
            'barang' => MasterBarang::where('aktif', true)->orderBy('kode_barang', 'asc')->get()->map(fn ($item) => $this->barang($item)),
            'pic' => PicLapangan::where('aktif', true)->orderBy('nama')->get(),
            'teknisi' => Teknisi::where('aktif', true)->orderBy('nama')->get(),
        ]);
    }

    public function penukaranShow(TransaksiPenukaran $penukaran): Response
    {
        return Inertia::render('Penukaran/Show', ['penukaran' => $this->penukaran($penukaran)]);
    }

    public function woIndex(Request $request): Response
    {
        $data = $request->validate([
            'status' => ['nullable', 'in:all,open,in_progress,completed,failed,cancelled'],
            'search' => ['nullable', 'string', 'max:255'],
        ]);
        $query = WorkOrder::query();
        if (! empty($data['status']) && $data['status'] !== 'all') {
            $query->where('status', $data['status']);
        }
        if (! empty($data['search'])) {
            $search = $data['search'];
            $query->where(fn ($q) => $q->where('nomor_wo', 'like', '%'.$search.'%')
                ->orWhere('nama_teknisi', 'like', '%'.$search.'%')
                ->orWhere('detail_kerusakan', 'like', '%'.$search.'%')
                ->orWhere('rincian_perbaikan', 'like', '%'.$search.'%')
                ->orWhereDate('created_at', 'like', '%'.$search.'%')
                ->orWhereDate('dibuat_at', 'like', '%'.$search.'%')
                ->orWhereHas('masterBarang', fn ($b) => $b->where('kode_barang', 'like', '%'.$search.'%')
                    ->orWhere('nama_barang', 'like', '%'.$search.'%')
                    ->orWhere('kategori', 'like', '%'.$search.'%'))
                ->orWhereHas('teknisi', fn ($t) => $t->where('nama', 'like', '%'.$search.'%')));
        }

        return Inertia::render('Wo/Index', [
            'workOrders' => $query->latest('id')->paginate(15)->withQueryString()->through(fn ($wo) => $this->wo($wo)),
            'filters' => $data,
        ]);
    }

    public function woShow(Request $request, WorkOrder $workOrder): Response
    {
        return Inertia::render('Wo/Show', [
            'workOrder' => $this->wo($workOrder),
            'teknisi' => Teknisi::where('aktif', true)->orderBy('nama')->get(),
            'canManage' => $this->canManage($request),
        ]);
    }

    /** @var array<string, string> */
    private const array ACTION_LABELS = [
        'barang.created' => 'Tambah Barang',
        'barang.updated' => 'Ubah Barang',
        'barang.deactivated' => 'Nonaktifkan Barang',
        'pic.created' => 'Tambah PIC',
        'pic.updated' => 'Ubah PIC',
        'pic.deactivated' => 'Nonaktifkan PIC',
        'teknisi.created' => 'Tambah Teknisi',
        'teknisi.updated' => 'Ubah Teknisi',
        'teknisi.deactivated' => 'Nonaktifkan Teknisi',
        'penukaran.created' => 'Catat Penukaran',
        'penukaran.reversed' => 'Batalkan Penukaran (Reversal)',
        'wo.created' => 'Terbitkan Work Order',
        'wo.completed' => 'Selesaikan Work Order',
        'user.created' => 'Tambah Pengguna',
        'user.updated' => 'Perbarui Pengguna',
        'user.activated' => 'Aktifkan Pengguna',
        'user.deactivated' => 'Nonaktifkan Pengguna',
    ];

    /** @var array<string, string> */
    private const array SUBJECT_LABELS = [
        'App\\Models\\MasterBarang' => 'Master Barang',
        'App\\Models\\PicLapangan' => 'PIC Lapangan',
        'App\\Models\\Teknisi' => 'Teknisi Maintenance',
        'App\\Models\\TransaksiPenukaran' => 'Transaksi Penukaran',
        'App\\Models\\WorkOrder' => 'Work Order',
        'App\\Models\\User' => 'Pengguna Sistem',
    ];

    /**
     * Format a raw JSON perubahan string into a human-readable summary without code leakage.
     */
    private function formatPerubahan(?string $raw, string $action): string
    {
        if (! $raw) {
            return '—';
        }

        $decoded = json_decode($raw, true);
        if (! is_array($decoded) || empty($decoded)) {
            return '—';
        }

        if ($action === 'penukaran.created') {
            $jumlah = $decoded['jumlah'] ?? 1;
            $status = ($decoded['status_awal'] ?? '') === 'repair' ? 'Repair (Antrean Perbaikan)' : 'Scrap (Afkir)';
            $rusak = isset($decoded['barang_rusak_id']) ? "Barang Rusak #{$decoded['barang_rusak_id']}" : '';
            $pengganti = isset($decoded['barang_pengganti_id']) ? "Pengganti #{$decoded['barang_pengganti_id']}" : '';

            return "Jumlah: {$jumlah} unit · Alur: {$status}".($rusak ? " · {$rusak}" : '').($pengganti ? " · {$pengganti}" : '');
        }

        if ($action === 'wo.created') {
            $trxId = $decoded['transaksi_penukaran_id'] ?? null;

            return $trxId ? "Diterbitkan dari Transaksi Penukaran #{$trxId}" : 'Work order baru diterbitkan untuk penugasan perbaikan';
        }

        if ($action === 'wo.completed') {
            $hasil = ($decoded['hasil'] ?? '') === 'berhasil' ? 'Berhasil (Masuk Stok Siap Pakai)' : 'Gagal (Ditetapkan Scrap)';
            $brgId = $decoded['barang_id'] ?? null;

            return "Hasil Perbaikan: {$hasil}".($brgId ? " · Barang #{$brgId}" : '');
        }

        if ($action === 'barang.created') {
            $parts = [];
            if (! empty($decoded['kode_barang'])) {
                $parts[] = "Kode: {$decoded['kode_barang']}";
            }
            if (! empty($decoded['nama_barang'])) {
                $parts[] = "Nama: {$decoded['nama_barang']}";
            }
            if (! empty($decoded['satuan'])) {
                $parts[] = "Satuan: {$decoded['satuan']}";
            }
            if (isset($decoded['stok_ready'])) {
                $parts[] = "Stok Awal: {$decoded['stok_ready']}";
            }

            return ! empty($parts) ? implode(' · ', $parts) : 'Pendaftaran barang baru ke master inventaris';
        }

        if ($action === 'barang.updated') {
            $parts = [];
            if (! empty($decoded['nama_barang'])) {
                $parts[] = "Nama: {$decoded['nama_barang']}";
            }
            if (! empty($decoded['kode_barang'])) {
                $parts[] = "Kode: {$decoded['kode_barang']}";
            }
            if (! empty($decoded['satuan'])) {
                $parts[] = "Satuan: {$decoded['satuan']}";
            }
            if (isset($decoded['stok_ready'])) {
                $parts[] = "Stok: {$decoded['stok_ready']}";
            }

            return ! empty($parts) ? implode(' · ', $parts) : 'Pembaruan data master barang';
        }

        if ($action === 'barang.deactivated') {
            return 'Status barang diubah menjadi nonaktif';
        }

        if ($action === 'pic.created') {
            $parts = [];
            if (! empty($decoded['nama'])) {
                $parts[] = "Nama: {$decoded['nama']}";
            }
            if (! empty($decoded['departemen'])) {
                $parts[] = "Dept: {$decoded['departemen']}";
            }
            if (! empty($decoded['nomor_identitas'])) {
                $parts[] = "NIK: {$decoded['nomor_identitas']}";
            }

            return ! empty($parts) ? implode(' · ', $parts) : 'Pendaftaran PIC lapangan baru';
        }

        if ($action === 'pic.updated') {
            return 'Pembaruan informasi data PIC lapangan';
        }

        if ($action === 'pic.deactivated') {
            return 'Status PIC diubah menjadi nonaktif';
        }

        if ($action === 'teknisi.created') {
            $parts = [];
            if (! empty($decoded['nama'])) {
                $parts[] = "Nama: {$decoded['nama']}";
            }
            if (! empty($decoded['keahlian'])) {
                $parts[] = "Keahlian: {$decoded['keahlian']}";
            }
            if (! empty($decoded['kontak'])) {
                $parts[] = "Kontak: {$decoded['kontak']}";
            }

            return ! empty($parts) ? implode(' · ', $parts) : 'Pendaftaran teknisi maintenance baru';
        }

        if ($action === 'teknisi.updated') {
            return 'Pembaruan data teknisi maintenance';
        }

        if ($action === 'teknisi.deactivated') {
            return 'Status teknisi diubah menjadi nonaktif';
        }

        $readable = [];
        $keyLabels = [
            'kode_barang' => 'Kode',
            'nama_barang' => 'Nama',
            'satuan' => 'Satuan',
            'stok_ready' => 'Stok Ready',
            'stok_repair' => 'Stok Repair',
            'stok_scrap' => 'Stok Scrap',
            'nama' => 'Nama',
            'keahlian' => 'Keahlian',
            'kontak' => 'Kontak',
            'departemen' => 'Departemen',
            'lokasi' => 'Lokasi',
            'nomor_identitas' => 'NIK',
            'jumlah' => 'Jumlah',
            'hasil' => 'Hasil',
            'status' => 'Status',
        ];

        foreach ($decoded as $k => $v) {
            if (is_array($v)) {
                continue;
            }
            $label = $keyLabels[$k] ?? ucwords(str_replace('_', ' ', $k));
            $readable[] = "{$label}: {$v}";
        }

        return ! empty($readable) ? implode(' · ', $readable) : 'Aktivitas pembaruan data sistem';
    }

    public function audit(Request $request): Response
    {
        abort_unless($request->user()?->email === User::SUPER_ADMIN_EMAIL, 403, 'Akses ditolak. Fitur Audit Trail hanya untuk Administrator Utama ('.User::SUPER_ADMIN_EMAIL.').');

        $search = $request->string('search')->trim()->toString();
        $logs = DB::table('inventory_audit_logs')->leftJoin('users', 'inventory_audit_logs.user_id', '=', 'users.id')
            ->select('inventory_audit_logs.*', 'users.name as actor_name');
        if ($search) {
            $logs->where(fn ($q) => $q->where('aksi', 'like', "%$search%")
                ->orWhere('users.name', 'like', "%$search%"));
        }

        return Inertia::render('Audit/Index', [
            'activities' => $logs->orderByDesc('inventory_audit_logs.id')->paginate(15)->withQueryString()
                ->through(fn ($log) => [
                    ...((array) $log),
                    'action' => self::ACTION_LABELS[$log->aksi] ?? $log->aksi,
                    'action_label' => self::ACTION_LABELS[$log->aksi] ?? $log->aksi,
                    'subject_label' => self::SUBJECT_LABELS[$log->subject_type] ?? (class_basename($log->subject_type ?? '') ?: '—'),
                    'subject_type_label' => self::SUBJECT_LABELS[$log->subject_type] ?? (class_basename($log->subject_type ?? '') ?: '—'),
                    'user' => ['name' => $log->actor_name ?: 'Sistem'],
                    'actor' => ['name' => $log->actor_name ?: 'Sistem'],
                    'description' => $this->formatPerubahan($log->perubahan, $log->aksi),
                    'perubahan_ringkasan' => $this->formatPerubahan($log->perubahan, $log->aksi),
                    'created_at_human' => $log->created_at ? Carbon::parse($log->created_at)->timezone('Asia/Jakarta')->translatedFormat('d M Y, H:i').' WIB' : '—',
                ]),
            'filters' => ['search' => $search],
        ]);
    }

    public function userIndex(Request $request): Response
    {
        abort_unless($request->user()?->email === User::SUPER_ADMIN_EMAIL, 403, 'Akses ditolak. Fitur Kelola Pengguna hanya untuk Administrator Utama ('.User::SUPER_ADMIN_EMAIL.').');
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

    public function stockAdjustmentIndex(Request $request): Response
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
            'canManage' => $this->canManageInventory($request),
        ]);
    }

    public function reportIndex(Request $request): Response
    {
        $type = $request->query('type', 'penukaran');
        $startDate = $request->query('start_date', now()->startOfMonth()->format('Y-m-d'));
        $endDate = $request->query('end_date', now()->format('Y-m-d'));
        $start = $startDate.' 00:00:00';
        $end = $endDate.' 23:59:59';

        $summary = [];
        $records = [];

        if ($type === 'penukaran') {
            $baseQuery = TransaksiPenukaran::with(['masterBarang', 'barangPengganti', 'picLapangan', 'dibuatOleh'])
                ->whereBetween('diterima_at', [$start, $end]);

            $total = (clone $baseQuery)->count();
            $reversed = (clone $baseQuery)->where('is_reversed', true)->count();
            $activeQuery = (clone $baseQuery)->where('is_reversed', false);
            $totalUnit = (int) (clone $activeQuery)->sum('jumlah');
            $repair = (clone $activeQuery)->where('status_awal', 'repair')->count();
            $scrap = (clone $activeQuery)->where('status_awal', 'scrap')->count();

            $summary = [
                'total_transaksi' => $total,
                'total_unit' => $totalUnit,
                'total_repair' => $repair,
                'total_scrap' => $scrap,
                'total_batal' => $reversed,
            ];

            $records = (clone $baseQuery)->latest('diterima_at')->paginate(15)->withQueryString();
        } elseif ($type === 'wo') {
            $baseQuery = WorkOrder::with(['masterBarang', 'teknisi'])
                ->whereBetween('dibuat_at', [$start, $end]);

            $total = (clone $baseQuery)->count();
            $open = (clone $baseQuery)->where('status', 'open')->count();
            $inProgress = (clone $baseQuery)->where('status', 'in_progress')->count();
            $completed = (clone $baseQuery)->where('status', 'completed')->count();
            $failed = (clone $baseQuery)->where('status', 'failed')->count();
            $cancelled = (clone $baseQuery)->where('status', 'cancelled')->count();

            $summary = [
                'total_wo' => $total,
                'open' => $open,
                'in_progress' => $inProgress,
                'completed' => $completed,
                'failed' => $failed,
                'cancelled' => $cancelled,
            ];

            $records = (clone $baseQuery)->latest('dibuat_at')->paginate(15)->withQueryString();
        } else {
            $baseQuery = StockAdjustment::with(['barang', 'user'])
                ->whereBetween('created_at', [$start, $end]);

            $total = (clone $baseQuery)->count();
            $netSelisih = (clone $baseQuery)->sum('selisih');
            $positif = (clone $baseQuery)->where('selisih', '>', 0)->count();
            $negatif = (clone $baseQuery)->where('selisih', '<', 0)->count();

            $summary = [
                'total_opname' => $total,
                'net_selisih' => $netSelisih,
                'positif' => $positif,
                'negatif' => $negatif,
            ];

            $records = (clone $baseQuery)->latest()->paginate(15)->withQueryString();
        }

        return Inertia::render('Report/Index', [
            'type' => $type,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'summary' => $summary,
            'records' => $records,
        ]);
    }

    public function profileEdit(Request $request): Response
    {
        return Inertia::render('Profile/Edit', [
            'user' => $request->user(),
        ]);
    }

    public function backupIndex(Request $request): Response
    {
        abort_unless($request->user()?->email === User::SUPER_ADMIN_EMAIL, 403, 'Akses ditolak. Fitur Cadangan Database hanya untuk Administrator Utama ('.User::SUPER_ADMIN_EMAIL.').');
        $database = config('database.connections.mysql.database');

        $pdo = DB::connection()->getPdo();
        $tables = [];
        $totalBytes = 0;

        $stmt = $pdo->query("
            SELECT table_name, data_length, index_length, table_rows
            FROM information_schema.TABLES
            WHERE table_schema = '{$database}'
            ORDER BY table_name ASC
        ");

        while ($rawRow = $stmt->fetch(\PDO::FETCH_ASSOC)) {
            $row = array_change_key_case($rawRow, CASE_LOWER);
            $size = (int) ($row['data_length'] ?? 0) + (int) ($row['index_length'] ?? 0);
            $totalBytes += $size;
            $tables[] = [
                'name' => $row['table_name'] ?? '',
                'rows' => (int) ($row['table_rows'] ?? 0),
                'size_kb' => round($size / 1024, 2),
            ];
        }

        return Inertia::render('Backup/Index', [
            'database' => [
                'name' => $database,
                'engine' => 'MySQL 8.0',
                'host' => config('database.connections.mysql.host').':'.config('database.connections.mysql.port'),
                'total_tables' => count($tables),
                'total_size_mb' => round($totalBytes / (1024 * 1024), 2),
            ],
            'tables' => $tables,
        ]);
    }
}

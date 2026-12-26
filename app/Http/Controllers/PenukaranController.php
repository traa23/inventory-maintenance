<?php

namespace App\Http\Controllers;

use App\Models\MasterBarang;
use App\Models\PicLapangan;
use App\Models\Teknisi;
use App\Models\TransaksiPenukaran;
use App\Models\WorkOrder;
use App\Services\InventoryPresenter;
use App\Services\InventoryService;
use App\Services\PhotoStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PenukaranController extends Controller
{
    public function __construct(private readonly InventoryService $inventory, private readonly InventoryPresenter $presenter, private readonly PhotoStorage $photos) {}

    public function index(Request $request): Response
    {
        $query = TransaksiPenukaran::with(InventoryPresenter::PENUKARAN_ROW_RELATIONS);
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
            'penukaran' => $query->latest('id')->paginate(15)->withQueryString()->through(fn ($trx) => $this->presenter->penukaranRow($trx)),
            'filters' => ['search' => $search ?? ''], 'canManage' => (bool) $request->user()?->aktif,
        ]);
    }

    public function create(Request $request): Response
    {
        abort_unless((bool) $request->user()?->aktif, 403);

        return Inertia::render('Penukaran/Create', [
            'barang' => MasterBarang::where('aktif', true)->orderBy('kode_barang', 'asc')->get()->map(fn ($item) => $this->presenter->barang($item)),
            'pic' => PicLapangan::where('aktif', true)->orderBy('nama')->get(),
            'teknisi' => Teknisi::where('aktif', true)->orderBy('nama')->get(),
        ]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $id = $this->userId($request);
        $data = $request->validate([
            'master_barang_id' => ['required', 'integer', 'exists:master_barangs,id'],
            'replacement_barang_id' => ['required', 'integer', 'exists:master_barangs,id'],
            'pic_lapangan_id' => ['required', 'integer', 'exists:pic_lapangans,id'],
            'teknisi_id' => ['required_if:status_awal,repair', 'nullable', 'integer', 'exists:teknisis,id'],
            'jumlah' => ['required', 'integer', 'min:1', 'max:'.MasterBarang::MAX_STOCK],
            'status_awal' => ['required', Rule::in(['repair', 'scrap'])],
            'uraian_kerusakan' => ['nullable', 'string', 'max:10000'],
            'prioritas' => ['nullable', Rule::in(array_keys(WorkOrder::PRIORITIES))],
            'target_selesai' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'foto_before' => ['nullable', 'image', 'max:5120'],
        ], ['target_selesai.after_or_equal' => 'Target selesai tidak boleh sebelum hari ini.']);
        $pic = PicLapangan::findOrFail($data['pic_lapangan_id']);
        $tech = isset($data['teknisi_id']) ? Teknisi::findOrFail($data['teknisi_id']) : null;
        if (! $pic->aktif) {
            throw ValidationException::withMessages([
                'pic_lapangan_id' => 'Personel PIC Lapangan yang dipilih berstatus non-aktif dalam sistem administrasi.',
            ]);
        }
        if ($data['status_awal'] === 'repair' && ! $tech?->aktif) {
            throw ValidationException::withMessages([
                'teknisi_id' => 'Teknisi maintenance yang dipilih berstatus non-aktif dalam daftar personel.',
            ]);
        }
        $data['pic_nama'] = $pic->nama;
        $data['pic_identitas'] = $pic->nomor_identitas;
        $data['teknisi_nama'] = $tech?->nama;

        // Handle optional photo with compression
        $path = null;
        if ($request->hasFile('foto_before')) {
            $path = $this->photos->store($request->file('foto_before'), 'inventory/before');
        }

        try {
            $data['foto_before'] = $path;
            $trx = $this->inventory->exchange($data, $id);
        } catch (\Throwable $exception) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $exception;
        }

        if ($this->wantsInertia($request)) {
            return redirect()->route('penukaran.show', $trx)
                ->with('success', 'Transaksi penukaran berhasil diterbitkan secara resmi dengan nomor dokumen '.$trx->nomor_transaksi.'.');
        }

        return response()->json($trx, 201);
    }

    public function show(TransaksiPenukaran $penukaran): Response
    {
        return Inertia::render('Penukaran/Show', ['penukaran' => $this->presenter->penukaran($penukaran)]);
    }

    public function reverse(Request $request, TransaksiPenukaran $penukaran): JsonResponse|RedirectResponse
    {
        $id = $this->userId($request);
        $data = $request->validate([
            'alasan' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        $reversed = $this->inventory->reverseExchange($penukaran, $data['alasan'], $id);

        if ($this->wantsInertia($request)) {
            return redirect()->route('penukaran.show', $reversed)
                ->with('success', 'Transaksi penukaran berhasil dibatalkan (reversal) dan alokasi stok peralatan telah dipulihkan secara otomatis.');
        }

        return response()->json($reversed);
    }

    public function export(Request $request): StreamedResponse
    {
        $this->userId($request);
        $filename = 'rekap-penukaran-'.date('Ymd-His').'.csv';

        $query = TransaksiPenukaran::with(['masterBarang', 'barangPengganti', 'picLapangan', 'dibuatOleh'])
            ->orderByDesc('id');

        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('nomor_transaksi', 'like', "%{$search}%")
                    ->orWhere('nama_pekerja_lapangan', 'like', "%{$search}%")
                    ->orWhereHas('masterBarang', fn ($b) => $b->where('nama_barang', 'like', "%{$search}%")->orWhere('kode_barang', 'like', "%{$search}%"));
            });
        }

        if ($start = $request->query('start_date')) {
            $query->whereDate('diterima_at', '>=', $start);
        }
        if ($end = $request->query('end_date')) {
            $query->whereDate('diterima_at', '<=', $end);
        }

        return response()->streamDownload(function () use ($query) {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF).chr(0xBB).chr(0xBF));
            fputcsv($handle, [
                'No', 'Nomor Transaksi', 'Dokumen PB', 'Tanggal Diterima (WIB)',
                'PIC Lapangan', 'NIK PIC', 'Departemen', 'Barang Rusak (Kode)', 'Nama Barang Rusak',
                'Barang Pengganti (Kode)', 'Nama Barang Pengganti', 'Jumlah Unit', 'Satuan',
                'Status Awal', 'Uraian Kerusakan', 'Diterima Oleh', 'Status Reversal', 'Alasan Reversal',
            ]);

            $no = 1;
            $query->chunk(250, function ($records) use ($handle, &$no) {
                foreach ($records as $r) {
                    fputcsv($handle, [
                        $no++,
                        $r->nomor_transaksi,
                        $r->nomor_dokumen_pb ?: '-',
                        $r->diterima_at ? $r->diterima_at->timezone('Asia/Jakarta')->format('Y-m-d H:i') : '-',
                        $r->nama_pekerja_lapangan,
                        $r->nomor_identitas_pekerja ?: '-',
                        $r->departemen ?: ($r->picLapangan?->departemen ?: '-'),
                        $r->masterBarang?->kode_barang ?: '-',
                        $r->masterBarang?->nama_barang ?: '-',
                        $r->barangPengganti?->kode_barang ?: '-',
                        $r->barangPengganti?->nama_barang ?: '-',
                        $r->jumlah,
                        $r->satuan ?: ($r->masterBarang?->satuan ?: 'Ea'),
                        strtoupper($r->status_awal),
                        $r->uraian_kerusakan ?: '-',
                        $r->dibuatOleh?->name ?: 'Admin',
                        $r->is_reversed ? 'DIBATALKAN' : 'AKTIF',
                        $r->alasan_reversal ?: '-',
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

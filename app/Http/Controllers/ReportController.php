<?php

namespace App\Http\Controllers;

use App\Models\StockAdjustment;
use App\Models\TransaksiPenukaran;
use App\Models\WorkOrder;
use App\Services\Spreadsheet;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function index(Request $request): Response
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

    public function export(Request $request, Spreadsheet $spreadsheet): StreamedResponse
    {
        $this->userId($request);
        $start = $request->query('start_date', now()->startOfMonth()->format('Y-m-d'));
        $end = $request->query('end_date', now()->format('Y-m-d'));
        $period = [$start.' 00:00:00', $end.' 23:59:59'];

        [$name, $title, $headings, $rows] = match ($request->query('type', 'penukaran')) {
            'penukaran' => [
                'laporan-penukaran',
                'Laporan Rekapitulasi Penukaran Barang',
                ['No Transaksi', 'Tanggal', 'Barang Rusak', 'Barang Pengganti', 'Jumlah', 'Status Awal', 'PIC Lapangan', 'Departemen', 'Status Reversal', 'Petugas Gudang'],
                TransaksiPenukaran::with(['masterBarang', 'barangPengganti', 'picLapangan', 'dibuatOleh'])
                    ->whereBetween('diterima_at', $period)
                    ->latest('diterima_at')
                    ->get()
                    ->map(fn (TransaksiPenukaran $r) => [
                        $r->nomor_transaksi,
                        $r->diterima_at,
                        $r->masterBarang?->nama_barang ?? '-',
                        $r->barangPengganti?->nama_barang ?? '-',
                        $r->jumlah,
                        strtoupper($r->status_awal),
                        $r->nama_pekerja_lapangan,
                        $r->picLapangan?->departemen ?? '-',
                        $r->is_reversed ? 'DIBATALKAN' : 'AKTIF',
                        $r->dibuatOleh?->name ?? 'Sistem',
                    ]),
            ],
            'wo' => [
                'laporan-work-order',
                'Laporan Rekapitulasi Work Order Maintenance',
                ['No WO', 'Tanggal Dibuat', 'Barang', 'Teknisi', 'Status', 'Detail Kerusakan', 'Hasil Perbaikan', 'Tanggal Selesai'],
                WorkOrder::with(['masterBarang', 'teknisi'])
                    ->whereBetween('dibuat_at', $period)
                    ->latest('dibuat_at')
                    ->get()
                    ->map(fn (WorkOrder $r) => [
                        $r->nomor_wo,
                        $r->dibuat_at,
                        $r->masterBarang?->nama_barang ?? '-',
                        $r->nama_teknisi ?? $r->teknisi?->nama ?? '-',
                        strtoupper($r->status),
                        $r->detail_kerusakan ?? '-',
                        $r->rincian_perbaikan ?? '-',
                        $r->ditutup_at,
                    ]),
            ],
            default => [
                'laporan-penyesuaian-stok',
                'Laporan Rekapitulasi Penyesuaian Stok & Opname',
                StockAdjustment::EXPORT_HEADINGS,
                StockAdjustment::with(['barang', 'user'])
                    ->whereBetween('created_at', $period)
                    ->latest()
                    ->get()
                    ->map->exportRow(),
            ],
        };

        return $spreadsheet->download($name, $headings, $rows, intro: [
            [$title.' - PT Besmindo Materi Sewatama'],
            ["Periode: {$start} s/d {$end}"],
        ]);
    }
}

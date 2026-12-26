<?php

namespace App\Http\Controllers;

use App\Models\StockAdjustment;
use App\Models\TransaksiPenukaran;
use App\Models\WorkOrder;
use Carbon\Carbon;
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

    public function export(Request $request): StreamedResponse
    {
        $this->userId($request);
        $type = $request->query('type', 'penukaran');
        $start = $request->query('start_date', now()->startOfMonth()->format('Y-m-d')).' 00:00:00';
        $end = $request->query('end_date', now()->format('Y-m-d')).' 23:59:59';

        $filename = 'rekap_'.$type.'_'.now()->format('Ymd_His').'.csv';

        return response()->streamDownload(function () use ($type, $start, $end) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");

            if ($type === 'penukaran') {
                fputcsv($handle, ['LAPORAN REKAPITULASI PENUKARAN BARANG - PT BESMINDO MATERI SEWATAMA']);
                fputcsv($handle, ['Periode:', $start, 's/d', $end]);
                fputcsv($handle, []);
                fputcsv($handle, ['NO TRANSAKSI', 'TANGGAL', 'BARANG RUSAK', 'BARANG PENGGANTI', 'JUMLAH', 'STATUS AWAL', 'PIC LAPANGAN', 'DEPARTEMEN', 'STATUS REVERSAL', 'PETUGAS GUDANG']);

                $records = TransaksiPenukaran::with(['masterBarang', 'barangPengganti', 'picLapangan', 'dibuatOleh'])
                    ->whereBetween('diterima_at', [$start, $end])
                    ->latest('diterima_at')
                    ->get();

                foreach ($records as $r) {
                    fputcsv($handle, [
                        $r->nomor_transaksi,
                        $r->diterima_at ? Carbon::parse($r->diterima_at)->format('Y-m-d H:i') : '-',
                        $r->masterBarang?->nama_barang ?? '-',
                        $r->barangPengganti?->nama_barang ?? '-',
                        $r->jumlah,
                        strtoupper($r->status_awal),
                        $r->nama_pekerja_lapangan,
                        $r->picLapangan?->departemen ?? '-',
                        $r->is_reversed ? 'DIBATALKAN' : 'AKTIF',
                        $r->dibuatOleh?->name ?? 'Sistem',
                    ]);
                }
            } elseif ($type === 'wo') {
                fputcsv($handle, ['LAPORAN REKAPITULASI WORK ORDER MAINTENANCE - PT BESMINDO MATERI SEWATAMA']);
                fputcsv($handle, ['Periode:', $start, 's/d', $end]);
                fputcsv($handle, []);
                fputcsv($handle, ['NO WO', 'TANGGAL DIBUAT', 'BARANG', 'TEKNISI', 'STATUS', 'DETAIL KERUSAKAN', 'HASIL PERBAIKAN', 'TANGGAL SELESAI']);

                $records = WorkOrder::with(['masterBarang', 'teknisi'])
                    ->whereBetween('dibuat_at', [$start, $end])
                    ->latest('dibuat_at')
                    ->get();

                foreach ($records as $r) {
                    fputcsv($handle, [
                        $r->nomor_wo,
                        $r->dibuat_at ? Carbon::parse($r->dibuat_at)->format('Y-m-d H:i') : '-',
                        $r->masterBarang?->nama_barang ?? '-',
                        $r->nama_teknisi ?? $r->teknisi?->nama ?? '-',
                        strtoupper($r->status),
                        $r->detail_kerusakan ?? '-',
                        $r->rincian_perbaikan ?? '-',
                        $r->ditutup_at ? Carbon::parse($r->ditutup_at)->format('Y-m-d H:i') : '-',
                    ]);
                }
            } else {
                fputcsv($handle, ['LAPORAN REKAPITULASI PENYESUAIAN STOK & OPNAME - PT BESMINDO MATERI SEWATAMA']);
                fputcsv($handle, ['Periode:', $start, 's/d', $end]);
                fputcsv($handle, []);
                fputcsv($handle, ['ID', 'WAKTU', 'KODE BARANG', 'NAMA BARANG', 'JENIS PENYESUAIAN', 'STOK SEBELUM', 'STOK SESUDAH', 'SELISIH', 'PETUGAS', 'ALASAN']);

                $records = StockAdjustment::with(['barang', 'user'])
                    ->whereBetween('created_at', [$start, $end])
                    ->latest()
                    ->get();

                foreach ($records as $r) {
                    fputcsv($handle, [
                        $r->id,
                        $r->created_at->format('Y-m-d H:i'),
                        $r->barang?->kode_barang ?? '-',
                        $r->barang?->nama_barang ?? '-',
                        strtoupper($r->jenis_penyesuaian),
                        $r->stok_sebelum,
                        $r->stok_sesudah,
                        ($r->selisih > 0 ? '+'.$r->selisih : $r->selisih),
                        $r->user?->name ?? 'Sistem',
                        $r->alasan,
                    ]);
                }
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}

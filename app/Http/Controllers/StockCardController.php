<?php

namespace App\Http\Controllers;

use App\Models\MasterBarang;
use App\Services\Spreadsheet;
use App\Services\StockCard;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StockCardController extends Controller
{
    public function __construct(private readonly StockCard $card) {}

    public function show(Request $request, MasterBarang $barang): Response
    {
        $filters = $this->filters($request);

        return Inertia::render('Barang/StockCard', [
            'barang' => $barang->only('id', 'kode_barang', 'nama_barang', 'part_number', 'satuan', 'stok_ready', 'min_stok', 'lokasi_rak'),
            'summary' => $this->card->summary($barang, $filters['start_date'], $filters['end_date']),
            'movements' => $this->card->movements($barang, $filters['start_date'], $filters['end_date'])
                ->paginate(20)->withQueryString()->through(fn (object $row) => [
                    'id' => $row->jenis.'-'.$row->ref_id,
                    'waktu' => Carbon::parse($row->waktu),
                    'jenis' => StockCard::KINDS[$row->jenis],
                    'nomor' => $row->nomor,
                    'url' => match ($row->jenis) {
                        'penukaran', 'penukaran_batal' => route('penukaran.show', $row->ref_id, false),
                        'wo' => route('wo.show', $row->ref_id, false),
                        'masuk', 'masuk_batal' => route('stock-in.index', ['search' => $row->nomor], false),
                        default => null,
                    },
                    'perubahan' => (int) $row->perubahan,
                    'sisa' => (int) $row->sisa,
                    'keterangan' => $row->keterangan,
                    'petugas' => $row->petugas,
                ]),
            'filters' => $filters,
        ]);
    }

    public function export(Request $request, MasterBarang $barang, Spreadsheet $spreadsheet): StreamedResponse
    {
        $filters = $this->filters($request);
        $summary = $this->card->summary($barang, $filters['start_date'], $filters['end_date']);
        $rows = $this->card->movements($barang, $filters['start_date'], $filters['end_date']);

        return $spreadsheet->download(
            'kartu-stok-'.str($barang->kode_barang)->slug(),
            ['Waktu', 'Jenis', 'Nomor', 'Masuk', 'Keluar', 'Sisa', 'Keterangan', 'Petugas'],
            $rows->cursor()->map(fn (object $row) => [
                Carbon::parse($row->waktu), StockCard::KINDS[$row->jenis], $row->nomor ?? '-',
                max(0, (int) $row->perubahan), max(0, -(int) $row->perubahan), (int) $row->sisa,
                $row->keterangan ?: '-', $row->petugas ?? 'Sistem',
            ]),
            intro: [
                ["Kartu Stok Ready: {$barang->kode_barang} - {$barang->nama_barang}"],
                ['Periode: '.($filters['start_date'] ?: 'awal').' s/d '.($filters['end_date'] ?: 'sekarang')],
                ['Stok awal', $summary['awal'], 'Masuk', $summary['masuk'], 'Keluar', $summary['keluar'], 'Stok akhir', $summary['akhir']],
            ],
        );
    }
}

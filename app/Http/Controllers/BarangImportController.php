<?php

namespace App\Http\Controllers;

use App\Models\MasterBarang;
use App\Services\BarangImport;
use App\Services\Spreadsheet;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BarangImportController extends Controller
{
    /** Session key with the original name of the uploaded file. */
    private const string FILE_NAME = 'barang_import_name';

    public function __construct(private readonly BarangImport $import) {}

    public function show(Request $request): Response
    {
        $path = $this->path($request);
        $isWaiting = Storage::disk('local')->exists($path);

        return Inertia::render('Barang/Import', [
            'preview' => $isWaiting ? [
                'name' => $this->fileName($request),
                ...$this->import->preview(Storage::disk('local')->path($path)),
            ] : null,
        ]);
    }

    /**
     * Download an empty template, or one with every active item. The system stock is only there to compare with.
     */
    public function template(Request $request, Spreadsheet $spreadsheet): StreamedResponse
    {
        $items = $request->boolean('isi')
            ? MasterBarang::where('aktif', true)->orderBy('kode_barang')->lazy(250)->map(fn (MasterBarang $item) => [
                $item->kode_barang, $item->nama_barang, $item->part_number ?? '', $item->kategori ?? '', $item->satuan,
                $item->lokasi_rak ?? '', $item->spesifikasi ?? '', $item->min_stok, null, $item->stok_ready,
            ])
            : [];

        return $spreadsheet->download(
            $request->boolean('isi') ? 'data-barang' : 'template-barang',
            [...array_values(BarangImport::COLUMNS), 'Stok Sistem (info)'],
            $items,
            notes: [
                'Cara mengisi:',
                '1. Kode Barang wajib diisi. Kode yang sudah ada akan diperbarui, kode baru akan ditambahkan.',
                '2. Barang baru wajib punya Nama Barang dan Satuan.',
                '3. Sel yang dikosongkan tidak mengubah data yang sudah ada.',
                '4. Stok Fisik diisi hasil hitung di gudang. Selisihnya tercatat sebagai Penyesuaian Stok. Kosongkan kalau belum dihitung.',
                '5. Stok Sistem (info) hanya untuk pembanding dan tidak dibaca saat diunggah.',
                '6. Judul kolom jangan diubah. Urutan kolom boleh berbeda.',
            ],
        );
    }

    public function upload(Request $request): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'extensions:xlsx', 'max:5120']], [
            'file.extensions' => 'Pilih file Excel berakhiran .xlsx. File .xls atau .csv perlu disimpan ulang sebagai .xlsx dulu.',
        ]);
        $file = $request->file('file');
        $this->import->preview($file->getRealPath());

        $file->storeAs(dirname($this->path($request)), basename($this->path($request)), 'local');
        $request->session()->put(self::FILE_NAME, mb_substr($file->getClientOriginalName(), 0, 150));

        return redirect()->route('barang.import');
    }

    public function save(Request $request): RedirectResponse
    {
        $data = $request->validate(['fingerprint' => ['required', 'string']]);
        $path = $this->path($request);
        if (! Storage::disk('local')->exists($path)) {
            throw ValidationException::withMessages(['file' => 'File impor sudah tidak ada. Unggah ulang filenya.']);
        }

        $counts = $this->import->save(Storage::disk('local')->path($path), $data['fingerprint'], $this->fileName($request), $this->userId($request));
        $this->forget($request);

        return redirect()->route('barang.index')->with('success', "Impor selesai: {$counts['baru']} barang baru, {$counts['ubah']} diperbarui"
            .($counts['salah'] ? ", {$counts['salah']} baris dilewati." : '.'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        $this->forget($request);

        return redirect()->route('barang.import');
    }

    private function forget(Request $request): void
    {
        Storage::disk('local')->delete($this->path($request));
        $request->session()->forget(self::FILE_NAME);
    }

    private function fileName(Request $request): string
    {
        return $request->session()->get(self::FILE_NAME, 'barang.xlsx');
    }

    /**
     * Every user has one waiting file, which a new upload replaces.
     */
    private function path(Request $request): string
    {
        return "imports/barang-{$this->userId($request)}.xlsx";
    }
}

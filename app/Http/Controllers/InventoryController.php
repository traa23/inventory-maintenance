<?php

namespace App\Http\Controllers;

use App\Models\MasterBarang;
use App\Models\PicLapangan;
use App\Models\StockAdjustment;
use App\Models\Teknisi;
use App\Models\TransaksiPenukaran;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\InventoryService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Register routes behind auth + web middleware; methods also enforce active accounts.
 * All writes use server-side identity, timestamps, and audited stock mutations.
 *
 * Inertia form submissions receive a redirect back, while API/JSON requests
 * still receive a JsonResponse.
 */
class InventoryController extends Controller
{
    /** Highest quantity accepted by any stock input. */
    private const int MAX_STOCK = 1_000_000;

    public function __construct(private readonly InventoryService $inventory) {}

    /**
     * Validate the authenticated user is active. All active users can perform CRUD.
     */
    private function user(Request $request): int
    {
        abort_unless($request->user() && $request->user()->aktif, 403);

        return $request->user()->id;
    }

    /**
     * Determine whether the current request expects an Inertia response (redirect).
     */
    private function wantsInertia(Request $request): bool
    {
        return $request->header('X-Inertia') === 'true';
    }

    /**
     * Return a redirect for Inertia requests or a JSON response for API callers.
     */
    private function respond(Request $request, mixed $data, int $status = 200, ?string $flashMessage = null): JsonResponse|RedirectResponse
    {
        if ($this->wantsInertia($request)) {
            $redirect = redirect()->back();
            if ($flashMessage) {
                $redirect->with('success', $flashMessage);
            }

            return $redirect;
        }

        return response()->json($data, $status);
    }

    /**
     * Compress an uploaded image to reduce storage size.
     * Returns the stored path.
     */
    private function compressAndStore(UploadedFile $file, string $directory): string
    {
        $image = @imagecreatefromstring(file_get_contents($file->getPathname()));
        if (! $image) {
            // Fallback: store without compression if GD can't process it
            return $file->store($directory, 'local');
        }

        // Phone cameras store the rotation as metadata, which is lost once the image is re-encoded
        $orientation = $file->getMimeType() === 'image/jpeg' ? (@exif_read_data($file->getPathname())['Orientation'] ?? 1) : 1;
        $angle = [3 => 180, 6 => -90, 8 => 90][$orientation] ?? 0;
        if ($angle !== 0) {
            $image = imagerotate($image, $angle, 0);
        }

        // WebP cannot be written from palette images such as GIF and 8-bit PNG
        imagepalettetotruecolor($image);
        imagealphablending($image, false);
        imagesavealpha($image, true);

        // Resize if larger than 1280px on any side (optimal resolution for physical tools inspection)
        $width = imagesx($image);
        $height = imagesy($image);
        $maxDimension = 1280;

        if ($width > $maxDimension || $height > $maxDimension) {
            $ratio = min($maxDimension / $width, $maxDimension / $height);
            $newWidth = (int) round($width * $ratio);
            $newHeight = (int) round($height * $ratio);
            $resized = imagecreatetruecolor($newWidth, $newHeight);
            imagealphablending($resized, false);
            imagesavealpha($resized, true);
            imagecopyresampled($resized, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
            imagedestroy($image);
            $image = $resized;
        }

        // Prefer modern WebP format for ultra-lightweight file size (~80% lighter than standard JPEG)
        if (function_exists('imagewebp')) {
            $filename = uniqid('img_', true).'.webp';
            $tempPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.$filename;
            imagewebp($image, $tempPath, 72);
        } else {
            $filename = uniqid('img_', true).'.jpg';
            $tempPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.$filename;
            imagejpeg($image, $tempPath, 70);
        }

        imagedestroy($image);

        $storedPath = $directory.'/'.$filename;
        Storage::disk('local')->put($storedPath, file_get_contents($tempPath));
        @unlink($tempPath);

        return $storedPath;
    }

    public function indexBarang(Request $request): JsonResponse
    {
        $this->user($request);

        return response()->json(MasterBarang::query()->orderBy('nama_barang')->paginate(25));
    }

    public function storeBarang(Request $request): JsonResponse|RedirectResponse
    {
        $id = $this->user($request);
        $data = $request->validate([
            'kode_barang' => ['required', 'string', 'max:100', 'unique:master_barangs,kode_barang'],
            'nama_barang' => ['required', 'string', 'max:255'],
            'part_number' => ['nullable', 'string', 'max:100'],
            'kategori' => ['nullable', 'string', 'max:100'],
            'satuan' => ['required', 'string', 'max:50'],
            'spesifikasi' => ['nullable', 'string', 'max:10000'],
            'stok_ready' => ['sometimes', 'integer', 'min:0', 'max:'.self::MAX_STOCK],
            'min_stok' => ['sometimes', 'integer', 'min:0', 'max:'.self::MAX_STOCK],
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

    public function updateBarang(Request $request, MasterBarang $barang): JsonResponse|RedirectResponse
    {
        $id = $this->user($request);
        $data = $request->validate([
            'kode_barang' => ['sometimes', 'required', 'string', 'max:100', Rule::unique('master_barangs', 'kode_barang')->ignore($barang->id)],
            'nama_barang' => ['sometimes', 'required', 'string', 'max:255'],
            'part_number' => ['nullable', 'string', 'max:100'],
            'kategori' => ['nullable', 'string', 'max:100'],
            'satuan' => ['sometimes', 'required', 'string', 'max:50'],
            'spesifikasi' => ['nullable', 'string', 'max:10000'],
            'stok_ready' => ['prohibited'],
            'min_stok' => ['sometimes', 'integer', 'min:0', 'max:'.self::MAX_STOCK],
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

    public function deleteBarang(Request $request, MasterBarang $barang): JsonResponse|RedirectResponse
    {
        $id = $this->user($request);
        DB::transaction(function () use ($barang, $id) {
            // Soft deactivation preserves stock, references and history.
            $barang->update(['aktif' => false]);
            $this->inventory->audit($id, 'barang.deactivated', $barang);
        });

        return $this->respond($request, $barang->refresh(), 200, 'Status operasional peralatan '.$barang->nama_barang.' berhasil dinonaktifkan.');
    }

    public function indexPic(Request $request): JsonResponse
    {
        $this->user($request);

        return response()->json(PicLapangan::query()->orderBy('nama')->paginate(25));
    }

    public function storePic(Request $request): JsonResponse|RedirectResponse
    {
        $id = $this->user($request);
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:150'],
            'nomor_identitas' => ['nullable', 'string', 'max:100', 'unique:pic_lapangans,nomor_identitas'],
            'departemen' => ['nullable', 'string', 'max:100'],
            'lokasi' => ['nullable', 'string', 'max:100'],
            'aktif' => ['sometimes', 'boolean'],
        ]);
        $pic = DB::transaction(function () use ($data, $id) {
            $pic = PicLapangan::create($data);
            $this->inventory->audit($id, 'pic.created', $pic, $data);

            return $pic;
        });

        return $this->respond($request, $pic, 201, 'Data personel PIC Lapangan '.$pic->nama.' berhasil ditambahkan.');
    }

    public function updatePic(Request $request, PicLapangan $pic): JsonResponse|RedirectResponse
    {
        $id = $this->user($request);
        $data = $request->validate([
            'nama' => ['sometimes', 'required', 'string', 'max:150'],
            'nomor_identitas' => ['nullable', 'string', 'max:100', Rule::unique('pic_lapangans', 'nomor_identitas')->ignore($pic->id)],
            'departemen' => ['nullable', 'string', 'max:100'],
            'lokasi' => ['nullable', 'string', 'max:100'],
            'aktif' => ['sometimes', 'boolean'],
        ]);
        DB::transaction(function () use ($pic, $data, $id) {
            $pic->update($data);
            $this->inventory->audit($id, 'pic.updated', $pic, $data);
        });

        return $this->respond($request, $pic->refresh(), 200, 'Data personel PIC Lapangan '.$pic->nama.' berhasil diperbarui.');
    }

    public function deletePic(Request $request, PicLapangan $pic): JsonResponse|RedirectResponse
    {
        $id = $this->user($request);
        DB::transaction(function () use ($pic, $id) {
            $pic->update(['aktif' => false]);
            $this->inventory->audit($id, 'pic.deactivated', $pic);
        });

        return $this->respond($request, $pic->refresh(), 200, 'Status personel PIC Lapangan '.$pic->nama.' berhasil dinonaktifkan.');
    }

    public function indexTeknisi(Request $request): JsonResponse
    {
        $this->user($request);

        return response()->json(Teknisi::query()->orderBy('nama')->paginate(25));
    }

    public function storeTeknisi(Request $request): JsonResponse|RedirectResponse
    {
        $id = $this->user($request);
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:150'],
            'keahlian' => ['nullable', 'string', 'max:150'],
            'kontak' => ['nullable', 'string', 'max:100'],
            'aktif' => ['sometimes', 'boolean'],
        ]);
        $tech = DB::transaction(function () use ($data, $id) {
            $tech = Teknisi::create($data);
            $this->inventory->audit($id, 'teknisi.created', $tech, $data);

            return $tech;
        });

        return $this->respond($request, $tech, 201, 'Data personel teknisi '.$tech->nama.' berhasil ditambahkan.');
    }

    public function updateTeknisi(Request $request, Teknisi $teknisi): JsonResponse|RedirectResponse
    {
        $id = $this->user($request);
        $data = $request->validate([
            'nama' => ['sometimes', 'required', 'string', 'max:150'],
            'keahlian' => ['nullable', 'string', 'max:150'],
            'kontak' => ['nullable', 'string', 'max:100'],
            'aktif' => ['sometimes', 'boolean'],
        ]);
        DB::transaction(function () use ($teknisi, $data, $id) {
            $teknisi->update($data);
            $this->inventory->audit($id, 'teknisi.updated', $teknisi, $data);
        });

        return $this->respond($request, $teknisi->refresh(), 200, 'Data personel teknisi '.$teknisi->nama.' berhasil diperbarui.');
    }

    public function deleteTeknisi(Request $request, Teknisi $teknisi): JsonResponse|RedirectResponse
    {
        $id = $this->user($request);
        DB::transaction(function () use ($teknisi, $id) {
            $teknisi->update(['aktif' => false]);
            $this->inventory->audit($id, 'teknisi.deactivated', $teknisi);
        });

        return $this->respond($request, $teknisi->refresh(), 200, 'Status personel teknisi '.$teknisi->nama.' berhasil dinonaktifkan.');
    }

    public function indexPenukaran(Request $request): JsonResponse
    {
        $this->user($request);

        return response()->json(TransaksiPenukaran::with(['masterBarang', 'barangPengganti', 'picLapangan', 'workOrder'])->latest()->paginate(25));
    }

    public function storePenukaran(Request $request): JsonResponse|RedirectResponse
    {
        $id = $this->user($request);
        $data = $request->validate([
            'master_barang_id' => ['required', 'integer', 'exists:master_barangs,id'],
            'replacement_barang_id' => ['required', 'integer', 'exists:master_barangs,id'],
            'pic_lapangan_id' => ['required', 'integer', 'exists:pic_lapangans,id'],
            'teknisi_id' => ['required_if:status_awal,repair', 'nullable', 'integer', 'exists:teknisis,id'],
            'jumlah' => ['required', 'integer', 'min:1', 'max:'.self::MAX_STOCK],
            'status_awal' => ['required', Rule::in(['repair', 'scrap'])],
            'uraian_kerusakan' => ['nullable', 'string', 'max:10000'],
            'foto_before' => ['nullable', 'image', 'max:5120'],
        ]);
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
            $path = $this->compressAndStore($request->file('foto_before'), 'inventory/before');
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

    public function indexWorkOrder(Request $request): JsonResponse
    {
        $this->user($request);
        $data = $request->validate(['status' => ['nullable', Rule::in(['open', 'in_progress', 'completed', 'failed', 'cancelled'])], 'search' => ['nullable', 'string', 'max:255']]);
        $query = WorkOrder::with(['masterBarang', 'teknisi', 'transaksiPenukaran'])->latest();
        if (isset($data['status'])) {
            $query->where('status', $data['status']);
        }
        if (isset($data['search'])) {
            $query->where(function ($q) use ($data) {
                $q->where('nomor_wo', 'like', '%'.$data['search'].'%')->orWhereHas('masterBarang', fn ($b) => $b->where('kode_barang', 'like', '%'.$data['search'].'%'));
            });
        }

        return response()->json($query->paginate(25));
    }

    public function completeWorkOrder(Request $request, WorkOrder $workOrder): JsonResponse|RedirectResponse
    {
        $id = $this->user($request);
        $data = $request->validate([
            'hasil' => ['required', Rule::in(['berhasil', 'gagal'])],
            'rincian_perbaikan' => ['required', 'string', 'max:10000'],
            'foto_after' => ['nullable', 'array', 'max:'.WorkOrder::MAX_AFTER_PHOTOS],
            'foto_after.*' => ['image', 'max:5120'],
        ], $this->afterPhotoMessages());

        $wo = $this->storeAfterPhotos($request, fn (array $paths) => $this->inventory->complete($workOrder, [...$data, 'foto_after' => $paths], $id));

        if ($this->wantsInertia($request)) {
            $statusText = $data['hasil'] === 'berhasil' ? 'diselesaikan dengan status Siap Pakai' : 'ditutup dengan status Gagal / Afkir (Scrap)';

            return redirect()->route('wo.show', $workOrder)
                ->with('success', 'Dokumen Work Order '.$workOrder->nomor_wo.' berhasil '.$statusText.'.');
        }

        return response()->json($wo);
    }

    public function updateFotoAfter(Request $request, WorkOrder $workOrder): JsonResponse|RedirectResponse
    {
        $id = $this->user($request);
        $request->validate([
            'foto_after' => ['required', 'array', 'max:'.WorkOrder::MAX_AFTER_PHOTOS],
            'foto_after.*' => ['image', 'max:5120'],
        ], $this->afterPhotoMessages());

        $workOrder = $this->storeAfterPhotos($request, fn (array $paths) => $this->inventory->addAfterPhotos($workOrder, $paths, $id));

        if ($this->wantsInertia($request)) {
            return redirect()->route('wo.show', $workOrder)
                ->with('success', 'Foto hasil perbaikan berhasil disimpan.');
        }

        return response()->json($workOrder->refresh());
    }

    public function deleteFotoAfter(Request $request, WorkOrder $workOrder, string $photo): JsonResponse|RedirectResponse
    {
        $path = $this->inventory->removeAfterPhoto($workOrder, $photo, $this->user($request));
        Storage::disk('local')->delete($path);

        return $this->respond($request, $workOrder->refresh(), 200, 'Foto hasil perbaikan berhasil dihapus.');
    }

    /**
     * Compress the uploaded after photos and hand their paths to the callback,
     * removing the new files again when the callback fails.
     *
     * @param  \Closure(list<string>): WorkOrder  $save
     */
    private function storeAfterPhotos(Request $request, \Closure $save): WorkOrder
    {
        $paths = [];

        try {
            foreach ($request->file('foto_after', []) as $file) {
                $paths[] = $this->compressAndStore($file, 'inventory/after');
            }

            return $save($paths);
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($paths);
            throw $exception;
        }
    }

    /**
     * @return array<string, string>
     */
    private function afterPhotoMessages(): array
    {
        return [
            'foto_after.required' => 'Pilih minimal satu foto.',
            'foto_after.max' => 'Foto After maksimal '.WorkOrder::MAX_AFTER_PHOTOS.' foto.',
            'foto_after.*.image' => 'File harus berupa gambar (JPG, PNG, atau WEBP).',
            'foto_after.*.max' => 'Ukuran setiap foto maksimal 5 MB.',
            'foto_after.*.uploaded' => 'Foto gagal diunggah. Silakan coba lagi.',
        ];
    }

    public function auditLogs(Request $request): JsonResponse
    {
        $this->user($request);
        abort_unless($request->user()?->isSuperAdmin(), 403, 'Akses ditolak. Fitur Audit Trail hanya untuk Administrator Utama.');

        return response()->json(DB::table('inventory_audit_logs')->orderByDesc('id')->paginate(25));
    }

    public function dashboard(Request $request): JsonResponse
    {
        $this->user($request);

        return response()->json([
            'stok' => MasterBarang::query()->selectRaw('SUM(stok_ready) as ready, SUM(stok_repair) as repair, SUM(stok_scrap) as scrap')->first(),
            'wo' => WorkOrder::query()->selectRaw('status, COUNT(*) as jumlah')->groupBy('status')->pluck('jumlah', 'status'),
        ]);
    }

    public function printWorkOrder(Request $request, WorkOrder $workOrder): Response
    {
        $this->user($request);
        $workOrder->load(['masterBarang', 'teknisi', 'transaksiPenukaran.masterBarang', 'transaksiPenukaran.barangPengganti']);

        return response()->view('inventory.document', [
            'kind' => 'work_order',
            'trx' => $workOrder->transaksiPenukaran,
            'wo' => $workOrder,
            'before' => null,
            'after' => [],
        ])->header('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'")
            ->header('X-Content-Type-Options', 'nosniff');
    }

    public function reversePenukaran(Request $request, TransaksiPenukaran $penukaran): JsonResponse|RedirectResponse
    {
        $id = $this->user($request);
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

    public function exportPenukaran(Request $request): StreamedResponse
    {
        $this->user($request);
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

    public function exportWorkOrder(Request $request): StreamedResponse
    {
        $this->user($request);
        $filename = 'rekap-work-order-'.date('Ymd-His').'.csv';

        $query = WorkOrder::with(['masterBarang', 'teknisi', 'transaksiPenukaran', 'dibuatOleh', 'ditutupOleh'])
            ->orderByDesc('id');

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }
        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('nomor_wo', 'like', "%{$search}%")
                    ->orWhere('nama_teknisi', 'like', "%{$search}%")
                    ->orWhereHas('masterBarang', fn ($b) => $b->where('nama_barang', 'like', "%{$search}%")->orWhere('kode_barang', 'like', "%{$search}%"));
            });
        }

        return response()->streamDownload(function () use ($query) {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF).chr(0xBB).chr(0xBF));
            fputcsv($handle, [
                'No', 'Nomor WO', 'Nomor Transaksi Ref', 'Tanggal Dibuat (WIB)',
                'Kode Barang', 'Nama Barang', 'Teknisi', 'Prioritas', 'Status',
                'Detail Kerusakan', 'Rincian Perbaikan', 'Dibuat Oleh', 'Ditutup Oleh', 'Tanggal Selesai',
            ]);

            $no = 1;
            $query->chunk(250, function ($records) use ($handle, &$no) {
                foreach ($records as $r) {
                    fputcsv($handle, [
                        $no++,
                        $r->nomor_wo,
                        $r->transaksiPenukaran?->nomor_transaksi ?: '-',
                        $r->dibuat_at ? $r->dibuat_at->timezone('Asia/Jakarta')->format('Y-m-d H:i') : '-',
                        $r->masterBarang?->kode_barang ?: '-',
                        $r->masterBarang?->nama_barang ?: '-',
                        $r->nama_teknisi ?: ($r->teknisi?->nama ?: '-'),
                        strtoupper($r->prioritas ?? 'MEDIUM'),
                        strtoupper($r->status),
                        $r->detail_kerusakan ?: '-',
                        $r->rincian_perbaikan ?: '-',
                        $r->dibuatOleh?->name ?: '-',
                        $r->ditutupOleh?->name ?: '-',
                        $r->ditutup_at ? $r->ditutup_at->timezone('Asia/Jakarta')->format('Y-m-d H:i') : '-',
                    ]);
                }
            });
            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    public function exportBarang(Request $request): StreamedResponse
    {
        $this->user($request);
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

    public function storeUser(Request $request): JsonResponse|RedirectResponse
    {
        $adminId = $this->user($request);
        abort_unless($request->user()?->isSuperAdmin(), 403, 'Akses ditolak. Fitur Kelola Pengguna hanya untuk Administrator Utama.');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:6'],
            'role' => ['required', Rule::in(['admin', 'supervisor', 'operator'])],
            'departemen' => ['nullable', 'string', 'max:100'],
            'aktif' => ['sometimes', 'boolean'],
        ]);

        $data['password'] = Hash::make($data['password']);
        $user = User::create($data);
        $this->inventory->audit($adminId, 'user.created', $user, ['name' => $user->name, 'email' => $user->email, 'role' => $user->role]);

        return $this->respond($request, $user, 201, 'Akun pengguna '.$user->name.' berhasil ditambahkan.');
    }

    public function updateUser(Request $request, User $user): JsonResponse|RedirectResponse
    {
        $adminId = $this->user($request);
        abort_unless($request->user()?->isSuperAdmin(), 403, 'Akses ditolak. Fitur Kelola Pengguna hanya untuk Administrator Utama.');
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => ['sometimes', 'required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => ['nullable', 'string', 'min:6'],
            'role' => ['sometimes', 'required', Rule::in(['admin', 'supervisor', 'operator'])],
            'departemen' => ['nullable', 'string', 'max:100'],
            'aktif' => ['sometimes', 'boolean'],
        ]);

        if ($user->id === $adminId && ! ($data['aktif'] ?? true)) {
            throw ValidationException::withMessages(['aktif' => 'Anda tidak dapat menonaktifkan akun yang sedang Anda gunakan.']);
        }

        if (! empty($data['password'])) {
            $data['password'] = Hash::make($data['password']);
        } else {
            unset($data['password']);
        }

        $user->update($data);
        $this->inventory->audit($adminId, 'user.updated', $user, ['updated_fields' => array_keys($data)]);

        return $this->respond($request, $user->refresh(), 200, 'Akun pengguna '.$user->name.' berhasil diperbarui.');
    }

    public function deleteUser(Request $request, User $user): JsonResponse|RedirectResponse
    {
        $adminId = $this->user($request);
        abort_unless($request->user()?->isSuperAdmin(), 403, 'Akses ditolak. Fitur Kelola Pengguna hanya untuk Administrator Utama.');
        if ($user->id === $adminId) {
            throw ValidationException::withMessages(['user' => 'Demi keamanan sistem administrasi, Anda tidak dapat menonaktifkan akun yang sedang aktif digunakan.']);
        }

        $user->update(['aktif' => ! $user->aktif]);
        $this->inventory->audit($adminId, $user->aktif ? 'user.activated' : 'user.deactivated', $user);

        return $this->respond($request, $user->refresh(), 200, 'Akun pengguna '.$user->name.' berhasil '.($user->aktif ? 'diaktifkan.' : 'dinonaktifkan.'));
    }

    public function storeStockAdjustment(Request $request): JsonResponse|RedirectResponse
    {
        $userId = $this->user($request);
        $data = $request->validate([
            'master_barang_id' => ['required', 'exists:master_barangs,id'],
            'stok_sebelum' => ['nullable', 'integer', 'min:0'],
            'stok_sesudah' => ['required', 'integer', 'min:0', 'max:'.self::MAX_STOCK],
            'jenis_penyesuaian' => ['required', 'string', 'max:50'],
            'alasan' => ['required', 'string', 'max:500'],
        ]);

        $adjustment = $this->inventory->adjustStock($data, $userId);

        return $this->respond($request, $adjustment, 201, 'Penyesuaian stok opname berhasil dibukukan dan diverifikasi.');
    }

    public function exportStockAdjustment(Request $request): StreamedResponse
    {
        $this->user($request);
        $query = StockAdjustment::with(['barang', 'user'])->latest();

        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(function ($sub) use ($s) {
                $sub->whereHas('barang', function ($q) use ($s) {
                    $q->where('nama_barang', 'like', "%{$s}%")->orWhere('kode_barang', 'like', "%{$s}%");
                })->orWhere('alasan', 'like', "%{$s}%");
            });
        }

        $filename = 'stock_adjustments_'.now()->format('Ymd_His').'.csv';

        return response()->streamDownload(function () use ($query) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, ['ID', 'WAKTU', 'KODE BARANG', 'NAMA BARANG', 'JENIS PENYESUAIAN', 'STOK SEBELUM', 'STOK SESUDAH', 'SELISIH', 'PETUGAS', 'ALASAN']);

            $query->chunk(250, function ($records) use ($handle) {
                foreach ($records as $r) {
                    fputcsv($handle, [
                        $r->id,
                        $r->created_at->format('Y-m-d H:i:s'),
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
            });
            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function exportReport(Request $request): StreamedResponse
    {
        $this->user($request);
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

    public function updateProfile(Request $request): JsonResponse|RedirectResponse
    {
        $userId = $this->user($request);
        $user = User::findOrFail($userId);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'departemen' => ['nullable', 'string', 'max:100'],
        ]);

        $user->update($data);
        $this->inventory->audit($userId, 'profile.updated', $user, ['updated_fields' => array_keys($data)]);

        return $this->respond($request, $user->refresh(), 200, 'Informasi profil akun Anda berhasil diperbarui.');
    }

    public function updatePassword(Request $request): JsonResponse|RedirectResponse
    {
        $userId = $this->user($request);
        $user = User::findOrFail($userId);

        $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:6', 'confirmed'],
        ]);

        if (! Hash::check($request->current_password, $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'Kata sandi saat ini yang Anda masukkan tidak sesuai dengan catatan sistem.']);
        }

        $user->update(['password' => Hash::make($request->password)]);
        $this->inventory->audit($userId, 'profile.password_changed', $user);

        return $this->respond($request, ['message' => 'Kata sandi berhasil diperbarui.'], 200, 'Kata sandi akun Anda berhasil diperbarui dengan aman.');
    }

    public function downloadBackup(Request $request): StreamedResponse
    {
        $userId = $this->user($request);
        $user = User::findOrFail($userId);
        abort_unless($user->isSuperAdmin(), 403, 'Akses ditolak. Pengunduhan cadangan database hanya untuk Administrator Utama.');

        $database = config('database.connections.mysql.database');
        $filename = 'backup_besmindo_'.$database.'_'.now()->format('Ymd_His').'.sql';

        $this->inventory->audit($userId, 'database.backup_downloaded', $user, ['database' => $database]);

        return response()->streamDownload(function () use ($database) {
            $pdo = DB::connection()->getPdo();
            echo "-- =====================================================\n";
            echo "-- BESMINDO INVENTORY MANAGEMENT DATABASE BACKUP\n";
            echo "-- Database: {$database}\n";
            echo '-- Timestamp: '.now()->format('Y-m-d H:i:s')."\n";
            echo "-- =====================================================\n\n";
            echo "SET FOREIGN_KEY_CHECKS=0;\n";
            echo "SET SQL_MODE = \"NO_AUTO_VALUE_ON_ZERO\";\n";
            echo "START TRANSACTION;\n";
            echo "SET time_zone = \"+00:00\";\n\n";

            $tables = [];
            $stmt = $pdo->query('SHOW TABLES');
            while ($row = $stmt->fetch(\PDO::FETCH_NUM)) {
                $tables[] = $row[0];
            }

            foreach ($tables as $table) {
                echo "-- -----------------------------------------------------\n";
                echo "-- Table structure for table `{$table}`\n";
                echo "-- -----------------------------------------------------\n";
                echo "DROP TABLE IF EXISTS `{$table}`;\n";

                $createStmt = $pdo->query("SHOW CREATE TABLE `{$table}`");
                $createRow = $createStmt->fetch(\PDO::FETCH_NUM);
                echo ($createRow[1] ?? '').";\n\n";

                $rowsStmt = $pdo->query("SELECT * FROM `{$table}`");
                $rows = $rowsStmt->fetchAll(\PDO::FETCH_ASSOC);

                if (! empty($rows)) {
                    echo "-- Dumping data for table `{$table}`\n";
                    foreach (array_chunk($rows, 100) as $chunk) {
                        $columns = array_keys($chunk[0]);
                        $quotedColumns = array_map(fn ($c) => "`{$c}`", $columns);
                        echo "INSERT INTO `{$table}` (".implode(', ', $quotedColumns).") VALUES\n";

                        $valueLines = [];
                        foreach ($chunk as $r) {
                            $escapedValues = array_map(function ($val) use ($pdo) {
                                if (is_null($val)) {
                                    return 'NULL';
                                }

                                return $pdo->quote($val);
                            }, array_values($r));
                            $valueLines[] = '('.implode(', ', $escapedValues).')';
                        }
                        echo implode(",\n", $valueLines).";\n";
                    }
                    echo "\n";
                }
            }

            echo "SET FOREIGN_KEY_CHECKS=1;\n";
            echo "COMMIT;\n";
        }, $filename, [
            'Content-Type' => 'application/sql',
        ]);
    }
}

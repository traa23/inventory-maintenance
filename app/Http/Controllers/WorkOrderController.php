<?php

namespace App\Http\Controllers;

use App\Models\Teknisi;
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

class WorkOrderController extends Controller
{
    public function __construct(private readonly InventoryService $inventory, private readonly InventoryPresenter $presenter, private readonly PhotoStorage $photos) {}

    public function index(Request $request): Response
    {
        $data = $request->validate([
            'status' => ['nullable', 'in:all,overdue,open,in_progress,completed,failed,cancelled'],
            'search' => ['nullable', 'string', 'max:255'],
        ]);
        $query = WorkOrder::with(InventoryPresenter::WO_ROW_RELATIONS)->filterStatus($data['status'] ?? null);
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
            'workOrders' => $query->latest('id')->paginate(15)->withQueryString()->through(fn ($wo) => $this->presenter->woRow($wo)),
            'filters' => $data,
        ]);
    }

    public function show(Request $request, WorkOrder $workOrder): Response
    {
        return Inertia::render('Wo/Show', [
            'workOrder' => $this->presenter->wo($workOrder),
            'teknisi' => Teknisi::where('aktif', true)->orderBy('nama')->get(['id', 'nama', 'keahlian']),
            'canManage' => (bool) $request->user()?->aktif,
        ]);
    }

    public function start(Request $request, WorkOrder $workOrder): JsonResponse|RedirectResponse
    {
        $wo = $this->inventory->startWork($workOrder, $this->userId($request));

        return $this->respond($request, $wo, 200, "Work Order {$wo->nomor_wo} sekarang berstatus Dalam Proses.");
    }

    public function update(Request $request, WorkOrder $workOrder): JsonResponse|RedirectResponse
    {
        $id = $this->userId($request);
        $targetChanged = $request->input('target_selesai') !== $workOrder->target_selesai_at?->toDateString();
        $data = $request->validate([
            'teknisi_id' => ['required', 'integer', 'exists:teknisis,id'],
            'prioritas' => ['required', Rule::in(array_keys(WorkOrder::PRIORITIES))],
            'target_selesai' => ['nullable', 'date_format:Y-m-d', ...($targetChanged ? ['after_or_equal:today'] : [])],
        ], ['target_selesai.after_or_equal' => 'Target selesai tidak boleh sebelum hari ini.']);

        $teknisi = Teknisi::findOrFail($data['teknisi_id']);
        if (! $teknisi->aktif && $teknisi->id !== $workOrder->teknisi_id) {
            throw ValidationException::withMessages([
                'teknisi_id' => 'Teknisi maintenance yang dipilih berstatus non-aktif dalam daftar personel.',
            ]);
        }

        $wo = $this->inventory->updateAssignment($workOrder, $teknisi, $data['prioritas'], $data['target_selesai'] ?? null, $id);

        return $this->respond($request, $wo, 200, "Penugasan Work Order {$wo->nomor_wo} berhasil diperbarui.");
    }

    public function complete(Request $request, WorkOrder $workOrder): JsonResponse|RedirectResponse
    {
        $id = $this->userId($request);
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

    public function storePhotos(Request $request, WorkOrder $workOrder): JsonResponse|RedirectResponse
    {
        $id = $this->userId($request);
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

    public function destroyPhoto(Request $request, WorkOrder $workOrder, string $photo): JsonResponse|RedirectResponse
    {
        $path = $this->inventory->removeAfterPhoto($workOrder, $photo, $this->userId($request));
        Storage::disk('local')->delete($path);

        return $this->respond($request, $workOrder->refresh(), 200, 'Foto hasil perbaikan berhasil dihapus.');
    }

    public function export(Request $request): StreamedResponse
    {
        $this->userId($request);
        $filename = 'rekap-work-order-'.date('Ymd-His').'.csv';

        $query = WorkOrder::with(['masterBarang', 'teknisi', 'transaksiPenukaran', 'dibuatOleh', 'ditutupOleh'])
            ->filterStatus($request->string('status')->toString())
            ->orderByDesc('id');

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
                'Kode Barang', 'Nama Barang', 'Teknisi', 'Prioritas', 'Target Selesai', 'Status',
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
                        strtoupper($r->priorityLabel()),
                        $r->target_selesai_at?->format('Y-m-d') ?? '-',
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
                $paths[] = $this->photos->store($file, 'inventory/after');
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
}

<?php

namespace App\Http\Controllers;

use App\Models\TransaksiPenukaran;
use App\Models\WorkOrder;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class InventoryDocumentController extends Controller
{
    public function workOrder(WorkOrder $workOrder): Response
    {
        return $this->render('work_order', $workOrder->nomor_wo, $workOrder->load(['masterBarang', 'transaksiPenukaran', 'teknisi']));
    }

    public function repairResult(WorkOrder $workOrder): Response
    {
        abort_unless(in_array($workOrder->status, ['completed', 'failed'], true), 404);

        return $this->render('repair_result', $workOrder->nomor_wo, $workOrder->load(['masterBarang', 'transaksiPenukaran', 'teknisi']));
    }

    public function exchange(TransaksiPenukaran $penukaran): Response
    {
        return $this->render('exchange', $penukaran->nomor_transaksi, $penukaran->load(['masterBarang', 'barangPengganti', 'picLapangan', 'workOrder.teknisi', 'dibuatOleh']));
    }

    public function scrap(TransaksiPenukaran $penukaran): Response
    {
        abort_unless($penukaran->status_awal === 'scrap', 404);

        return $this->render('scrap', $penukaran->nomor_transaksi, $penukaran->load(['masterBarang', 'barangPengganti', 'picLapangan', 'dibuatOleh']));
    }

    public function before(Request $request, TransaksiPenukaran $penukaran): Response
    {
        return $this->photo($penukaran->foto_before);
    }

    public function after(WorkOrder $workOrder, string $photo): Response
    {
        return $this->photo($workOrder->afterPhotoPath($photo));
    }

    private function photo(?string $path): Response
    {
        abort_unless($path && (Storage::disk('local')->exists($path) || Storage::disk('public')->exists($path)), 404);
        $disk = Storage::disk('local')->exists($path) ? Storage::disk('local') : Storage::disk('public');

        $lastModified = $disk->lastModified($path);
        $etag = '"'.md5($path.$lastModified).'"';

        if (request()->header('If-None-Match') === $etag) {
            return response('', 304, [
                'Cache-Control' => 'private, max-age=86400, must-revalidate',
                'ETag' => $etag,
            ]);
        }

        return response($disk->get($path), 200, [
            'Content-Type' => $disk->mimeType($path) ?: 'image/jpeg',
            'Cache-Control' => 'private, max-age=86400, must-revalidate',
            'Last-Modified' => gmdate('D, d M Y H:i:s', $lastModified).' GMT',
            'ETag' => $etag,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function render(string $kind, string $number, TransaksiPenukaran|WorkOrder $record): Response
    {
        $trx = $record instanceof WorkOrder ? $record->transaksiPenukaran : $record;
        $wo = $record instanceof WorkOrder ? $record : $record->workOrder;
        $photo = static function (?string $path): ?string {
            if (! $path) {
                return null;
            }
            $disk = Storage::disk('local')->exists($path) ? Storage::disk('local') : Storage::disk('public');
            if (! $disk->exists($path)) {
                return null;
            }

            return 'data:'.($disk->mimeType($path) ?: 'image/jpeg').';base64,'.base64_encode($disk->get($path));
        };

        $logo = file_exists(public_path('images/logo.png'))
            ? 'data:image/png;base64,'.base64_encode(file_get_contents(public_path('images/logo.png')))
            : null;

        return Pdf::loadView('inventory.document', [
            'kind' => $kind, 'trx' => $trx, 'wo' => $wo,
            'before' => $photo($trx?->foto_before), 'after' => array_values(array_filter(array_map($photo, $wo?->foto_after ?? []))),
            'logo' => $logo,
        ])->setPaper('a4')->stream(preg_replace('/[^A-Za-z0-9_-]/', '-', $number).'.pdf');
    }
}

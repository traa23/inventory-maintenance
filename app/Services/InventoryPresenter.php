<?php

namespace App\Services;

use App\Models\MasterBarang;
use App\Models\PicLapangan;
use App\Models\TransaksiPenukaran;
use App\Models\WorkOrder;
use Illuminate\Support\Facades\Storage;

/**
 * Shape models into the arrays that the Inertia pages expect.
 */
class InventoryPresenter
{
    public function barang(?MasterBarang $item): ?array
    {
        if (! $item) {
            return null;
        }

        return [
            ...$item->toArray(), 'kode' => $item->kode_barang, 'nama' => $item->nama_barang,
            'is_active' => $item->aktif,
        ];
    }

    public function pic(?PicLapangan $pic): ?array
    {
        return $pic ? [...$pic->toArray(), 'is_active' => $pic->aktif] : null;
    }

    public function penukaran(TransaksiPenukaran $trx): array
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

    public function wo(WorkOrder $workOrder): array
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
            'foto_after_photos' => $this->afterPhotos($workOrder),
        ];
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

    /**
     * @return list<array{name: string, url: string|null}>
     */
    private function afterPhotos(WorkOrder $wo): array
    {
        return array_map(fn (string $path) => [
            'name' => basename($path),
            'url' => Storage::disk('local')->exists($path) || Storage::disk('public')->exists($path)
                ? route('wo.after', [$wo, basename($path)])
                : null,
        ], $wo->foto_after ?? []);
    }
}

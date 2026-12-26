<?php

namespace App\Services;

use App\Models\MasterBarang;
use App\Models\StockAdjustment;
use App\Models\StockIn;
use App\Models\Teknisi;
use App\Models\TransaksiPenukaran;
use App\Models\WorkOrder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryService
{
    public function __construct(private readonly DocumentNumber $numbers) {}

    public function exchange(array $data, int $userId): TransaksiPenukaran
    {
        return $this->numbers->reserve(fn () => DB::transaction(function () use ($data, $userId) {
            // Consistent lock ordering avoids deadlocks when the replacement and broken item differ.
            $ids = array_unique([$data['master_barang_id'], $data['replacement_barang_id']]);
            sort($ids, SORT_NUMERIC);
            $items = MasterBarang::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $broken = $items->get($data['master_barang_id']);
            $replacement = $items->get($data['replacement_barang_id']);
            $quantity = (int) $data['jumlah'];

            if (! $broken?->aktif) {
                throw ValidationException::withMessages([
                    'master_barang_id' => 'Peralatan rusak yang dipilih berstatus non-aktif dalam katalog inventaris.',
                ]);
            }

            if (! $replacement?->aktif) {
                throw ValidationException::withMessages([
                    'replacement_barang_id' => 'Peralatan pengganti yang dipilih berstatus non-aktif sehingga tidak dapat dikeluarkan dari gudang.',
                ]);
            }

            if ($replacement->stok_ready < $quantity) {
                $satuan = $replacement->satuan ?: 'unit';
                throw ValidationException::withMessages([
                    'jumlah' => "Kuantitas unit pengganti yang diminta ({$quantity} {$satuan}) melebihi batas ketersediaan stok fisik siap pakai di gudang ({$replacement->stok_ready} {$satuan}).",
                ]);
            }

            $replacement->decrement('stok_ready', $quantity);
            $broken->increment($data['status_awal'] === 'repair' ? 'stok_repair' : 'stok_scrap', $quantity);

            $trx = TransaksiPenukaran::create([
                'nomor_transaksi' => $this->numbers->exchange(),
                'master_barang_id' => $broken->id,
                'replacement_barang_id' => $replacement->id,
                'pic_lapangan_id' => $data['pic_lapangan_id'],
                'nama_pekerja_lapangan' => $data['pic_nama'],
                'nomor_identitas_pekerja' => $data['pic_identitas'],
                'jumlah' => $quantity,
                'status_awal' => $data['status_awal'],
                'uraian_kerusakan' => $data['uraian_kerusakan'] ?? null,
                'foto_before' => $data['foto_before'],
                'created_by' => $userId,
                'diterima_at' => now(),
            ]);
            $this->audit($userId, 'penukaran.created', $trx, [
                'barang_rusak_id' => $broken->id, 'barang_pengganti_id' => $replacement->id,
                'jumlah' => $quantity, 'status_awal' => $data['status_awal'],
            ]);

            if ($data['status_awal'] === 'repair') {
                $wo = WorkOrder::create([
                    'nomor_wo' => $this->numbers->workOrder(),
                    'transaksi_penukaran_id' => $trx->id,
                    'master_barang_id' => $broken->id,
                    'teknisi_id' => $data['teknisi_id'],
                    'nama_teknisi' => $data['teknisi_nama'],
                    'status' => 'open',
                    'prioritas' => $data['prioritas'] ?? 'medium',
                    'target_selesai_at' => $this->endOfDay($data['target_selesai'] ?? null),
                    'detail_kerusakan' => $data['uraian_kerusakan'] ?? null,
                    'dibuat_oleh' => $userId,
                    'dibuat_at' => now(),
                ]);
                $this->audit($userId, 'wo.created', $wo, ['transaksi_penukaran_id' => $trx->id]);
            }

            return $trx->load('workOrder');
        }, 3));
    }

    public function complete(WorkOrder $workOrder, array $data, int $userId): WorkOrder
    {
        return DB::transaction(function () use ($workOrder, $data, $userId) {
            $wo = WorkOrder::query()->whereKey($workOrder->id)->lockForUpdate()->firstOrFail();
            if (! $wo->isActive()) {
                throw ValidationException::withMessages([
                    'status' => 'Dokumen Work Order ini telah ditutup (selesai/gagal) dan tidak dapat diproses ulang.',
                ]);
            }
            $wo->loadMissing('transaksiPenukaran');
            $quantity = max(1, (int) ($wo->transaksiPenukaran?->jumlah ?? 1));
            $item = MasterBarang::query()->whereKey($wo->master_barang_id)->lockForUpdate()->firstOrFail();
            if ($item->stok_repair < $quantity) {
                $satuan = $item->satuan ?: 'unit';
                throw ValidationException::withMessages([
                    'status' => "Kuantitas stok peralatan dalam perbaikan ({$item->stok_repair} {$satuan}) tidak mencukupi untuk menyelesaikan Work Order ({$quantity} {$satuan}).",
                ]);
            }
            $item->decrement('stok_repair', $quantity);
            $item->increment($data['hasil'] === 'berhasil' ? 'stok_ready' : 'stok_scrap', $quantity);
            $wo->update([
                'status' => $data['hasil'] === 'berhasil' ? 'completed' : 'failed',
                'rincian_perbaikan' => $data['rincian_perbaikan'],
                'foto_after' => $this->mergeAfterPhotos($wo, $data['foto_after'] ?? []),
                'ditutup_oleh' => $userId,
                'ditutup_at' => now(),
            ]);
            $this->audit($userId, 'wo.completed', $wo, ['hasil' => $data['hasil'], 'barang_id' => $item->id]);

            return $wo->refresh();
        }, 3);
    }

    public function startWork(WorkOrder $workOrder, int $userId): WorkOrder
    {
        return DB::transaction(function () use ($workOrder, $userId) {
            $wo = WorkOrder::query()->whereKey($workOrder->id)->lockForUpdate()->firstOrFail();
            if ($wo->status !== 'open') {
                throw ValidationException::withMessages([
                    'status' => 'Hanya Work Order berstatus Terbuka yang dapat mulai dikerjakan.',
                ]);
            }
            $wo->update(['status' => 'in_progress']);
            $this->audit($userId, 'wo.started', $wo, ['teknisi' => $wo->nama_teknisi ?? '—']);

            return $wo->refresh();
        }, 3);
    }

    public function updateAssignment(WorkOrder $workOrder, Teknisi $teknisi, string $prioritas, ?string $targetSelesai, int $userId): WorkOrder
    {
        return DB::transaction(function () use ($workOrder, $teknisi, $prioritas, $targetSelesai, $userId) {
            $wo = WorkOrder::query()->whereKey($workOrder->id)->lockForUpdate()->firstOrFail();
            if (! $wo->isActive()) {
                throw ValidationException::withMessages([
                    'status' => 'Work Order ini telah ditutup sehingga penugasannya tidak dapat diubah.',
                ]);
            }

            $before = $this->assignment($wo);
            $wo->update([
                'teknisi_id' => $teknisi->id,
                'nama_teknisi' => $teknisi->id === $wo->teknisi_id ? $wo->nama_teknisi ?? $teknisi->nama : $teknisi->nama,
                'prioritas' => $prioritas,
                'target_selesai_at' => $this->endOfDay($targetSelesai),
            ]);

            $changes = [];
            foreach (array_diff_assoc($this->assignment($wo), $before) as $field => $value) {
                $changes[$field] = "{$before[$field]} → {$value}";
            }
            if ($changes) {
                $this->audit($userId, 'wo.assignment_updated', $wo, $changes);
            }

            return $wo->refresh();
        }, 3);
    }

    /**
     * @return array<string, string>
     */
    private function assignment(WorkOrder $wo): array
    {
        return [
            'teknisi' => $wo->nama_teknisi ?? '—',
            'prioritas' => $wo->priorityLabel(),
            'target_selesai' => $wo->target_selesai_at?->format('d/m/Y') ?? '—',
        ];
    }

    private function endOfDay(?string $date): ?Carbon
    {
        return $date ? Carbon::createFromFormat('Y-m-d', $date)->endOfDay() : null;
    }

    /**
     * @param  list<string>  $paths
     */
    public function addAfterPhotos(WorkOrder $workOrder, array $paths, int $userId): WorkOrder
    {
        return DB::transaction(function () use ($workOrder, $paths, $userId) {
            $wo = $this->lockForPhotoChange($workOrder);
            $wo->update(['foto_after' => $this->mergeAfterPhotos($wo, $paths)]);
            $this->audit($userId, 'wo.updated', $wo, ['keterangan' => 'Penambahan '.count($paths).' foto hasil perbaikan (after)']);

            return $wo;
        }, 3);
    }

    /**
     * Remove one after photo from the work order and return its storage path.
     */
    public function removeAfterPhoto(WorkOrder $workOrder, string $photo, int $userId): string
    {
        return DB::transaction(function () use ($workOrder, $photo, $userId) {
            $wo = $this->lockForPhotoChange($workOrder);
            $path = $wo->afterPhotoPath($photo);
            abort_unless($path !== null, 404);

            $wo->update(['foto_after' => array_values(array_diff($wo->foto_after, [$path])) ?: null]);
            $this->audit($userId, 'wo.updated', $wo, ['keterangan' => 'Penghapusan foto hasil perbaikan (after)']);

            return $path;
        }, 3);
    }

    private function lockForPhotoChange(WorkOrder $workOrder): WorkOrder
    {
        $wo = WorkOrder::query()->whereKey($workOrder->id)->lockForUpdate()->firstOrFail();
        if ($wo->status === 'cancelled') {
            throw ValidationException::withMessages([
                'foto_after' => 'Work Order ini telah dibatalkan sehingga foto hasil perbaikan tidak dapat diubah.',
            ]);
        }

        return $wo;
    }

    /**
     * @param  list<string>  $paths
     * @return list<string>|null
     */
    private function mergeAfterPhotos(WorkOrder $wo, array $paths): ?array
    {
        $photos = [...($wo->foto_after ?? []), ...$paths];
        if (count($photos) > WorkOrder::MAX_AFTER_PHOTOS) {
            throw ValidationException::withMessages([
                'foto_after' => 'Foto After maksimal '.WorkOrder::MAX_AFTER_PHOTOS.' foto. Work Order ini sudah memiliki '.count($wo->foto_after ?? []).' foto.',
            ]);
        }

        return $photos ?: null;
    }

    public function reverseExchange(TransaksiPenukaran $penukaran, string $alasan, int $userId): TransaksiPenukaran
    {
        return DB::transaction(function () use ($penukaran, $alasan, $userId) {
            $trx = TransaksiPenukaran::query()->whereKey($penukaran->id)->lockForUpdate()->firstOrFail();
            if ($trx->is_reversed) {
                throw ValidationException::withMessages([
                    'alasan' => 'Transaksi penukaran ini telah dibatalkan (reversal) sebelumnya dan tidak dapat diproses ulang.',
                    'reversal' => 'Transaksi penukaran ini telah dibatalkan (reversal) sebelumnya dan tidak dapat diproses ulang.',
                ]);
            }

            if (! $trx->replacement_barang_id) {
                $message = 'Transaksi ini tidak memiliki data barang pengganti, sehingga stok ready tidak dapat dikembalikan secara otomatis. Koreksi stoknya melalui menu Penyesuaian Stok.';
                throw ValidationException::withMessages(['alasan' => $message, 'reversal' => $message]);
            }

            $wo = $trx->workOrder()->lockForUpdate()->first();
            if ($wo && in_array($wo->status, ['completed', 'failed'], true)) {
                throw ValidationException::withMessages([
                    'alasan' => 'Pembatalan transaksi tidak dapat diproses karena Work Order terkait telah selesai ditindaklanjuti. Harap koordinasikan dengan tim maintenance terlebih dahulu.',
                    'reversal' => 'Pembatalan transaksi tidak dapat diproses karena Work Order terkait telah selesai ditindaklanjuti. Harap koordinasikan dengan tim maintenance terlebih dahulu.',
                ]);
            }

            $broken = MasterBarang::query()->whereKey($trx->master_barang_id)->lockForUpdate()->firstOrFail();
            $replacement = MasterBarang::query()->whereKey($trx->replacement_barang_id)->lockForUpdate()->firstOrFail();
            $quantity = (int) $trx->jumlah;

            // Rollback broken stock (it was incremented to repair or scrap)
            if ($trx->status_awal === 'repair') {
                if ($broken->stok_repair < $quantity) {
                    throw ValidationException::withMessages([
                        'alasan' => "Kuantitas stok perbaikan saat ini ({$broken->stok_repair} unit) tidak mencukupi untuk proses pembatalan transaksi penukaran ({$quantity} unit).",
                        'reversal' => "Kuantitas stok perbaikan saat ini ({$broken->stok_repair} unit) tidak mencukupi untuk proses pembatalan transaksi penukaran ({$quantity} unit).",
                    ]);
                }
                $broken->decrement('stok_repair', $quantity);
            } else {
                if ($broken->stok_scrap < $quantity) {
                    throw ValidationException::withMessages([
                        'alasan' => "Kuantitas stok scrap saat ini ({$broken->stok_scrap} unit) tidak mencukupi untuk proses pembatalan transaksi penukaran ({$quantity} unit).",
                        'reversal' => "Kuantitas stok scrap saat ini ({$broken->stok_scrap} unit) tidak mencukupi untuk proses pembatalan transaksi penukaran ({$quantity} unit).",
                    ]);
                }
                $broken->decrement('stok_scrap', $quantity);
            }

            // Rollback replacement stock (it was decremented from ready)
            $replacement->increment('stok_ready', $quantity);

            // Cancel WO if exists
            if ($wo) {
                $wo->update([
                    'status' => 'cancelled',
                    'rincian_perbaikan' => 'Dibatalkan oleh sistem (Reversal penukaran): '.$alasan,
                    'ditutup_oleh' => $userId,
                    'ditutup_at' => now(),
                ]);
            }

            $trx->update([
                'is_reversed' => true,
                'reversed_at' => now(),
                'reversed_by' => $userId,
                'alasan_reversal' => $alasan,
            ]);

            $this->audit($userId, 'penukaran.reversed', $trx, [
                'alasan' => $alasan,
                'jumlah' => $quantity,
                'barang_rusak_id' => $broken->id,
                'barang_pengganti_id' => $replacement->id,
            ]);

            return $trx->refresh();
        }, 3);
    }

    public function adjustStock(array $data, int $userId): StockAdjustment
    {
        return DB::transaction(function () use ($data, $userId) {
            $barang = MasterBarang::query()->where('id', $data['master_barang_id'])->lockForUpdate()->firstOrFail();
            $stokSebelum = (int) $barang->stok_ready;
            $stokSesudah = (int) $data['stok_sesudah'];

            if ($stokSesudah < 0) {
                throw ValidationException::withMessages([
                    'stok_sesudah' => 'Nilai kuantitas fisik hasil penyesuaian stok opname tidak boleh bernilai negatif.',
                ]);
            }

            if (isset($data['stok_sebelum']) && (int) $data['stok_sebelum'] !== $stokSebelum) {
                throw ValidationException::withMessages([
                    'stok_sesudah' => "Stok sistem berubah dari {$data['stok_sebelum']} menjadi {$stokSebelum} sejak barang ini dipilih. Pilih ulang barangnya dan periksa kembali hasil hitung fisik.",
                ]);
            }

            $selisih = $stokSesudah - $stokSebelum;
            $barang->update(['stok_ready' => $stokSesudah]);

            $adjustment = StockAdjustment::create([
                'master_barang_id' => $barang->id,
                'user_id' => $userId,
                'stok_sebelum' => $stokSebelum,
                'stok_sesudah' => $stokSesudah,
                'selisih' => $selisih,
                'jenis_penyesuaian' => $data['jenis_penyesuaian'] ?? 'opname',
                'alasan' => $data['alasan'],
            ]);

            $this->audit($userId, 'stock.adjusted', $adjustment, [
                'barang_id' => $barang->id,
                'kode_barang' => $barang->kode_barang,
                'nama_barang' => $barang->nama_barang,
                'stok_sebelum' => $stokSebelum,
                'stok_sesudah' => $stokSesudah,
                'selisih' => $selisih,
                'alasan' => $data['alasan'],
            ]);

            return $adjustment;
        }, 3);
    }

    /**
     * Add the items of one delivery to the ready stock, under one shared number.
     *
     * @param  array{tanggal_masuk: string, pemasok?: ?string, nomor_dokumen?: ?string, keterangan?: ?string, items: list<array{master_barang_id: int, jumlah: int}>}  $data
     * @return Collection<int, StockIn>
     */
    public function receiveStock(array $data, int $userId): Collection
    {
        return $this->numbers->reserve(fn () => DB::transaction(function () use ($data, $userId) {
            $items = MasterBarang::query()->whereKey(array_column($data['items'], 'master_barang_id'))
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $number = $this->numbers->stockIn();

            return collect($data['items'])->map(function (array $line, int $index) use ($data, $items, $number, $userId) {
                $barang = $items[$line['master_barang_id']];
                if (! $barang->aktif) {
                    throw ValidationException::withMessages([
                        "items.$index.master_barang_id" => 'Barang ini berstatus nonaktif. Aktifkan dulu di Master Barang.',
                    ]);
                }

                $before = $barang->stok_ready;
                $barang->increment('stok_ready', $line['jumlah']);
                $stockIn = StockIn::create([
                    'nomor_masuk' => $number,
                    'master_barang_id' => $barang->id,
                    'user_id' => $userId,
                    'jumlah' => $line['jumlah'],
                    'tanggal_masuk' => $data['tanggal_masuk'],
                    'pemasok' => $data['pemasok'] ?? null,
                    'nomor_dokumen' => $data['nomor_dokumen'] ?? null,
                    'keterangan' => $data['keterangan'] ?? null,
                ]);
                $this->auditStockIn($userId, 'stock_in.created', $stockIn, $barang, $before);

                return $stockIn;
            });
        }, 3));
    }

    /**
     * Take a delivered item back out of the ready stock because it was recorded by mistake.
     */
    public function cancelStockIn(StockIn $stockIn, string $alasan, int $userId): StockIn
    {
        return DB::transaction(function () use ($stockIn, $alasan, $userId) {
            $record = StockIn::query()->whereKey($stockIn->id)->lockForUpdate()->firstOrFail();
            if ($record->dibatalkan_at) {
                throw ValidationException::withMessages(['alasan' => 'Barang masuk ini sudah dibatalkan sebelumnya.']);
            }

            $barang = MasterBarang::query()->whereKey($record->master_barang_id)->lockForUpdate()->firstOrFail();
            if ($barang->stok_ready < $record->jumlah) {
                throw ValidationException::withMessages([
                    'alasan' => "Tidak dapat dibatalkan karena sebagian barangnya sudah keluar. Stok ready tinggal {$barang->stok_ready} {$barang->satuan}, sedangkan yang dicatat masuk {$record->jumlah} {$barang->satuan}.",
                ]);
            }

            $before = $barang->stok_ready;
            $barang->decrement('stok_ready', $record->jumlah);
            $record->update(['dibatalkan_at' => now(), 'dibatalkan_oleh' => $userId, 'alasan_batal' => $alasan]);
            $this->auditStockIn($userId, 'stock_in.cancelled', $record, $barang, $before, ['alasan' => $alasan]);

            return $record;
        }, 3);
    }

    /**
     * @param  array<string, string>  $extra
     */
    private function auditStockIn(int $userId, string $action, StockIn $stockIn, MasterBarang $barang, int $before, array $extra = []): void
    {
        $this->audit($userId, $action, $stockIn, [
            'kode_barang' => $barang->kode_barang,
            'nama_barang' => $barang->nama_barang,
            'jumlah' => $stockIn->jumlah,
            'stok_sebelum' => $before,
            'stok_sesudah' => $barang->stok_ready,
            'pemasok' => $stockIn->pemasok,
            'nomor_dokumen' => $stockIn->nomor_dokumen,
            ...$extra,
        ]);
    }

    /**
     * Save new values and record what each changed field was before and is now.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateAudited(int $userId, string $action, Model $model, array $data): void
    {
        DB::transaction(function () use ($userId, $action, $model, $data) {
            $model->fill($data);
            $changes = [];
            foreach (array_keys($model->getDirty()) as $field) {
                $changes[$field] = in_array($field, $model->getHidden(), true)
                    ? 'diubah'
                    : ['lama' => $model->getOriginal($field), 'baru' => $model->getAttribute($field)];
            }
            $model->save();

            if ($changes) {
                $this->audit($userId, $action, $model, $changes);
            }
        });
    }

    public function audit(int $userId, string $action, object $model, array $changes = []): void
    {
        DB::table('inventory_audit_logs')->insert([
            'user_id' => $userId, 'aksi' => $action,
            'subject_type' => get_class($model), 'subject_id' => $model->getKey(),
            'perubahan' => json_encode($changes, JSON_THROW_ON_ERROR), 'created_at' => now(),
        ]);
    }
}

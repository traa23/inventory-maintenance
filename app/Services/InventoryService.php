<?php

namespace App\Services;

use App\Models\MasterBarang;
use App\Models\StockAdjustment;
use App\Models\TransaksiPenukaran;
use App\Models\WorkOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class InventoryService
{
    public function exchange(array $data, int $userId): TransaksiPenukaran
    {
        return DB::transaction(function () use ($data, $userId) {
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
                'nomor_transaksi' => 'TRX-'.Str::ulid(),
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
                    'nomor_wo' => 'WO-'.Str::ulid(),
                    'transaksi_penukaran_id' => $trx->id,
                    'master_barang_id' => $broken->id,
                    'teknisi_id' => $data['teknisi_id'],
                    'nama_teknisi' => $data['teknisi_nama'],
                    'status' => 'open',
                    'detail_kerusakan' => $data['uraian_kerusakan'] ?? null,
                    'dibuat_oleh' => $userId,
                    'dibuat_at' => now(),
                ]);
                $this->audit($userId, 'wo.created', $wo, ['transaksi_penukaran_id' => $trx->id]);
            }

            return $trx->load('workOrder');
        }, 3);
    }

    public function complete(WorkOrder $workOrder, array $data, int $userId): WorkOrder
    {
        return DB::transaction(function () use ($workOrder, $data, $userId) {
            $wo = WorkOrder::query()->whereKey($workOrder->id)->lockForUpdate()->firstOrFail();
            if (! in_array($wo->status, ['open', 'in_progress'], true)) {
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
                'foto_after' => $data['foto_after'] ?? $wo->foto_after,
                'ditutup_oleh' => $userId,
                'ditutup_at' => now(),
            ]);
            $this->audit($userId, 'wo.completed', $wo, ['hasil' => $data['hasil'], 'barang_id' => $item->id]);

            return $wo->refresh();
        }, 3);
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

    public function audit(int $userId, string $action, object $model, array $changes = []): void
    {
        DB::table('inventory_audit_logs')->insert([
            'user_id' => $userId, 'aksi' => $action,
            'subject_type' => get_class($model), 'subject_id' => $model->getKey(),
            'perubahan' => json_encode($changes, JSON_THROW_ON_ERROR), 'created_at' => now(),
        ]);
    }
}

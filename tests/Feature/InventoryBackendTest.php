<?php

namespace Tests\Feature;

use App\Http\Controllers\InventoryController;
use App\Models\MasterBarang;
use App\Models\PicLapangan;
use App\Models\Teknisi;
use App\Models\TransaksiPenukaran;
use App\Models\User;
use App\Services\InventoryService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class InventoryBackendTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Laragon's PHP has pdo_mysql but no pdo_sqlite; never truncate the existing DB.
        config()->set('database.default', 'mysql');
        config()->set('database.connections.mysql.database', 'inventory-maintenance');
        DB::purge('mysql');
        DB::beginTransaction();
        Route::middleware('web')->prefix('test-inventory')->group(function () {
            Route::get('barang', [InventoryController::class, 'indexBarang']);
            Route::post('barang', [InventoryController::class, 'storeBarang']);
            Route::put('barang/{barang}', [InventoryController::class, 'updateBarang']);
            Route::post('penukaran', [InventoryController::class, 'storePenukaran']);
            Route::post('wo/{workOrder}/complete', [InventoryController::class, 'completeWorkOrder']);
            Route::get('wo/{workOrder}/print', [InventoryController::class, 'printWorkOrder']);
        });
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    private function fixtures(): array
    {
        $user = User::factory()->create(['role' => 'admin', 'aktif' => true]);
        $broken = MasterBarang::create(['kode_barang' => 'R-'.uniqid(), 'nama_barang' => 'Rusak', 'stok_ready' => 0]);
        $replacement = MasterBarang::create(['kode_barang' => 'G-'.uniqid(), 'nama_barang' => 'Pengganti', 'stok_ready' => 2]);
        $pic = PicLapangan::create(['nama' => 'PIC Tes']);
        $tech = Teknisi::create(['nama' => 'Teknisi Tes']);

        return compact('user', 'broken', 'replacement', 'pic', 'tech');
    }

    private function exchangeData(array $f, string $status = 'repair'): array
    {
        return [
            'master_barang_id' => $f['broken']->id, 'replacement_barang_id' => $f['replacement']->id,
            'pic_lapangan_id' => $f['pic']->id, 'teknisi_id' => $f['tech']->id,
            'pic_nama' => $f['pic']->nama, 'pic_identitas' => null, 'teknisi_nama' => $f['tech']->nama,
            'jumlah' => 1, 'status_awal' => $status, 'foto_before' => 'inventory/before/test.jpg',
        ];
    }

    public function test_atomic_exchange_and_successful_completion_are_audited_and_cannot_complete_twice(): void
    {
        $f = $this->fixtures();
        $service = app(InventoryService::class);
        $trx = $service->exchange($this->exchangeData($f), $f['user']->id);
        $this->assertSame(1, $f['replacement']->fresh()->stok_ready);
        $this->assertSame(1, $f['broken']->fresh()->stok_repair);
        $this->assertNotNull($trx->workOrder);
        $this->assertSame($f['replacement']->id, $trx->replacement_barang_id);
        $wo = $service->complete($trx->workOrder, ['hasil' => 'berhasil', 'rincian_perbaikan' => 'Sudah diuji', 'foto_after' => ['inventory/after/test.jpg']], $f['user']->id);
        $this->assertSame('completed', $wo->status);
        $this->assertSame(0, $f['broken']->fresh()->stok_repair);
        $this->assertSame(1, $f['broken']->fresh()->stok_ready);
        $this->assertSame(3, DB::table('inventory_audit_logs')->where('user_id', $f['user']->id)->count());
        try {
            $service->complete($wo, ['hasil' => 'berhasil', 'rincian_perbaikan' => 'Ulang', 'foto_after' => ['test.jpg']], $f['user']->id);
            $this->fail('WO closed twice');
        } catch (ValidationException) {
            $this->assertSame(1, $f['broken']->fresh()->stok_ready);
        }
    }

    public function test_scrap_and_insufficient_stock(): void
    {
        $f = $this->fixtures();
        $service = app(InventoryService::class);
        $trx = $service->exchange($this->exchangeData($f, 'scrap'), $f['user']->id);
        $this->assertNull($trx->workOrder);
        $this->assertSame(1, $f['broken']->fresh()->stok_scrap);
        $f['replacement']->update(['stok_ready' => 0]);

        try {
            $service->exchange($this->exchangeData($f), $f['user']->id);
            $this->fail('Expected ValidationException was not thrown');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('jumlah', $e->errors());
            $this->assertStringContainsString('melebihi batas ketersediaan stok fisik siap pakai di gudang', $e->errors()['jumlah'][0]);
        }
    }

    public function test_failed_repair_moves_to_scrap(): void
    {
        $f = $this->fixtures();
        $service = app(InventoryService::class);
        $trx = $service->exchange($this->exchangeData($f), $f['user']->id);
        $wo = $service->complete($trx->workOrder, ['hasil' => 'gagal', 'rincian_perbaikan' => 'Tidak layak', 'foto_after' => ['after.jpg']], $f['user']->id);
        $this->assertSame('failed', $wo->status);
        $this->assertSame(0, $f['broken']->fresh()->stok_ready);
        $this->assertSame(1, $f['broken']->fresh()->stok_scrap);
    }

    public function test_http_authorization_and_required_photos(): void
    {
        $f = $this->fixtures();
        $this->getJson('/test-inventory/barang')->assertForbidden();
        $this->actingAs($f['user']);
        $this->getJson('/test-inventory/barang')->assertOk();
        // foto_before is now optional; when omitted, the exchange succeeds
        $this->postJson('/test-inventory/penukaran', [
            'master_barang_id' => $f['broken']->id,
            'replacement_barang_id' => $f['replacement']->id,
            'pic_lapangan_id' => $f['pic']->id,
            'teknisi_id' => $f['tech']->id,
            'jumlah' => 1, 'status_awal' => 'repair',
        ])->assertCreated();
        $this->assertSame(1, $f['replacement']->fresh()->stok_ready);
        $f['user']->update(['role' => 'operator']);
        // Operators can read items, but the real route only lets admins and supervisors change them
        $this->getJson('/test-inventory/barang')->assertOk();
        $this->postJson('/admin/barang', ['kode_barang' => 'OP-ITEM-'.uniqid(), 'nama_barang' => 'Operator Item', 'satuan' => 'unit'])->assertForbidden();
        $f['user']->update(['role' => 'admin', 'aktif' => false]);
        $this->getJson('/test-inventory/barang')->assertForbidden();
    }

    public function test_http_exchange_and_completion_with_image_uploads(): void
    {
        Storage::fake('local');
        $f = $this->fixtures();
        $this->actingAs($f['user']);
        $response = $this->post('/test-inventory/penukaran', [
            'master_barang_id' => $f['broken']->id,
            'replacement_barang_id' => $f['replacement']->id,
            'pic_lapangan_id' => $f['pic']->id,
            'teknisi_id' => $f['tech']->id,
            'jumlah' => 1, 'status_awal' => 'repair',
            'foto_before' => UploadedFile::fake()->image('before.jpg'),
        ], ['Accept' => 'application/json'])->assertCreated();
        Storage::disk('local')->assertExists($response->json('foto_before'));
        $woId = $response->json('work_order.id');
        $this->get("/test-inventory/wo/{$woId}/print")->assertOk()->assertSee('WORK ORDER MAINTENANCE');
        // rincian_perbaikan and hasil are strictly required
        $this->postJson("/test-inventory/wo/{$woId}/complete", [
            'hasil' => 'berhasil',
        ])->assertUnprocessable()->assertJsonValidationErrors('rincian_perbaikan');

        $this->postJson("/test-inventory/wo/{$woId}/complete", [
            'rincian_perbaikan' => 'Diganti sparepart',
        ])->assertUnprocessable()->assertJsonValidationErrors('hasil');

        // foto_after is optional upon completion
        $closed = $this->post("/test-inventory/wo/{$woId}/complete", [
            'hasil' => 'berhasil',
            'rincian_perbaikan' => 'Diganti sparepart',
            'foto_after' => [UploadedFile::fake()->image('after.jpg')],
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('status', 'completed');
        Storage::disk('local')->assertExists($closed->json('foto_after.0'));
        $this->assertSame(1, $f['broken']->fresh()->stok_ready);

        // User can update or add photo after later
        $updatedWo = $this->post(route('wo.foto_after.update', $woId), [
            'foto_after' => [UploadedFile::fake()->image('after_updated.jpg')],
        ], ['Accept' => 'application/json'])->assertOk();
        Storage::disk('local')->assertExists($updatedWo->json('foto_after'))->assertCount('inventory/after', 2);
    }

    public function test_photo_caching_and_etag_returns_304(): void
    {
        Storage::fake('local');
        $f = $this->fixtures();
        $this->actingAs($f['user']);
        $path = UploadedFile::fake()->image('test.jpg')->store('inventory/before', 'local');
        $trx = TransaksiPenukaran::create([
            'nomor_transaksi' => 'TRX-TEST-CACHE-'.uniqid(),
            'master_barang_id' => $f['broken']->id,
            'replacement_barang_id' => $f['replacement']->id,
            'pic_lapangan_id' => $f['pic']->id,
            'nama_pekerja_lapangan' => $f['pic']->nama,
            'jumlah' => 1,
            'status_awal' => 'repair',
            'foto_before' => $path,
            'created_by' => $f['user']->id,
            'diterima_at' => now(),
        ]);

        $res = $this->get(route('penukaran.before', $trx));
        $res->assertOk();
        $this->assertStringContainsString('max-age=86400', $res->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', $res->headers->get('Cache-Control'));
        $etag = $res->headers->get('ETag');
        $this->assertNotNull($etag);

        $cachedRes = $this->withHeaders(['If-None-Match' => $etag])->get(route('penukaran.before', $trx));
        $cachedRes->assertStatus(304);
    }

    public function test_update_barang_updates_details_and_min_stok_without_changing_stock(): void
    {
        $f = $this->fixtures();
        $this->actingAs($f['user']);
        $barang = $f['replacement'];

        $res = $this->putJson("/test-inventory/barang/{$barang->id}", [
            'nama_barang' => 'Drill Pipe Updated',
            'satuan' => 'unit',
            'min_stok' => 12,
        ]);

        $res->assertOk();
        $fresh = $barang->fresh();
        $this->assertSame('Drill Pipe Updated', $fresh->nama_barang);
        $this->assertSame(2, $fresh->stok_ready);
        $this->assertSame(12, $fresh->min_stok);
    }
}

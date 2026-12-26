<?php

namespace Tests\Feature;

use App\Models\MasterBarang;
use App\Models\PicLapangan;
use App\Models\Teknisi;
use App\Models\TransaksiPenukaran;
use App\Models\User;
use App\Services\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AuditFixesTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        return User::factory()->create(['role' => $role, 'aktif' => true]);
    }

    private function barang(int $stokReady = 10): MasterBarang
    {
        return MasterBarang::create([
            'kode_barang' => fake()->unique()->bothify('BRG-####'),
            'nama_barang' => 'Valve',
            'satuan' => 'unit',
            'stok_ready' => $stokReady,
        ]);
    }

    private function exchange(User $user, string $status = 'repair', int $jumlah = 2): TransaksiPenukaran
    {
        $pic = PicLapangan::create(['nama' => 'PIC Tes']);
        $teknisi = Teknisi::create(['nama' => 'Teknisi Tes']);

        return app(InventoryService::class)->exchange([
            'master_barang_id' => $this->barang(0)->id,
            'replacement_barang_id' => $this->barang()->id,
            'pic_lapangan_id' => $pic->id,
            'pic_nama' => $pic->nama,
            'pic_identitas' => null,
            'teknisi_id' => $teknisi->id,
            'teknisi_nama' => $teknisi->nama,
            'jumlah' => $jumlah,
            'status_awal' => $status,
            'foto_before' => null,
        ], $user->id);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function managerOnlyEndpoints(): array
    {
        return [
            'create item' => ['post', '/admin/barang'],
            'update item' => ['put', '/admin/barang/{barang}'],
            'deactivate item' => ['delete', '/admin/barang/{barang}'],
            'create PIC' => ['post', '/admin/pic'],
            'update PIC' => ['put', '/admin/pic/{pic}'],
            'deactivate PIC' => ['delete', '/admin/pic/{pic}'],
            'create technician' => ['post', '/admin/teknisi'],
            'update technician' => ['put', '/admin/teknisi/{teknisi}'],
            'deactivate technician' => ['delete', '/admin/teknisi/{teknisi}'],
            'adjust stock' => ['post', '/admin/penyesuaian-stok'],
            'reverse exchange' => ['post', '/admin/penukaran/{penukaran}/reverse'],
            'export items' => ['get', '/admin/barang/export'],
            'export exchanges' => ['get', '/admin/penukaran/export'],
            'export work orders' => ['get', '/admin/wo/export'],
            'export adjustments' => ['get', '/admin/penyesuaian-stok/export'],
            'export report' => ['get', '/admin/laporan/export'],
        ];
    }

    #[DataProvider('managerOnlyEndpoints')]
    public function test_operator_receives_403_but_supervisor_passes_authorization(string $method, string $url): void
    {
        $trx = $this->exchange($this->user('admin'));
        $url = strtr($url, [
            '{barang}' => $trx->master_barang_id,
            '{pic}' => $trx->pic_lapangan_id,
            '{teknisi}' => $trx->workOrder->teknisi_id,
            '{penukaran}' => $trx->id,
        ]);

        $this->actingAs($this->user('operator'))->json($method, $url)->assertForbidden();

        $status = $this->actingAs($this->user('supervisor'))->json($method, $url)->getStatusCode();
        $this->assertContains($status, [200, 422]);
    }

    public function test_operator_can_still_record_an_exchange_and_close_its_work_order(): void
    {
        $this->actingAs($this->user('operator'));

        $trxId = $this->postJson('/admin/penukaran', [
            'master_barang_id' => $this->barang(0)->id,
            'replacement_barang_id' => $this->barang()->id,
            'pic_lapangan_id' => PicLapangan::create(['nama' => 'PIC Tes'])->id,
            'teknisi_id' => Teknisi::create(['nama' => 'Teknisi Tes'])->id,
            'jumlah' => 1,
            'status_awal' => 'repair',
        ])->assertCreated()->json('id');

        $workOrder = TransaksiPenukaran::findOrFail($trxId)->workOrder;
        $this->postJson("/admin/wo/{$workOrder->id}/handover", ['hasil' => 'berhasil', 'rincian_perbaikan' => 'Selesai'])
            ->assertOk()->assertJsonPath('status', 'completed');
    }

    public function test_user_deactivated_during_a_session_is_signed_out(): void
    {
        $user = $this->user('admin');
        $this->actingAs($user)->get('/admin')->assertOk();

        $user->update(['aktif' => false]);

        $this->get('/admin')->assertRedirect('/login')->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_sixth_login_attempt_is_blocked_until_the_lockout_ends(): void
    {
        $user = $this->user('operator');
        foreach (range(1, 5) as $attempt) {
            $this->post('/login', ['email' => $user->email, 'password' => 'salah']);
        }

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->travel(61)->seconds();
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/admin');
        $this->assertAuthenticatedAs($user);
    }

    public function test_closing_a_work_order_keeps_the_existing_photo_and_replaces_it_only_with_a_new_one(): void
    {
        Storage::fake('local');
        $user = $this->user('operator');
        $this->actingAs($user);

        $kept = $this->exchange($user)->workOrder;
        $keptPath = $this->postJson("/admin/wo/{$kept->id}/foto-after", ['foto_after' => UploadedFile::fake()->image('a.jpg')])->json('foto_after');
        $this->postJson("/admin/wo/{$kept->id}/handover", ['hasil' => 'berhasil', 'rincian_perbaikan' => 'Selesai'])
            ->assertJsonPath('foto_after', $keptPath);
        Storage::disk('local')->assertExists($keptPath);

        $replaced = $this->exchange($user)->workOrder;
        $oldPath = $this->postJson("/admin/wo/{$replaced->id}/foto-after", ['foto_after' => UploadedFile::fake()->image('b.jpg')])->json('foto_after');
        $newPath = $this->postJson("/admin/wo/{$replaced->id}/handover", [
            'hasil' => 'berhasil', 'rincian_perbaikan' => 'Selesai', 'foto_after' => UploadedFile::fake()->image('c.jpg'),
        ])->json('foto_after');
        Storage::disk('local')->assertExists($newPath)->assertMissing($oldPath);
    }

    public function test_item_edit_form_cannot_change_stock(): void
    {
        $barang = $this->barang(10);
        $this->actingAs($this->user('admin'));

        $this->putJson("/admin/barang/{$barang->id}", ['stok_ready' => 45])->assertJsonValidationErrors('stok_ready');
        $this->putJson("/admin/barang/{$barang->id}", ['nama_barang' => 'Valve Baru', 'min_stok' => 12])->assertOk();

        $this->assertSame([10, 12, 'Valve Baru'], array_values($barang->fresh()->only('stok_ready', 'min_stok', 'nama_barang')));
    }

    public function test_stock_adjustment_is_rejected_when_stock_changed_after_the_item_was_selected(): void
    {
        $barang = $this->barang(8);

        $this->actingAs($this->user('supervisor'))->postJson('/admin/penyesuaian-stok', [
            'master_barang_id' => $barang->id, 'stok_sebelum' => 10, 'stok_sesudah' => 12,
            'jenis_penyesuaian' => 'opname', 'alasan' => 'Opname',
        ])->assertJsonValidationErrors('stok_sesudah');

        $this->assertSame(8, $barang->fresh()->stok_ready);
    }

    public function test_exchange_without_replacement_item_cannot_be_reversed(): void
    {
        $admin = $this->user('admin');
        $trx = $this->exchange($admin);
        $trx->update(['replacement_barang_id' => null]);

        $this->actingAs($admin)->postJson("/admin/penukaran/{$trx->id}/reverse", ['alasan' => 'Salah input'])
            ->assertJsonValidationErrors('alasan');

        $this->assertFalse($trx->fresh()->is_reversed);
        $this->assertSame(2, $trx->masterBarang->fresh()->stok_repair);
    }

    public function test_reversed_exchange_is_excluded_from_report_totals_and_its_work_order_is_cancelled(): void
    {
        $admin = $this->user('admin');
        $this->exchange($admin, 'repair', 3);
        $this->exchange($admin, 'scrap', 1);
        $reversed = $this->exchange($admin, 'repair', 2);
        $this->actingAs($admin)->postJson("/admin/penukaran/{$reversed->id}/reverse", ['alasan' => 'Salah input'])->assertOk();

        $this->assertSame([
            'total_transaksi' => 3, 'total_unit' => 4, 'total_repair' => 1, 'total_scrap' => 1, 'total_batal' => 1,
        ], $this->get('/admin/laporan')->viewData('page')['props']['summary']);

        $workOrder = $reversed->workOrder->fresh();
        $this->assertSame('cancelled', $workOrder->status);
        $this->get('/admin/wo?status=cancelled')->assertOk()->assertSee($workOrder->nomor_wo);
        $this->get("/admin/wo/{$workOrder->id}/print")->assertOk();
        $this->postJson("/admin/wo/{$workOrder->id}/foto-after", ['foto_after' => UploadedFile::fake()->image('a.jpg')])
            ->assertJsonValidationErrors('foto_after');
    }

    public function test_values_larger_than_the_database_columns_return_validation_errors(): void
    {
        $this->actingAs($this->user('admin'));

        $this->postJson('/admin/barang', [
            'kode_barang' => str_repeat('K', 101), 'nama_barang' => 'Valve', 'satuan' => str_repeat('u', 51),
            'kategori' => str_repeat('k', 101), 'stok_ready' => 1_000_001, 'min_stok' => 5_000_000_000,
        ])->assertJsonValidationErrors(['kode_barang', 'satuan', 'kategori', 'stok_ready', 'min_stok']);

        $this->postJson('/admin/pic', ['nama' => str_repeat('n', 151), 'nomor_identitas' => str_repeat('1', 101)])
            ->assertJsonValidationErrors(['nama', 'nomor_identitas']);
        $this->postJson('/admin/teknisi', ['nama' => str_repeat('n', 151), 'kontak' => str_repeat('1', 101)])
            ->assertJsonValidationErrors(['nama', 'kontak']);
    }
}

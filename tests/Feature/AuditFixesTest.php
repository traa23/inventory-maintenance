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

    public function test_after_photos_added_before_and_during_closing_are_all_kept(): void
    {
        Storage::fake('local');
        $user = $this->user('operator');
        $wo = $this->exchange($user)->workOrder;
        $this->actingAs($user);

        $first = $this->postJson("/admin/wo/{$wo->id}/foto-after", ['foto_after' => [UploadedFile::fake()->image('a.jpg')]])
            ->assertOk()->json('foto_after');
        $photos = $this->postJson("/admin/wo/{$wo->id}/handover", [
            'hasil' => 'berhasil', 'rincian_perbaikan' => 'Selesai',
            'foto_after' => [UploadedFile::fake()->image('b.jpg'), UploadedFile::fake()->image('c.jpg')],
        ])->assertOk()->json('foto_after');

        $this->assertCount(3, $photos);
        $this->assertSame($first[0], $photos[0]);
        Storage::disk('local')->assertExists($photos);
        $this->get("/admin/wo/{$wo->id}/foto-after/".basename($photos[2]))->assertOk();
    }

    public function test_fourth_after_photo_is_rejected_without_leaving_files_or_closing_the_work_order(): void
    {
        Storage::fake('local');
        $user = $this->user('operator');
        $wo = $this->exchange($user)->workOrder;
        $this->actingAs($user);
        $images = fn (int $count) => array_map(fn (int $i) => UploadedFile::fake()->image("{$i}.jpg"), range(1, $count));

        $this->postJson("/admin/wo/{$wo->id}/foto-after", ['foto_after' => $images(4)])->assertJsonValidationErrors('foto_after');
        $this->postJson("/admin/wo/{$wo->id}/foto-after", ['foto_after' => $images(2)])->assertOk();
        $this->postJson("/admin/wo/{$wo->id}/handover", ['hasil' => 'berhasil', 'rincian_perbaikan' => 'Selesai', 'foto_after' => $images(2)])
            ->assertJsonValidationErrors('foto_after');

        $this->assertSame('open', $wo->fresh()->status);
        Storage::disk('local')->assertCount('inventory/after', 2);
    }

    public function test_deleting_an_after_photo_removes_only_that_file(): void
    {
        Storage::fake('local');
        $user = $this->user('operator');
        $wo = $this->exchange($user)->workOrder;
        $this->actingAs($user);
        [$removed, $kept] = $this->postJson("/admin/wo/{$wo->id}/foto-after", [
            'foto_after' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')],
        ])->json('foto_after');

        $this->deleteJson("/admin/wo/{$wo->id}/foto-after/".basename($removed))->assertOk()->assertJsonPath('foto_after', [$kept]);
        $this->deleteJson("/admin/wo/{$wo->id}/foto-after/".basename($removed))->assertNotFound();

        Storage::disk('local')->assertMissing($removed)->assertExists($kept);
    }

    public function test_uploaded_photo_is_resized_and_turned_upright(): void
    {
        Storage::fake('local');
        $user = $this->user('operator');
        $wo = $this->exchange($user)->workOrder;
        $landscape = UploadedFile::fake()->image('hp.jpg', 2000, 1000);
        $jpeg = file_get_contents($landscape->getPathname());
        $exifRotatedRight = "\xFF\xE1\x00\x22Exif\x00\x00MM\x00\x2A\x00\x00\x00\x08\x00\x01\x01\x12\x00\x03\x00\x00\x00\x01\x00\x06\x00\x00\x00\x00\x00\x00";
        $photo = UploadedFile::fake()->createWithContent('hp.jpg', substr($jpeg, 0, 2).$exifRotatedRight.substr($jpeg, 2));

        $path = $this->actingAs($user)->postJson("/admin/wo/{$wo->id}/foto-after", ['foto_after' => [$photo]])->assertOk()->json('foto_after.0');

        $size = getimagesizefromstring(Storage::disk('local')->get($path));
        $this->assertSame([640, 1280, 'image/webp'], [$size[0], $size[1], $size['mime']]);
    }

    public function test_palette_png_is_stored_as_a_readable_image(): void
    {
        Storage::fake('local');
        $user = $this->user('operator');
        $wo = $this->exchange($user)->workOrder;
        $palette = imagecreate(40, 30);
        imagecolorallocate($palette, 200, 30, 30);
        ob_start();
        imagepng($palette);
        $photo = UploadedFile::fake()->createWithContent('palet.png', ob_get_clean());

        $path = $this->actingAs($user)->postJson("/admin/wo/{$wo->id}/foto-after", ['foto_after' => [$photo]])->assertOk()->json('foto_after.0');

        $this->assertSame([40, 30], array_slice(getimagesizefromstring(Storage::disk('local')->get($path)), 0, 2));
    }

    public function test_repair_report_prints_with_three_after_photos(): void
    {
        Storage::fake('local');
        $user = $this->user('operator');
        $wo = $this->exchange($user)->workOrder;
        $this->actingAs($user)->postJson("/admin/wo/{$wo->id}/handover", [
            'hasil' => 'berhasil', 'rincian_perbaikan' => 'Selesai',
            'foto_after' => array_map(fn (int $i) => UploadedFile::fake()->image("{$i}.jpg"), [1, 2, 3]),
        ])->assertOk();

        $this->get("/admin/wo/{$wo->id}/hasil/print")->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_super_admin_access_stays_with_the_account_when_emails_change(): void
    {
        $superAdmin = User::factory()->superAdmin()->create(['email' => 'admin@besmindo.com']);
        $this->actingAs($superAdmin)->putJson('/admin/profile', ['name' => 'Kepala', 'email' => 'kepala@besmindo.com'])->assertOk();
        $this->get('/admin/users')->assertOk();

        $other = $this->user('admin');
        $this->actingAs($other)->putJson('/admin/profile', [
            'name' => 'Lain', 'email' => 'admin@besmindo.com', 'is_super_admin' => true,
        ])->assertOk();

        $this->get('/admin/users')->assertForbidden();
        $this->get('/admin/backup/download')->assertForbidden();
    }

    public function test_user_form_cannot_grant_super_admin_or_deactivate_the_current_account(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $other = $this->user('admin');
        $this->actingAs($superAdmin);

        $this->putJson("/admin/users/{$other->id}", ['name' => 'Lain', 'is_super_admin' => true])->assertOk();
        $this->putJson("/admin/users/{$superAdmin->id}", ['aktif' => false])->assertJsonValidationErrors('aktif');

        $this->assertFalse($other->fresh()->isSuperAdmin());
        $this->assertTrue($superAdmin->fresh()->aktif);
    }

    public function test_super_admin_command_grants_access_to_an_existing_user_only(): void
    {
        $user = $this->user('admin');

        $this->artisan('user:super-admin', ['email' => $user->email])->assertSuccessful();
        $this->artisan('user:super-admin', ['email' => 'tidakada@example.com'])->assertFailed();

        $this->assertTrue($user->fresh()->isSuperAdmin());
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
        $this->postJson("/admin/wo/{$workOrder->id}/foto-after", ['foto_after' => [UploadedFile::fake()->image('a.jpg')]])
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

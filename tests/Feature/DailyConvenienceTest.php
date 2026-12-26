<?php

namespace Tests\Feature;

use App\Models\MasterBarang;
use App\Models\PicLapangan;
use App\Models\Teknisi;
use App\Models\TransaksiPenukaran;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\ReadsSpreadsheets;
use Tests\TestCase;

class DailyConvenienceTest extends TestCase
{
    use ReadsSpreadsheets, RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->superAdmin()->create(['name' => 'Admin Uji']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function barang(array $data = []): MasterBarang
    {
        return MasterBarang::create([
            'kode_barang' => fake()->unique()->bothify('BRG-####'), 'nama_barang' => 'Valve', 'satuan' => 'unit', 'stok_ready' => 50, ...$data,
        ])->refresh();
    }

    private function exchange(string $status = 'repair'): TransaksiPenukaran
    {
        $this->postJson('/admin/penukaran', [
            'master_barang_id' => $this->barang()->id, 'replacement_barang_id' => $this->barang()->id,
            'pic_lapangan_id' => PicLapangan::create(['nama' => 'PIC'])->id, 'teknisi_id' => Teknisi::create(['nama' => 'Teknisi'])->id,
            'jumlah' => 1, 'status_awal' => $status,
        ])->assertCreated();

        return TransaksiPenukaran::latest('id')->firstOrFail();
    }

    public function test_document_numbers_are_short_and_restart_every_month(): void
    {
        $this->actingAs($this->admin());

        $this->travelTo(Carbon::parse('2026-12-31 23:50', 'Asia/Jakarta'));
        $this->assertSame('TRX-202612-0001', $this->exchange()->nomor_transaksi);
        $this->assertSame('TRX-202612-0002', $this->exchange('scrap')->nomor_transaksi);
        $third = $this->exchange();
        $this->assertSame('TRX-202612-0003', $third->nomor_transaksi);
        $this->assertSame('WO-202612-0002', $third->workOrder->nomor_wo);

        $this->travelTo(Carbon::parse('2027-01-01 00:10', 'Asia/Jakarta'));
        $next = $this->exchange();
        $this->assertSame('TRX-202701-0001', $next->nomor_transaksi);
        $this->assertSame('WO-202701-0001', $next->workOrder->nomor_wo);
    }

    public function test_numbers_continue_after_existing_ones_and_past_four_digits(): void
    {
        $this->actingAs($this->admin());
        $month = now()->format('Ym');
        $this->exchange()->update(['nomor_transaksi' => 'TRX-01M871QNW2K0NMWFY6YNSP5GJ8']);

        $this->exchange()->update(['nomor_transaksi' => "TRX-{$month}-9999"]);
        $this->assertSame("TRX-{$month}-10000", $this->exchange()->nomor_transaksi);
        $this->assertSame("TRX-{$month}-10001", $this->exchange()->nomor_transaksi);
        $this->assertSame(4, WorkOrder::distinct()->count('nomor_wo'));
    }

    public function test_an_update_records_only_what_changed_with_old_and_new_values(): void
    {
        $this->actingAs($this->admin());
        $barang = $this->barang(['nama_barang' => 'Valve 2 inch', 'min_stok' => 2]);
        $form = ['kode_barang' => $barang->kode_barang, 'nama_barang' => 'Valve 2 inch', 'satuan' => 'unit', 'aktif' => true];

        $this->putJson("/admin/barang/{$barang->id}", [...$form, 'min_stok' => 5, 'lokasi_rak' => 'Rak A-03', 'part_number' => 'FF-5052'])->assertOk();

        $this->assertDatabaseHas('master_barangs', ['id' => $barang->id, 'lokasi_rak' => 'Rak A-03', 'part_number' => 'FF-5052']);
        $this->get('/admin/audit')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('activities.data.0.aksi', 'Ubah Barang')
            ->where('activities.data.0.objek_nama', 'Valve 2 inch')
            ->where('activities.data.0.perubahan', 'Part number: kosong → FF-5052 · Batas minimum: 2 → 5 · Lokasi rak: kosong → Rak A-03'));

        $logs = DB::table('inventory_audit_logs')->count();
        $this->putJson("/admin/barang/{$barang->id}", [...$form, 'min_stok' => 5])->assertOk();
        $this->assertDatabaseCount('inventory_audit_logs', $logs);
    }

    public function test_changing_an_account_never_records_the_password(): void
    {
        $this->actingAs($this->admin());
        $user = User::factory()->create(['name' => 'Budi', 'role' => 'operator', 'aktif' => true]);

        $this->putJson("/admin/users/{$user->id}", ['role' => 'supervisor', 'password' => 'rahasia-baru'])->assertOk();

        $log = DB::table('inventory_audit_logs')->where('aksi', 'user.updated')->sole();
        $this->assertStringNotContainsString('rahasia-baru', $log->perubahan);
        $this->assertStringNotContainsString($user->refresh()->password, $log->perubahan);
        $this->get('/admin/audit')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('activities.data.0.perubahan', 'Kata sandi: diubah · Peran: Operator → Supervisor'));
    }

    public function test_older_audit_entries_stay_readable(): void
    {
        $admin = $this->admin();
        $barang = $this->barang(['nama_barang' => 'Jaw Heel']);
        $entries = [
            ['profile.updated', User::class, $admin->id, ['updated_fields' => ['name', 'email']], 'Ubah Profil', 'Isian yang disimpan: Nama, Email'],
            ['profile.password_changed', User::class, $admin->id, [], 'Ganti Kata Sandi', 'Kata sandi akun diganti'],
            ['barang.deactivated', MasterBarang::class, $barang->id, [], 'Nonaktifkan Barang', 'Status: Aktif → Nonaktif'],
            ['wo.completed', WorkOrder::class, 999, ['hasil' => 'berhasil', 'barang_id' => $barang->id], 'Selesaikan Work Order', 'Hasil perbaikan: Berhasil (masuk stok siap pakai) · Barang: Jaw Heel'],
            ['database.imported', MasterBarang::class, $barang->id, ['officers' => ['Zukri', 'Budiman'], 'total_rows' => 134], 'Impor Data Awal', 'Petugas: Zukri, Budiman · Jumlah data: 134'],
        ];
        foreach ($entries as [$action, $type, $id, $changes]) {
            DB::table('inventory_audit_logs')->insert(['user_id' => $admin->id, 'aksi' => $action, 'subject_type' => $type, 'subject_id' => $id, 'perubahan' => json_encode($changes), 'created_at' => now()]);
        }

        $this->actingAs($admin)->get('/admin/audit')->assertInertia(function (AssertableInertia $page) use ($entries) {
            foreach (array_reverse($entries) as $i => [, , , , $label, $summary]) {
                $page->where("activities.data.$i.aksi", $label)->where("activities.data.$i.perubahan", $summary);
            }
        });
        $this->get('/admin/audit?search=ganti+kata')->assertInertia(fn (AssertableInertia $page) => $page->has('activities.data', 1));
    }

    public function test_exchanges_and_audit_entries_can_be_filtered_by_date(): void
    {
        $this->actingAs($this->admin());
        $this->travelTo(Carbon::parse('2026-11-30 23:30', 'Asia/Jakarta'));
        $november = $this->exchange();
        $this->travelTo(Carbon::parse('2026-12-01 00:30', 'Asia/Jakarta'));
        $this->exchange();

        $query = '?start_date=2026-11-01&end_date=2026-11-30';
        $this->get('/admin/penukaran'.$query)->assertInertia(fn (AssertableInertia $page) => $page
            ->has('penukaran.data', 1)->where('penukaran.data.0.id', $november->id)->where('filters.end_date', '2026-11-30'));
        $this->get('/admin/audit'.$query)->assertInertia(fn (AssertableInertia $page) => $page->has('activities.data', 2));

        $sheet = $this->sheetText($this->get('/admin/penukaran/export'.$query));
        $this->assertStringContainsString('TRX-202611-0001', $sheet);
        $this->assertStringNotContainsString('TRX-202612-0001', $sheet);

        $this->getJson('/admin/penukaran?start_date=kemarin')->assertJsonValidationErrorFor('start_date');
    }

    public function test_master_data_can_be_filtered_by_status(): void
    {
        $this->actingAs($this->admin());
        $this->barang(['kode_barang' => 'BRG-AKTIF', 'part_number' => 'PN-77', 'lokasi_rak' => 'Rak Z9']);
        $this->barang(['kode_barang' => 'BRG-MATI', 'aktif' => false]);
        PicLapangan::create(['nama' => 'PIC Aktif']);
        PicLapangan::create(['nama' => 'PIC Lama', 'aktif' => false]);
        Teknisi::create(['nama' => 'Teknisi Lama', 'aktif' => false]);

        foreach (['barang' => [2, 1, 1], 'pic' => [2, 1, 1], 'teknisi' => [1, 0, 1]] as $kind => [$all, $active, $inactive]) {
            foreach (['' => $all, '?status=aktif' => $active, '?status=nonaktif' => $inactive] as $query => $count) {
                $this->get("/admin/{$kind}{$query}")->assertInertia(fn (AssertableInertia $page) => $page->has("{$kind}.data", $count));
            }
        }

        foreach (['PN-77', 'Rak+Z9'] as $search) {
            $this->get("/admin/barang?search={$search}")->assertInertia(fn (AssertableInertia $page) => $page
                ->has('barang.data', 1)->where('barang.data.0.kode_barang', 'BRG-AKTIF'));
        }

        $sheet = $this->sheetText($this->get('/admin/barang/export?status=nonaktif'));
        $this->assertStringContainsString('BRG-MATI', $sheet);
        $this->assertStringNotContainsString('BRG-AKTIF', $sheet);
    }

    #[DataProvider('errorPages')]
    public function test_errors_show_an_indonesian_page(int $status, bool $debug, bool $hasPage): void
    {
        config(['app.debug' => $debug]);
        Route::get('/uji-error', fn () => abort($status));

        $response = $this->get('/uji-error')->assertStatus($status);
        $hasPage
            ? $response->assertInertia(fn (AssertableInertia $page) => $page->component('Error')->where('status', $status))
            : $response->assertDontSee('data-page=', false);
        $this->getJson('/uji-error')->assertStatus($status)->assertJsonStructure(['message']);
    }

    /**
     * @return array<string, array{int, bool, bool}>
     */
    public static function errorPages(): array
    {
        return [
            'forbidden' => [403, true, true],
            'not found' => [404, true, true],
            'too many requests' => [429, true, true],
            'maintenance' => [503, true, true],
            'crash for users' => [500, false, true],
            'crash for developers' => [500, true, false],
        ];
    }

    public function test_error_pages_cover_unknown_addresses_and_missing_permission(): void
    {
        $this->get('/alamat-salah')->assertNotFound()->assertInertia(fn (AssertableInertia $page) => $page->component('Error'));

        $this->actingAs(User::factory()->create(['role' => 'operator', 'aktif' => true]));
        $this->get('/admin/wo/999999')->assertNotFound()->assertInertia(fn (AssertableInertia $page) => $page->component('Error'));
        $this->get('/admin/barang/export')->assertForbidden()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('message', 'Anda tidak memiliki izin untuk membuka halaman atau melakukan tindakan ini.'));
    }

    public function test_an_expired_page_returns_the_user_with_an_explanation(): void
    {
        Route::post('/uji-sesi', fn () => throw new TokenMismatchException)->middleware('web');

        $this->from('/login')->post('/uji-sesi')->assertStatus(303)->assertRedirect('/login')
            ->assertSessionHas('error', 'Sesi halaman ini sudah habis. Silakan ulangi sekali lagi.');
    }

    public function test_page_buttons_are_indonesian(): void
    {
        $this->actingAs($this->admin());
        foreach (range(1, 16) as $i) {
            $this->barang();
        }

        $this->get('/admin/barang')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('barang.links.0.label', '&laquo; Sebelumnya')->where('barang.links.3.label', 'Berikutnya &raquo;'));
    }
}

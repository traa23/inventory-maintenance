<?php

namespace Tests\Feature;

use App\Models\MasterBarang;
use App\Models\PicLapangan;
use App\Models\Teknisi;
use App\Models\User;
use App\Services\InventoryService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class NewEnterpriseFeaturesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config()->set('database.default', 'mysql');
        config()->set('database.connections.mysql.database', 'inventory-maintenance');
        DB::purge('mysql');
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    private function fixtures(): array
    {
        $user = User::where('email', User::SUPER_ADMIN_EMAIL)->first()
            ?? User::factory()->create(['email' => User::SUPER_ADMIN_EMAIL, 'role' => 'admin', 'aktif' => true]);
        $pic = PicLapangan::create(['nama' => 'PIC Lapangan Alpha', 'nomor_identitas' => 'NIK-'.uniqid(), 'aktif' => true]);
        $tech = Teknisi::create(['nama' => 'Teknisi Bravo', 'aktif' => true]);
        $broken = MasterBarang::create([
            'kode_barang' => 'BRG-BRK-'.uniqid(),
            'nama_barang' => 'Drill Pipe Rusak',
            'satuan' => 'unit',
            'stok_ready' => 0,
            'stok_repair' => 0,
            'stok_scrap' => 0,
            'min_stok' => 2,
            'aktif' => true,
        ]);
        $replacement = MasterBarang::create([
            'kode_barang' => 'BRG-RDY-'.uniqid(),
            'nama_barang' => 'Drill Pipe Siap Pakai',
            'satuan' => 'unit',
            'stok_ready' => 10,
            'stok_repair' => 0,
            'stok_scrap' => 0,
            'min_stok' => 5,
            'aktif' => true,
        ]);

        return compact('user', 'pic', 'tech', 'broken', 'replacement');
    }

    public function test_export_penukaran_wo_and_barang_as_csv(): void
    {
        $f = $this->fixtures();
        $this->actingAs($f['user']);

        $res1 = $this->get('/admin/penukaran/export');
        $res1->assertOk();
        $this->assertStringContainsString('text/csv', $res1->headers->get('Content-Type'));

        $res2 = $this->get('/admin/wo/export');
        $res2->assertOk();
        $this->assertStringContainsString('text/csv', $res2->headers->get('Content-Type'));

        $res3 = $this->get('/admin/barang/export');
        $res3->assertOk();
        $this->assertStringContainsString('text/csv', $res3->headers->get('Content-Type'));
    }

    public function test_reversal_exchange_transaction_restores_stock(): void
    {
        $f = $this->fixtures();
        $this->actingAs($f['user']);
        $service = app(InventoryService::class);

        $trx = $service->exchange([
            'master_barang_id' => $f['broken']->id,
            'replacement_barang_id' => $f['replacement']->id,
            'pic_lapangan_id' => $f['pic']->id,
            'pic_nama' => $f['pic']->nama,
            'pic_identitas' => $f['pic']->nomor_identitas,
            'teknisi_id' => $f['tech']->id,
            'teknisi_nama' => $f['tech']->nama,
            'jumlah' => 2,
            'status_awal' => 'repair',
            'foto_before' => null,
            'uraian_kerusakan' => 'Bocor',
        ], $f['user']->id);

        $this->assertEquals(8, $f['replacement']->fresh()->stok_ready);
        $this->assertEquals(2, $f['broken']->fresh()->stok_repair);

        // Perform reversal via Inertia
        $response = $this->post("/admin/penukaran/{$trx->id}/reverse", [
            'alasan' => 'Salah input jumlah penukaran oleh staf gudang',
        ], ['X-Inertia' => 'true']);

        $response->assertRedirect(route('penukaran.show', $trx));

        $trxFresh = $trx->fresh();
        $this->assertTrue($trxFresh->is_reversed);
        $this->assertNotNull($trxFresh->reversed_at);
        $this->assertEquals('Salah input jumlah penukaran oleh staf gudang', $trxFresh->alasan_reversal);

        // Stock must be restored 100%
        $this->assertEquals(10, $f['replacement']->fresh()->stok_ready);
        $this->assertEquals(0, $f['broken']->fresh()->stok_repair);
    }

    public function test_user_management_crud(): void
    {
        $admin = User::where('email', User::SUPER_ADMIN_EMAIL)->first()
            ?? User::factory()->create(['email' => User::SUPER_ADMIN_EMAIL, 'role' => 'admin', 'aktif' => true]);
        $this->actingAs($admin);

        // List users
        $this->get('/admin/users')->assertOk();

        // Create user
        $res = $this->post('/admin/users', [
            'name' => 'Staf Baru Besmindo',
            'email' => 'stafbaru_'.uniqid().'@besmindo.com',
            'password' => 'secret123',
            'role' => 'operator',
            'departemen' => 'Logistik Workshop',
        ]);
        $res->assertCreated();

        $newUser = User::where('name', 'Staf Baru Besmindo')->first();
        $this->assertNotNull($newUser);
        $this->assertEquals('operator', $newUser->role);
        $this->assertEquals('Logistik Workshop', $newUser->departemen);

        // Update user
        $this->put("/admin/users/{$newUser->id}", [
            'name' => 'Staf Baru Updated',
            'role' => 'supervisor',
            'departemen' => 'QC & Maintenance',
        ])->assertOk();

        $this->assertEquals('Staf Baru Updated', $newUser->fresh()->name);
        $this->assertEquals('supervisor', $newUser->fresh()->role);
        $this->assertEquals('QC & Maintenance', $newUser->fresh()->departemen);

        // Deactivate user
        $this->delete("/admin/users/{$newUser->id}")->assertOk();
        $this->assertFalse($newUser->fresh()->aktif);
    }

    public function test_stock_adjustment_creates_record_and_updates_stock_ready(): void
    {
        $f = $this->fixtures();
        $this->actingAs($f['user']);

        $res = $this->post('/admin/penyesuaian-stok', [
            'master_barang_id' => $f['replacement']->id,
            'stok_sesudah' => 15,
            'jenis_penyesuaian' => 'opname',
            'alasan' => 'Hasil stock opname fisik akhir bulan ditemukan kelebihan 5 unit.',
        ]);
        $res->assertCreated();

        $this->assertEquals(15, $f['replacement']->fresh()->stok_ready);
        $this->assertDatabaseHas('stock_adjustments', [
            'master_barang_id' => $f['replacement']->id,
            'stok_sebelum' => 10,
            'stok_sesudah' => 15,
            'selisih' => 5,
        ]);
    }

    public function test_report_export_with_date_range(): void
    {
        $f = $this->fixtures();
        $this->actingAs($f['user']);

        $res = $this->get('/admin/laporan/export?type=penukaran&start_date='.now()->subDays(7)->format('Y-m-d').'&end_date='.now()->format('Y-m-d'));
        $res->assertOk();
        $this->assertStringContainsString('text/csv', $res->headers->get('Content-Type'));
    }

    public function test_user_can_update_profile_and_password(): void
    {
        $f = $this->fixtures();
        $this->actingAs($f['user']);

        // Update profile
        $res = $this->put('/admin/profile', [
            'name' => 'Nama Baru Profile',
            'email' => $f['user']->email,
            'departemen' => 'Workshop IT',
        ]);
        $res->assertOk();
        $this->assertEquals('Nama Baru Profile', $f['user']->fresh()->name);

        // Update password
        $res2 = $this->put('/admin/profile/password', [
            'current_password' => 'password',
            'password' => 'newpassword123',
            'password_confirmation' => 'newpassword123',
        ]);
        $res2->assertOk();
    }

    public function test_admin_can_download_database_backup_sql(): void
    {
        $f = $this->fixtures();
        $this->actingAs($f['user']);

        // View backup index page
        $indexRes = $this->get('/admin/backup');
        $indexRes->assertOk();

        // Download backup SQL file
        $res = $this->get('/admin/backup/download');
        $res->assertOk();
        $this->assertEquals('application/sql', $res->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment;', $res->headers->get('Content-Disposition'));
    }

    public function test_only_super_admin_can_access_audit_users_and_backup(): void
    {
        $superAdmin = User::where('email', User::SUPER_ADMIN_EMAIL)->first()
            ?? User::factory()->create(['email' => User::SUPER_ADMIN_EMAIL, 'role' => 'admin', 'aktif' => true]);
        $regularAdmin = User::factory()->create(['email' => 'regular_admin_'.uniqid().'@besmindo.com', 'role' => 'admin', 'aktif' => true]);
        $operator = User::factory()->create(['email' => 'operator_'.uniqid().'@besmindo.com', 'role' => 'operator', 'aktif' => true]);

        // Regular admin (email != admin@besmindo.com) is forbidden
        $this->actingAs($regularAdmin);
        $this->get('/admin/audit')->assertForbidden();
        $this->get('/admin/users')->assertForbidden();
        $this->post('/admin/users', [
            'name' => 'Test User',
            'email' => 'test_forbidden_'.uniqid().'@besmindo.com',
            'password' => 'secret123',
            'role' => 'operator',
        ])->assertForbidden();
        $this->put("/admin/users/{$operator->id}", ['name' => 'Updated'])->assertForbidden();
        $this->delete("/admin/users/{$operator->id}")->assertForbidden();
        $this->get('/admin/backup')->assertForbidden();
        $this->get('/admin/backup/download')->assertForbidden();

        // Operator is also forbidden
        $this->actingAs($operator);
        $this->get('/admin/audit')->assertForbidden();
        $this->get('/admin/users')->assertForbidden();
        $this->get('/admin/backup')->assertForbidden();
        $this->get('/admin/backup/download')->assertForbidden();

        // Super Admin (admin@besmindo.com) is allowed
        $this->actingAs($superAdmin);
        $this->get('/admin/audit')->assertOk();
        $this->get('/admin/users')->assertOk();
        $this->get('/admin/backup')->assertOk();
        $this->get('/admin/backup/download')->assertOk();
    }
}

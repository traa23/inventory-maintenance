<?php

namespace Tests\Feature;

use App\Models\MasterBarang;
use App\Models\PicLapangan;
use App\Models\Teknisi;
use App\Models\TransaksiPenukaran;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReactInventoryPagesTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::where('email', User::SUPER_ADMIN_EMAIL)->first()
            ?? User::factory()->create(['email' => User::SUPER_ADMIN_EMAIL, 'role' => 'admin', 'aktif' => true]);
    }

    public function test_dashboard_and_all_inventory_pages_render(): void
    {
        $this->actingAs($this->admin());
        foreach (['/admin', '/admin/barang', '/admin/pic', '/admin/teknisi', '/admin/penukaran', '/admin/penukaran/create', '/admin/wo', '/admin/audit'] as $url) {
            $this->get($url)->assertOk()->assertSee('data-page=', false);
        }
    }

    public function test_an_exchange_has_details_and_pdf_documents(): void
    {
        Storage::fake('local');
        $admin = $this->admin();
        $this->actingAs($admin);
        $barang = MasterBarang::create(['kode_barang' => 'RB-1', 'nama_barang' => 'Barang lama', 'stok_ready' => 2]);
        $replacement = MasterBarang::create(['kode_barang' => 'RP-1', 'nama_barang' => 'Barang pengganti', 'stok_ready' => 2]);
        $pic = PicLapangan::create(['nama' => 'PIC Tes']);
        $tech = Teknisi::create(['nama' => 'Teknisi Tes']);

        $this->post('/admin/penukaran', [
            'master_barang_id' => $barang->id, 'replacement_barang_id' => $replacement->id,
            'pic_lapangan_id' => $pic->id, 'teknisi_id' => $tech->id,
            'jumlah' => 1, 'status_awal' => 'repair',
            'foto_before' => UploadedFile::fake()->image('before.jpg'),
        ])->assertRedirect();
        $trx = TransaksiPenukaran::firstOrFail();
        $wo = WorkOrder::firstOrFail();

        $this->get("/admin/penukaran/{$trx->id}")->assertOk();
        $this->get("/admin/wo/{$wo->id}")->assertOk();
        $this->get("/admin/penukaran/{$trx->id}/print")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get("/admin/wo/{$wo->id}/print")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get("/admin/penukaran/{$trx->id}/foto-before")->assertOk();
    }
}

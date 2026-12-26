<?php

namespace Tests\Feature;

use App\Models\MasterBarang;
use App\Models\PicLapangan;
use App\Models\Teknisi;
use App\Models\TransaksiPenukaran;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\ReadsSpreadsheets;
use Tests\TestCase;

class WorkOrderManagementTest extends TestCase
{
    use ReadsSpreadsheets, RefreshDatabase;

    private function user(string $role = 'admin'): User
    {
        return User::factory()->create(['role' => $role, 'aktif' => true]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function workOrder(array $data = []): WorkOrder
    {
        $barang = MasterBarang::create([
            'kode_barang' => fake()->unique()->bothify('BRG-####'), 'nama_barang' => 'Valve', 'satuan' => 'unit', 'stok_repair' => 1,
        ]);
        $teknisi = Teknisi::create(['nama' => 'Teknisi Lama']);
        $user = User::factory()->create();
        $trx = TransaksiPenukaran::create([
            'nomor_transaksi' => fake()->unique()->bothify('TRX-########'), 'master_barang_id' => $barang->id, 'nama_pekerja_lapangan' => 'PIC',
            'jumlah' => 1, 'status_awal' => 'repair', 'created_by' => $user->id, 'diterima_at' => now(),
        ]);

        return WorkOrder::create([
            'nomor_wo' => fake()->unique()->bothify('WO-########'), 'master_barang_id' => $barang->id, 'transaksi_penukaran_id' => $trx->id,
            'teknisi_id' => $teknisi->id, 'nama_teknisi' => $teknisi->nama, 'status' => 'open',
            'dibuat_oleh' => $user->id, 'dibuat_at' => now(), ...$data,
        ])->refresh();
    }

    public function test_operator_can_start_an_open_work_order_once(): void
    {
        $wo = $this->workOrder();
        $this->actingAs($this->user('operator'));

        $this->postJson("/admin/wo/{$wo->id}/start")->assertOk();
        $this->assertSame('in_progress', $wo->refresh()->status);
        $this->assertDatabaseHas('inventory_audit_logs', ['aksi' => 'wo.started', 'subject_id' => $wo->id]);

        $this->postJson("/admin/wo/{$wo->id}/start")->assertJsonValidationErrorFor('status');
        $this->postJson("/admin/wo/{$wo->id}/handover", ['hasil' => 'berhasil', 'rincian_perbaikan' => 'Seal diganti'])->assertOk();
        $this->assertSame('completed', $wo->refresh()->status);
    }

    public function test_manager_can_change_technician_priority_and_target(): void
    {
        $wo = $this->workOrder();
        $baru = Teknisi::create(['nama' => 'Teknisi Baru']);
        $target = today()->addDays(3)->toDateString();
        $this->actingAs($this->user('supervisor'));

        $this->putJson("/admin/wo/{$wo->id}", ['teknisi_id' => $baru->id, 'prioritas' => 'high', 'target_selesai' => $target])->assertOk();

        $wo->refresh();
        $this->assertSame([$baru->id, 'Teknisi Baru', 'high'], [$wo->teknisi_id, $wo->nama_teknisi, $wo->prioritas]);
        $this->assertSame("{$target} 23:59:59", $wo->target_selesai_at->format('Y-m-d H:i:s'));

        $changes = json_decode(DB::table('inventory_audit_logs')->where('aksi', 'wo.assignment_updated')->value('perubahan'), true);
        $this->assertSame('Teknisi Lama → Teknisi Baru', $changes['teknisi']);
        $this->assertSame('Sedang → Tinggi', $changes['prioritas']);
    }

    public function test_saving_an_unchanged_assignment_writes_no_audit_log(): void
    {
        $wo = $this->workOrder(['target_selesai_at' => now()->subDays(5)->endOfDay()]);
        $this->actingAs($this->user());

        $this->putJson("/admin/wo/{$wo->id}", [
            'teknisi_id' => $wo->teknisi_id, 'prioritas' => 'medium', 'target_selesai' => $wo->target_selesai_at->toDateString(),
        ])->assertOk();

        $this->assertDatabaseMissing('inventory_audit_logs', ['aksi' => 'wo.assignment_updated']);
    }

    public function test_invalid_assignments_are_rejected(): void
    {
        $wo = $this->workOrder();
        $nonaktif = Teknisi::create(['nama' => 'Nonaktif', 'aktif' => false]);
        $valid = ['teknisi_id' => $wo->teknisi_id, 'prioritas' => 'medium', 'target_selesai' => null];

        $this->actingAs($this->user('operator'))->putJson("/admin/wo/{$wo->id}", $valid)->assertForbidden();

        $this->actingAs($this->user());
        $this->putJson("/admin/wo/{$wo->id}", [...$valid, 'teknisi_id' => $nonaktif->id])->assertJsonValidationErrorFor('teknisi_id');
        $this->putJson("/admin/wo/{$wo->id}", [...$valid, 'prioritas' => 'urgent'])->assertJsonValidationErrorFor('prioritas');
        $this->putJson("/admin/wo/{$wo->id}", [...$valid, 'target_selesai' => today()->subDay()->toDateString()])
            ->assertJsonPath('errors.target_selesai.0', 'Target selesai tidak boleh sebelum hari ini.');

        $wo->update(['status' => 'completed']);
        $this->putJson("/admin/wo/{$wo->id}", $valid)->assertJsonValidationErrorFor('status');
        $this->postJson("/admin/wo/{$wo->id}/start")->assertJsonValidationErrorFor('status');
    }

    /**
     * @return array<string, array{array<string, mixed>, bool}>
     */
    public static function overdueCases(): array
    {
        return [
            'target lewat' => [['target' => -1, 'umur' => 2], true],
            'target hari ini' => [['target' => 0, 'umur' => 60], false],
            'dalam proses dan target lewat' => [['target' => -1, 'umur' => 2, 'status' => 'in_progress'], true],
            'tanpa target, 31 hari' => [['umur' => 31], true],
            'tanpa target, 29 hari' => [['umur' => 29], false],
            'sudah selesai' => [['target' => -1, 'umur' => 60, 'status' => 'completed'], false],
        ];
    }

    /**
     * @param  array<string, mixed>  $case
     */
    #[DataProvider('overdueCases')]
    public function test_overdue_rule_is_the_same_in_the_model_and_the_filter(array $case, bool $overdue): void
    {
        $wo = $this->workOrder([
            'status' => $case['status'] ?? 'open',
            'dibuat_at' => now()->subDays($case['umur']),
            'target_selesai_at' => isset($case['target']) ? now()->addDays($case['target'])->endOfDay() : null,
        ]);

        $this->assertSame($overdue, $wo->isOverdue());
        $this->assertSame($overdue ? 1 : 0, WorkOrder::query()->overdue()->count());

        $this->actingAs($this->user())->get('/admin/wo?status=overdue')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->has('workOrders.data', $overdue ? 1 : 0));
        $this->assertStringContainsString($overdue ? $wo->nomor_wo : 'Nomor WO', $this->sheetText($this->get('/admin/wo/export?status=overdue')));
        $this->assertStringContainsString($wo->nomor_wo, $this->sheetText($this->get('/admin/wo/export?status=all')));
    }

    public function test_new_exchange_passes_priority_and_target_to_its_work_order(): void
    {
        $rusak = MasterBarang::create(['kode_barang' => 'R-1', 'nama_barang' => 'Rusak', 'satuan' => 'unit']);
        $ganti = MasterBarang::create(['kode_barang' => 'G-1', 'nama_barang' => 'Ganti', 'satuan' => 'unit', 'stok_ready' => 3]);
        $target = today()->toDateString();

        $this->actingAs($this->user('operator'))->postJson('/admin/penukaran', [
            'master_barang_id' => $rusak->id, 'replacement_barang_id' => $ganti->id, 'jumlah' => 1, 'status_awal' => 'repair',
            'pic_lapangan_id' => PicLapangan::create(['nama' => 'PIC'])->id, 'teknisi_id' => Teknisi::create(['nama' => 'Tek'])->id,
            'prioritas' => 'low', 'target_selesai' => $target,
        ])->assertCreated();

        $wo = WorkOrder::sole();
        $this->assertSame('low', $wo->prioritas);
        $this->assertSame($target, $wo->target_selesai_at->toDateString());
    }

    public function test_lists_use_the_same_number_of_queries_for_any_number_of_rows(): void
    {
        $this->actingAs($this->user());
        $count = function (string $url): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get($url)->assertOk();

            return count(DB::getQueryLog());
        };

        $this->workOrder();
        $before = [$count('/admin'), $count('/admin/wo')];
        for ($i = 0; $i < 4; $i++) {
            $this->workOrder();
        }

        $this->assertSame($before, [$count('/admin'), $count('/admin/wo')]);
    }
}

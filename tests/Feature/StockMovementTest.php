<?php

namespace Tests\Feature;

use App\Models\MasterBarang;
use App\Models\PicLapangan;
use App\Models\StockIn;
use App\Models\Teknisi;
use App\Models\TransaksiPenukaran;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\ReadsSpreadsheets;
use Tests\TestCase;

class StockMovementTest extends TestCase
{
    use ReadsSpreadsheets, RefreshDatabase;

    private function user(string $role = 'admin'): User
    {
        return User::factory()->create(['role' => $role, 'aktif' => true]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function barang(array $data = []): MasterBarang
    {
        return MasterBarang::create([
            'kode_barang' => fake()->unique()->bothify('BRG-####'), 'nama_barang' => 'Valve', 'satuan' => 'unit', 'stok_ready' => 10, 'min_stok' => 2, ...$data,
        ])->refresh();
    }

    /**
     * @param  list<array{0: MasterBarang, 1: int}>  $items
     * @return array<string, mixed>
     */
    private function delivery(array $items): array
    {
        return [
            'tanggal_masuk' => now()->format('Y-m-d'), 'pemasok' => 'CV Sumber Teknik', 'nomor_dokumen' => 'SJ-88',
            'items' => array_map(fn (array $item) => ['master_barang_id' => $item[0]->id, 'jumlah' => $item[1]], $items),
        ];
    }

    private function exchange(MasterBarang $broken, MasterBarang $replacement, int $quantity): TransaksiPenukaran
    {
        $this->postJson('/admin/penukaran', [
            'master_barang_id' => $broken->id, 'replacement_barang_id' => $replacement->id,
            'pic_lapangan_id' => PicLapangan::create(['nama' => 'PIC'])->id, 'teknisi_id' => Teknisi::create(['nama' => 'Teknisi'])->id,
            'jumlah' => $quantity, 'status_awal' => 'repair',
        ])->assertCreated();

        return TransaksiPenukaran::latest('id')->firstOrFail();
    }

    public function test_one_delivery_adds_stock_for_every_item_under_one_number(): void
    {
        $this->travelTo(Carbon::parse('2026-12-27 09:00', 'Asia/Jakarta'));
        [$valve, $hammer] = [$this->barang(), $this->barang(['nama_barang' => 'Hammer', 'stok_ready' => 0])];
        $this->actingAs($this->user('supervisor'));

        $this->postJson('/admin/barang-masuk', $this->delivery([[$valve, 5], [$hammer, 3]]))->assertCreated();
        $this->postJson('/admin/barang-masuk', $this->delivery([[$valve, 1]]))->assertCreated();

        $this->assertSame([16, 3], [$valve->refresh()->stok_ready, $hammer->refresh()->stok_ready]);
        $this->assertSame(['BM-202612-0001', 'BM-202612-0001', 'BM-202612-0002'], StockIn::orderBy('id')->pluck('nomor_masuk')->all());
        $this->get('/admin/barang-masuk?search=hammer')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('StockIn/Index')->has('stockIns.data', 1)->where('stockIns.data.0.tanggal_masuk', '2026-12-27'));
    }

    public function test_an_invalid_delivery_changes_nothing(): void
    {
        [$valve, $inactive] = [$this->barang(), $this->barang(['aktif' => false])];
        $this->actingAs($this->user());

        $this->postJson('/admin/barang-masuk', $this->delivery([[$valve, 5], [$inactive, 1]]))->assertJsonValidationErrorFor('items.1.master_barang_id');
        $this->postJson('/admin/barang-masuk', $this->delivery([[$valve, 5], [$valve, 1]]))->assertJsonValidationErrorFor('items.1.master_barang_id');
        $this->postJson('/admin/barang-masuk', $this->delivery([[$valve, 0]]))->assertJsonValidationErrorFor('items.0.jumlah');
        $this->postJson('/admin/barang-masuk', $this->delivery([]))->assertJsonValidationErrorFor('items');
        $this->postJson('/admin/barang-masuk', [...$this->delivery([[$valve, 1]]), 'tanggal_masuk' => now()->addDay()->format('Y-m-d')])
            ->assertJsonValidationErrorFor('tanggal_masuk');

        $this->assertSame(10, $valve->refresh()->stok_ready);
        $this->assertDatabaseCount('stock_ins', 0);
    }

    public function test_a_mistake_can_be_cancelled_once_while_the_stock_is_still_there(): void
    {
        $valve = $this->barang(['stok_ready' => 0]);
        $this->actingAs($this->user());
        $this->postJson('/admin/barang-masuk', $this->delivery([[$valve, 5]]))->assertCreated();
        $this->postJson('/admin/barang-masuk', $this->delivery([[$valve, 4]]))->assertCreated();
        [$first, $second] = StockIn::orderBy('id')->get()->all();

        $this->postJson("/admin/barang-masuk/{$second->id}/cancel", ['alasan' => 'Salah pilih barang'])->assertOk();
        $this->assertSame(5, $valve->refresh()->stok_ready);
        $this->postJson("/admin/barang-masuk/{$second->id}/cancel", ['alasan' => 'Salah pilih barang'])->assertJsonValidationErrorFor('alasan');

        $this->exchange($this->barang(), $valve, 1);
        $this->postJson("/admin/barang-masuk/{$first->id}/cancel", ['alasan' => 'Salah pilih barang'])->assertJsonValidationErrorFor('alasan');
        $this->assertSame(4, $valve->refresh()->stok_ready);

        $this->actingAs(User::factory()->superAdmin()->create())->get('/admin/audit?search=batalkan+barang+masuk')
            ->assertInertia(fn (AssertableInertia $page) => $page->has('activities.data', 1)
                ->where('activities.data.0.objek_nama', $second->nomor_masuk)
                ->where('activities.data.0.perubahan', fn (string $text) => str_contains($text, 'Stok ready: 9 → 5') && str_contains($text, 'Salah pilih barang')));
    }

    #[DataProvider('managerRoutes')]
    public function test_operators_can_only_view(string $method, string $url): void
    {
        $barang = $this->barang();
        $this->actingAs($this->user('operator'));

        $this->json($method, str_replace('{barang}', (string) $barang->id, $url))->assertForbidden();
        $this->get('/admin/barang-masuk')->assertOk();
        $this->get("/admin/barang/{$barang->id}/kartu-stok")->assertOk();
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function managerRoutes(): array
    {
        return [
            'form' => ['GET', '/admin/barang-masuk/create'],
            'store' => ['POST', '/admin/barang-masuk'],
            'export' => ['GET', '/admin/barang-masuk/export'],
            'card export' => ['GET', '/admin/barang/{barang}/kartu-stok/export'],
        ];
    }

    public function test_the_stock_card_explains_every_change_and_ends_at_the_current_stock(): void
    {
        [$valve, $other] = [$this->barang(), $this->barang()];
        $this->actingAs($this->user());

        $this->travelTo(Carbon::parse('2026-11-10 08:00', 'Asia/Jakarta'));
        $this->postJson('/admin/barang-masuk', $this->delivery([[$valve, 5]]))->assertCreated();
        $this->travelTo(Carbon::parse('2026-11-30 23:59:59', 'Asia/Jakarta'));
        $this->exchange($valve, $valve, 4);
        $this->travelTo(Carbon::parse('2026-12-01 00:00', 'Asia/Jakarta'));
        $this->postJson('/admin/wo/'.WorkOrder::latest('id')->value('id').'/handover', ['hasil' => 'berhasil', 'rincian_perbaikan' => 'Seal diganti'])->assertOk();
        $this->travelTo(Carbon::parse('2026-12-02 08:00', 'Asia/Jakarta'));
        $reversed = $this->exchange($other, $valve, 2);
        $this->postJson("/admin/penukaran/{$reversed->id}/reverse", ['alasan' => 'Salah input'])->assertOk();
        $this->travelTo(Carbon::parse('2026-12-03 08:00', 'Asia/Jakarta'));
        $this->postJson('/admin/penyesuaian-stok', ['master_barang_id' => $valve->id, 'stok_sesudah' => 12, 'jenis_penyesuaian' => 'opname', 'alasan' => 'Hitung fisik'])->assertCreated();
        $this->travelTo(Carbon::parse('2026-12-04 08:00', 'Asia/Jakarta'));
        $this->postJson('/admin/barang-masuk/'.StockIn::value('id').'/cancel', ['alasan' => 'Salah barang'])->assertOk();

        $url = "/admin/barang/{$valve->id}/kartu-stok";
        $this->get($url)->assertInertia(function (AssertableInertia $page) use ($valve) {
            $rows = array_map(fn (array $row) => [$row['jenis'], $row['perubahan'], $row['sisa']], $page->toArray()['props']['movements']['data']);
            $this->assertSame([
                ['Barang masuk dibatalkan', -5, 7],
                ['Penyesuaian stok', -3, 12],
                ['Penukaran dibatalkan', 2, 15],
                ['Keluar untuk penukaran', -2, 13],
                ['Selesai diperbaiki', 4, 15],
                ['Keluar untuk penukaran', -4, 11],
                ['Barang masuk', 5, 15],
            ], $rows);
            $page->where('summary', ['awal' => 10, 'masuk' => 11, 'keluar' => 14, 'akhir' => 7]);
            $this->assertSame(7, $valve->refresh()->stok_ready);
        });

        $this->get($url.'?start_date=2026-11-30&end_date=2026-11-30')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('movements.data', 1)->where('movements.data.0.sisa', 11)
            ->where('summary', ['awal' => 15, 'masuk' => 0, 'keluar' => 4, 'akhir' => 11]));

        $sheet = $this->sheetText($this->get($url.'/export?end_date=2026-11-30'));
        $this->assertStringContainsString('BM-202611-0001', $sheet);
        $this->assertStringNotContainsString('Hitung fisik', $sheet);
    }

    public function test_the_bell_counts_match_the_lists_it_opens(): void
    {
        $this->barang(['stok_ready' => 2]);
        $this->barang(['stok_ready' => 1, 'aktif' => false]);
        $healthy = $this->barang();
        $this->actingAs($this->user('operator'));
        $this->exchange($healthy, $healthy, 1);
        $this->travel(31)->days();

        $this->get('/admin/barang?status=menipis')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('attention', ['low_stock' => 1, 'overdue_wo' => 1])->has('barang.data', 1));
        $this->get('/admin/wo?status=overdue')->assertInertia(fn (AssertableInertia $page) => $page->has('workOrders.data', 1));

        auth()->logout();
        $this->get('/login')->assertInertia(fn (AssertableInertia $page) => $page->where('attention', null));
    }
}

<?php

namespace Tests\Feature;

use App\Models\MasterBarang;
use App\Models\StockAdjustment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\ReadsSpreadsheets;
use Tests\TestCase;

class BarangImportTest extends TestCase
{
    use ReadsSpreadsheets, RefreshDatabase;

    private const array HEADINGS = ['Kode Barang', 'Nama Barang', 'Satuan', 'Lokasi Rak', 'Batas Minimum', 'Stok Fisik'];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->actingAs(User::factory()->create(['role' => 'supervisor', 'aktif' => true]));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function barang(string $kode, array $data = []): MasterBarang
    {
        return MasterBarang::create([
            'kode_barang' => $kode, 'nama_barang' => 'Valve', 'satuan' => 'Ea', 'stok_ready' => 5, 'min_stok' => 2, 'lokasi_rak' => 'A1', ...$data,
        ])->refresh();
    }

    /**
     * Upload the rows and return the preview that the page shows.
     *
     * @param  list<list<mixed>>|UploadedFile  $rows
     * @return array<string, mixed>
     */
    private function preview(array|UploadedFile $rows): array
    {
        $this->post('/admin/barang/import', ['file' => is_array($rows) ? $this->workbook($rows) : $rows])->assertSessionHasNoErrors()->assertRedirect('/admin/barang/import');
        $preview = null;
        $this->get('/admin/barang/import')->assertInertia(function (AssertableInertia $page) use (&$preview) {
            $preview = $page->component('Barang/Import')->toArray()['props']['preview'];
        });

        return $preview;
    }

    public function test_nothing_is_saved_until_the_preview_is_approved(): void
    {
        $changed = $this->barang('BRG-1');
        $same = $this->barang('BRG-2');
        $preview = $this->preview([
            self::HEADINGS,
            ['brg-1', '', '', 'B2', 3, 8],
            ['BRG-2', 'Valve', 'Ea', 'A1', 2, 5],
            [],
            ['BRG-NEW', 'Pompa', 'Unit', '', 1, 4],
            ['BRG-BAD', '', 'Unit', '', -1, 2.5],
        ]);

        $this->assertSame(['baru' => 1, 'ubah' => 1, 'tetap' => 1, 'salah' => 1], $preview['counts']);
        $this->assertSame([2, 3, 5, 6], array_column($preview['rows'], 'baris'));
        $this->assertCount(3, $preview['rows'][3]['errors']);
        $this->assertSame(5, $changed->refresh()->stok_ready);
        $this->assertDatabaseCount('master_barangs', 2);

        $this->post('/admin/barang/import/save', ['fingerprint' => $preview['fingerprint']])->assertRedirect('/admin/barang')
            ->assertSessionHas('success', 'Impor selesai: 1 barang baru, 1 diperbarui, 1 baris dilewati.');

        $changed->refresh();
        $this->assertSame(['BRG-1', 'Valve', 'B2', 3, 8], [$changed->kode_barang, $changed->nama_barang, $changed->lokasi_rak, $changed->min_stok, $changed->stok_ready]);
        $new = MasterBarang::where('kode_barang', 'BRG-NEW')->firstOrFail();
        $this->assertSame([4, 1, true], [$new->stok_ready, $new->min_stok, $new->aktif]);
        $this->assertSame([[5, 8], [0, 4]], StockAdjustment::orderBy('id')->get()->map(fn ($row) => [$row->stok_sebelum, $row->stok_sesudah])->all());
        $this->assertSame('Impor Excel: opname.xlsx', StockAdjustment::value('alasan'));
        $this->assertSame(0, DB::table('inventory_audit_logs')->where('subject_id', $same->id)->where('subject_type', MasterBarang::class)->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_an_outdated_preview_is_shown_again_instead_of_saved(): void
    {
        $item = $this->barang('BRG-1');
        $preview = $this->preview([self::HEADINGS, ['BRG-1', '', '', '', '', 8]]);
        $item->update(['stok_ready' => 4]);

        $this->post('/admin/barang/import/save', ['fingerprint' => $preview['fingerprint']])->assertSessionHasErrors('file');

        $this->assertSame(4, $item->refresh()->stok_ready);
        $this->get('/admin/barang/import')->assertInertia(fn (AssertableInertia $page) => $page->where('preview.rows.0.perubahan.0.lama', '4'));
    }

    public function test_doubtful_rows_are_refused_with_a_reason(): void
    {
        $this->barang('BRG-OFF', ['aktif' => false]);
        $preview = $this->preview([
            self::HEADINGS,
            ['BRG-1', 'Valve', 'Ea', '', '', 1],
            ['brg-1', 'Valve', 'Ea', '', '', 2],
            ['BRG-OFF', '', '', '', '', 9],
            ['', 'Tanpa kode', 'Ea', '', '', 1],
            ['BRG-3', 'Valve', 'Ea', now(), '', 1],
        ]);

        $this->assertSame(5, $preview['counts']['salah']);
        $this->assertStringContainsString('baris 3', $preview['rows'][0]['errors'][0]);
        $this->assertStringContainsString('nonaktif', $preview['rows'][2]['errors'][0]);
        $this->assertStringContainsString('Lokasi Rak', $preview['rows'][4]['errors'][0]);
    }

    public function test_the_filled_template_can_be_uploaded_again_without_changing_anything(): void
    {
        $this->barang('BRG-1', ['part_number' => '0012', 'kategori' => null]);
        $this->barang('104592', ['nama_barang' => 'Valve 1/2" <A> & B', 'min_stok' => 0]);
        $template = $this->get('/admin/barang/import/template?isi=1');
        $rows = $this->sheet($template);
        $this->assertCount(3, $rows);
        $this->assertSame('Stok Sistem (info)', end($rows[0]));

        $this->assertSame(['baru' => 0, 'ubah' => 0, 'tetap' => 2, 'salah' => 0], $this->preview(
            UploadedFile::fake()->createWithContent('data-barang.xlsx', $template->streamedContent()),
        )['counts']);
        $this->assertCount(1, $this->sheet($this->get('/admin/barang/import/template')));
    }

    public function test_formulas_count_by_their_result_and_are_refused_without_one(): void
    {
        $this->barang('BRG-1');
        $this->barang('BRG-2');

        $rows = $this->preview([
            self::HEADINGS,
            ['BRG-1', '', '', '', '', new FormulaCell('=3+4', 7)],
            ['BRG-2', '', '', '', '', new FormulaCell('=3+4')],
        ])['rows'];

        $this->assertSame(['ubah', '7'], [$rows[0]['status'], $rows[0]['perubahan'][0]['baru']]);
        $this->assertSame('salah', $rows[1]['status']);
    }

    #[DataProvider('unreadableFiles')]
    public function test_unreadable_files_are_refused_and_not_kept(\Closure $file, string $message): void
    {
        $this->post('/admin/barang/import', ['file' => $file($this)])->assertSessionHasErrors('file');
        $this->assertStringContainsString($message, session('errors')->first('file'));
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    /**
     * @return array<string, array{\Closure, string}>
     */
    public static function unreadableFiles(): array
    {
        return [
            'not a workbook' => [fn () => UploadedFile::fake()->createWithContent('barang.xlsx', 'bukan excel'), 'tidak bisa dibaca'],
            'old format' => [fn () => UploadedFile::fake()->create('barang.xls', 10), '.xlsx'],
            'wrong headings' => [fn (self $test) => $test->workbook([['Nama'], ['Valve']]), 'Kode Barang'],
            'no rows' => [fn (self $test) => $test->workbook([self::HEADINGS]), 'tidak berisi'],
        ];
    }

    public function test_only_inventory_managers_can_import(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'operator', 'aktif' => true]));

        $this->get('/admin/barang/import')->assertForbidden();
        $this->get('/admin/barang/import/template')->assertForbidden();
        $this->post('/admin/barang/import', ['file' => $this->workbook([self::HEADINGS])])->assertForbidden();
        $this->post('/admin/barang/import/save', ['fingerprint' => 'x'])->assertForbidden();
    }

    public function test_exports_hold_real_numbers_and_never_formulas(): void
    {
        $this->barang('BRG-1', ['nama_barang' => '=HYPERLINK("http://contoh")']);

        $rows = $this->sheet($this->get('/admin/barang/export'));

        $this->assertSame('=HYPERLINK("http://contoh")', $rows[1][2]);
        $this->assertSame(5, $rows[1][6]);
        $this->assertStringNotContainsString('<f>', file_get_contents('zip://'.$this->workbookPath().'#xl/worksheets/sheet1.xml'));
    }

    private function workbookPath(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($path, $this->get('/admin/barang/export')->streamedContent());

        return $path;
    }
}

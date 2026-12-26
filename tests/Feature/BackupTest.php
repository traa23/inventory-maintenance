<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\BackupArchive;
use App\Services\DatabaseDumper;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

class BackupTest extends TestCase
{
    use RefreshDatabase;

    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
        $this->folder = sys_get_temp_dir().DIRECTORY_SEPARATOR.uniqid('backup-test-');
        config(['backup.path' => $this->folder, 'backup.keep_days' => 7]);
        $this->fakeDump(fn (Closure $write) => $write('-- isi database'));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->folder);
        parent::tearDown();
    }

    private function fakeDump(Closure $dump): void
    {
        $this->mock(DatabaseDumper::class)->shouldReceive('write')->andReturnUsing($dump);
    }

    public function test_backup_holds_the_database_and_all_photos(): void
    {
        Storage::disk('local')->put('inventory/after/a.webp', 'foto after');
        Storage::disk('public')->put('inventory/before/b.webp', 'foto before');

        $name = app(BackupArchive::class)->create();

        $zip = new ZipArchive;
        $this->assertTrue($zip->open("{$this->folder}/{$name}"));
        $this->assertSame('-- isi database', $zip->getFromName('database.sql'));
        $this->assertSame('foto after', $zip->getFromName('storage/app/private/inventory/after/a.webp'));
        $this->assertSame('foto before', $zip->getFromName('storage/app/public/inventory/before/b.webp'));
        $zip->close();
        $this->assertCount(1, File::files($this->folder));
    }

    public function test_only_the_latest_backup_days_are_kept(): void
    {
        $start = now()->startOfDay()->addHours(8);
        foreach (range(9, 1) as $days) {
            $this->travelTo($start->copy()->subDays($days));
            app(BackupArchive::class)->create();
        }
        File::put("{$this->folder}/catatan.txt", 'milik pengguna');
        $this->travelTo($start);
        app(BackupArchive::class)->create();
        $this->travel(5)->minutes();
        app(BackupArchive::class)->create();

        $days = app(BackupArchive::class)->all()->map(fn (array $backup) => $backup['created_at']->toDateString());
        $this->assertCount(8, $days);
        $this->assertCount(7, $days->unique());
        $this->assertFileExists("{$this->folder}/catatan.txt");
    }

    public function test_first_request_of_the_day_creates_one_backup(): void
    {
        config(['backup.auto' => true]);
        $this->get('/login')->assertOk();
        $this->assertCount(0, app(BackupArchive::class)->all());

        $this->actingAs(User::factory()->create(['aktif' => true]));
        $this->get('/admin/profile')->assertOk();
        $this->get('/admin/profile')->assertOk();
        $this->assertCount(1, app(BackupArchive::class)->all());

        $this->travel(1)->days();
        $this->get('/admin/profile')->assertOk();
        $this->assertCount(2, app(BackupArchive::class)->all());
    }

    public function test_failed_backup_does_not_disturb_the_page_and_leaves_no_files(): void
    {
        config(['backup.auto' => true]);
        $this->fakeDump(fn () => throw new RuntimeException('gagal'));

        $this->actingAs(User::factory()->create(['aktif' => true]))->get('/admin/profile')->assertOk();

        $this->assertSame([], File::glob("{$this->folder}/*"));
    }

    public function test_super_admin_can_create_and_download_backups(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create(['aktif' => true]));

        $name = $this->postJson('/admin/backup')->assertCreated()->json('file');
        $this->get("/admin/backup/files/{$name}")->assertOk()->assertDownload($name);
        $this->get('/admin/backup/files/backup_20200101_000000.zip')->assertNotFound();
        $this->get('/admin/backup/files/..%2F..%2F.env')->assertNotFound();

        $this->actingAs(User::factory()->create(['role' => 'admin', 'aktif' => true]));
        $this->postJson('/admin/backup')->assertForbidden();
        $this->get("/admin/backup/files/{$name}")->assertForbidden();
    }
}

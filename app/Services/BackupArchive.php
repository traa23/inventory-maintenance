<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

/**
 * Create, list, and rotate zip files that hold the database and all photos.
 */
class BackupArchive
{
    public const string FILE_PATTERN = 'backup_\d{8}_\d{6}\.zip';

    public function __construct(private readonly DatabaseDumper $dumper) {}

    /**
     * Create a backup and return its file name.
     */
    public function create(): string
    {
        $folder = config('backup.path');
        File::ensureDirectoryExists($folder);
        $name = 'backup_'.now()->format('Ymd_His');
        $sql = "{$folder}/{$name}.sql";
        $unfinished = "{$folder}/{$name}.part";

        try {
            $this->writeSql($sql);
            $this->writeZip($unfinished, $sql);
            File::move($unfinished, "{$folder}/{$name}.zip");
        } finally {
            File::delete([$sql, $unfinished]);
        }

        $this->prune();

        return "{$name}.zip";
    }

    /**
     * @return Collection<int, array{name: string, size: int, created_at: CarbonImmutable}>
     */
    public function all(): Collection
    {
        return collect(File::glob(config('backup.path').'/backup_*.zip'))
            ->filter(fn (string $path) => preg_match('/^'.self::FILE_PATTERN.'$/', basename($path)) === 1)
            ->map(fn (string $path) => [
                'name' => basename($path),
                'size' => File::size($path),
                'created_at' => CarbonImmutable::createFromFormat('Ymd_His', substr(basename($path, '.zip'), 7)),
            ])
            ->sortByDesc('name')
            ->values();
    }

    public function path(string $name): ?string
    {
        return $this->all()->contains('name', $name) ? config('backup.path')."/{$name}" : null;
    }

    public function isDue(): bool
    {
        $latest = $this->all()->first();

        return $latest === null || ! $latest['created_at']->isToday();
    }

    private function writeSql(string $path): void
    {
        $handle = fopen($path, 'w');
        if ($handle === false) {
            throw new RuntimeException("Folder cadangan tidak dapat ditulis: {$path}");
        }

        try {
            $this->dumper->write(function (string $text) use ($handle, $path): void {
                if (fwrite($handle, $text) !== strlen($text)) {
                    throw new RuntimeException("File cadangan gagal ditulis: {$path}");
                }
            });
        } finally {
            fclose($handle);
        }
    }

    /**
     * Photos keep their path inside the project, so the zip can be extracted over it.
     */
    private function writeZip(string $path, string $sql): void
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException("File cadangan tidak dapat dibuat: {$path}");
        }

        $zip->addFile($sql, 'database.sql');
        foreach (['local' => 'private', 'public' => 'public'] as $disk => $folder) {
            foreach (Storage::disk($disk)->allFiles('inventory') as $photo) {
                $zip->addFile(Storage::disk($disk)->path($photo), "storage/app/{$folder}/{$photo}");
                $zip->setCompressionName("storage/app/{$folder}/{$photo}", ZipArchive::CM_STORE);
            }
        }

        if (! $zip->close()) {
            throw new RuntimeException("File cadangan gagal disimpan: {$path}");
        }
    }

    private function prune(): void
    {
        $this->all()
            ->groupBy(fn (array $backup) => $backup['created_at']->toDateString())
            ->skip(max(1, config('backup.keep_days')))
            ->flatten(1)
            ->each(fn (array $backup) => File::delete(config('backup.path')."/{$backup['name']}"));
    }
}

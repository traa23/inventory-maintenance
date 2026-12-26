<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\BackupArchive;
use App\Services\DatabaseDumper;
use App\Services\InventoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BackupController extends Controller
{
    public function __construct(private readonly InventoryService $inventory, private readonly BackupArchive $backups) {}

    public function index(Request $request): Response
    {
        abort_unless($request->user()?->isSuperAdmin(), 403, 'Akses ditolak. Fitur Cadangan Database hanya untuk Administrator Utama.');
        $database = config('database.connections.mysql.database');

        $pdo = DB::connection()->getPdo();
        $tables = [];
        $totalBytes = 0;

        $stmt = $pdo->query("
            SELECT table_name, data_length, index_length, table_rows
            FROM information_schema.TABLES
            WHERE table_schema = '{$database}'
            ORDER BY table_name ASC
        ");

        while ($rawRow = $stmt->fetch(\PDO::FETCH_ASSOC)) {
            $row = array_change_key_case($rawRow, CASE_LOWER);
            $size = (int) ($row['data_length'] ?? 0) + (int) ($row['index_length'] ?? 0);
            $totalBytes += $size;
            $tables[] = [
                'name' => $row['table_name'] ?? '',
                'rows' => (int) ($row['table_rows'] ?? 0),
                'size_kb' => round($size / 1024, 2),
            ];
        }

        return Inertia::render('Backup/Index', [
            'database' => [
                'name' => $database,
                'engine' => 'MySQL 8.0',
                'host' => config('database.connections.mysql.host').':'.config('database.connections.mysql.port'),
                'total_tables' => count($tables),
                'total_size_mb' => round($totalBytes / (1024 * 1024), 2),
            ],
            'tables' => $tables,
            'backups' => $this->backups->all(),
            'automatic' => [
                'enabled' => config('backup.auto'),
                'keep_days' => config('backup.keep_days'),
                'folder' => config('backup.path'),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $userId = $this->userId($request);
        $name = $this->backups->create();
        $this->inventory->audit($userId, 'database.backup_created', $request->user(), ['file' => $name]);

        return $this->respond($request, ['file' => $name], 201, 'Cadangan database dan foto berhasil dibuat.');
    }

    public function file(Request $request, string $file): BinaryFileResponse
    {
        $userId = $this->userId($request);
        $path = $this->backups->path($file);
        abort_unless($path !== null, 404);
        $this->inventory->audit($userId, 'database.backup_downloaded', $request->user(), ['file' => $file]);

        return response()->download($path);
    }

    public function download(Request $request, DatabaseDumper $dumper): StreamedResponse
    {
        $userId = $this->userId($request);
        $user = User::findOrFail($userId);
        abort_unless($user->isSuperAdmin(), 403, 'Akses ditolak. Pengunduhan cadangan database hanya untuk Administrator Utama.');

        $database = config('database.connections.mysql.database');
        $filename = 'backup_besmindo_'.$database.'_'.now()->format('Ymd_His').'.sql';

        $this->inventory->audit($userId, 'database.backup_downloaded', $user, ['database' => $database]);

        return response()->streamDownload(function () use ($dumper): void {
            $dumper->write(function (string $text): void {
                echo $text;
            });
        }, $filename, [
            'Content-Type' => 'application/sql',
        ]);
    }
}

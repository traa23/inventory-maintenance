<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\InventoryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BackupController extends Controller
{
    public function __construct(private readonly InventoryService $inventory) {}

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
        ]);
    }

    public function download(Request $request): StreamedResponse
    {
        $userId = $this->userId($request);
        $user = User::findOrFail($userId);
        abort_unless($user->isSuperAdmin(), 403, 'Akses ditolak. Pengunduhan cadangan database hanya untuk Administrator Utama.');

        $database = config('database.connections.mysql.database');
        $filename = 'backup_besmindo_'.$database.'_'.now()->format('Ymd_His').'.sql';

        $this->inventory->audit($userId, 'database.backup_downloaded', $user, ['database' => $database]);

        return response()->streamDownload(function () use ($database) {
            $pdo = DB::connection()->getPdo();
            echo "-- =====================================================\n";
            echo "-- BESMINDO INVENTORY MANAGEMENT DATABASE BACKUP\n";
            echo "-- Database: {$database}\n";
            echo '-- Timestamp: '.now()->format('Y-m-d H:i:s')."\n";
            echo "-- =====================================================\n\n";
            echo "SET FOREIGN_KEY_CHECKS=0;\n";
            echo "SET SQL_MODE = \"NO_AUTO_VALUE_ON_ZERO\";\n";
            echo "START TRANSACTION;\n";
            echo "SET time_zone = \"+00:00\";\n\n";

            $tables = [];
            $stmt = $pdo->query('SHOW TABLES');
            while ($row = $stmt->fetch(\PDO::FETCH_NUM)) {
                $tables[] = $row[0];
            }

            foreach ($tables as $table) {
                echo "-- -----------------------------------------------------\n";
                echo "-- Table structure for table `{$table}`\n";
                echo "-- -----------------------------------------------------\n";
                echo "DROP TABLE IF EXISTS `{$table}`;\n";

                $createStmt = $pdo->query("SHOW CREATE TABLE `{$table}`");
                $createRow = $createStmt->fetch(\PDO::FETCH_NUM);
                echo ($createRow[1] ?? '').";\n\n";

                $rowsStmt = $pdo->query("SELECT * FROM `{$table}`");
                $rows = $rowsStmt->fetchAll(\PDO::FETCH_ASSOC);

                if (! empty($rows)) {
                    echo "-- Dumping data for table `{$table}`\n";
                    foreach (array_chunk($rows, 100) as $chunk) {
                        $columns = array_keys($chunk[0]);
                        $quotedColumns = array_map(fn ($c) => "`{$c}`", $columns);
                        echo "INSERT INTO `{$table}` (".implode(', ', $quotedColumns).") VALUES\n";

                        $valueLines = [];
                        foreach ($chunk as $r) {
                            $escapedValues = array_map(function ($val) use ($pdo) {
                                if (is_null($val)) {
                                    return 'NULL';
                                }

                                return $pdo->quote($val);
                            }, array_values($r));
                            $valueLines[] = '('.implode(', ', $escapedValues).')';
                        }
                        echo implode(",\n", $valueLines).";\n";
                    }
                    echo "\n";
                }
            }

            echo "SET FOREIGN_KEY_CHECKS=1;\n";
            echo "COMMIT;\n";
        }, $filename, [
            'Content-Type' => 'application/sql',
        ]);
    }
}

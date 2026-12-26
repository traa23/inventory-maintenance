<?php

namespace App\Services;

use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Write the whole MySQL database as an SQL script.
 */
class DatabaseDumper
{
    private const int ROWS_PER_INSERT = 100;

    /**
     * @param  Closure(string): mixed  $write
     */
    public function write(Closure $write): void
    {
        DB::transaction(fn () => $this->writeAll($write));
    }

    /**
     * @param  Closure(string): mixed  $write
     */
    private function writeAll(Closure $write): void
    {
        $pdo = DB::connection()->getPdo();
        $database = config('database.connections.mysql.database');

        $write("-- =====================================================\n");
        $write("-- BESMINDO INVENTORY MANAGEMENT DATABASE BACKUP\n");
        $write("-- Database: {$database}\n");
        $write('-- Timestamp: '.now()->format('Y-m-d H:i:s')."\n");
        $write("-- =====================================================\n\n");
        $write("SET NAMES utf8mb4;\n");
        $write("SET FOREIGN_KEY_CHECKS=0;\n");
        $write("SET SQL_MODE = \"NO_AUTO_VALUE_ON_ZERO\";\n");
        $write("START TRANSACTION;\n");
        $write("SET time_zone = \"{$this->sessionOffset($pdo)}\";\n\n");

        foreach ($pdo->query('SHOW TABLES')->fetchAll(\PDO::FETCH_COLUMN) as $table) {
            $this->writeTable($pdo, $table, $write);
        }

        $write("SET FOREIGN_KEY_CHECKS=1;\n");
        $write("COMMIT;\n");
    }

    /**
     * @param  Closure(string): mixed  $write
     */
    private function writeTable(\PDO $pdo, string $table, Closure $write): void
    {
        $write("-- -----------------------------------------------------\n");
        $write("-- Table structure for table `{$table}`\n");
        $write("-- -----------------------------------------------------\n");
        $write("DROP TABLE IF EXISTS `{$table}`;\n");
        $write($pdo->query("SHOW CREATE TABLE `{$table}`")->fetch(\PDO::FETCH_NUM)[1].";\n\n");

        $rows = $pdo->query("SELECT * FROM `{$table}`");
        $count = 0;
        while ($row = $rows->fetch(\PDO::FETCH_ASSOC)) {
            if ($count % self::ROWS_PER_INSERT === 0) {
                $columns = implode(', ', array_map(fn (string $column) => "`{$column}`", array_keys($row)));
                $write(($count > 0 ? ";\n" : '')."INSERT INTO `{$table}` ({$columns}) VALUES\n");
            } else {
                $write(",\n");
            }
            $write('('.implode(', ', array_map(fn ($value) => $value === null ? 'NULL' : $pdo->quote((string) $value), $row)).')');
            $count++;
        }

        if ($count > 0) {
            $write(";\n\n");
        }
    }

    /**
     * Timestamps are read in the time zone of this connection, so the restore must use the same one.
     */
    private function sessionOffset(\PDO $pdo): string
    {
        $minutes = (int) $pdo->query('SELECT TIMESTAMPDIFF(MINUTE, UTC_TIMESTAMP(), NOW())')->fetchColumn();

        return sprintf('%s%02d:%02d', $minutes < 0 ? '-' : '+', intdiv(abs($minutes), 60), abs($minutes) % 60);
    }
}

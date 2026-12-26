<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add the columns that previously existed only in database.sql.
     *
     * This runs before the reversal migration, which places its columns after
     * status_kembali. Databases imported from database.sql already have every
     * column, so each one is added only when it is missing.
     */
    public function up(): void
    {
        $this->addMissingColumns('users', [
            'departemen' => fn (Blueprint $table) => $table->string('departemen', 100)->nullable(),
        ]);

        $this->addMissingColumns('master_barangs', [
            'part_number' => fn (Blueprint $table) => $table->string('part_number', 100)->nullable(),
            'min_stok' => fn (Blueprint $table) => $table->unsignedInteger('min_stok')->default(0),
            'lokasi_rak' => fn (Blueprint $table) => $table->string('lokasi_rak', 100)->nullable(),
        ]);

        $this->addMissingColumns('transaksi_penukarans', [
            'nomor_dokumen_pb' => fn (Blueprint $table) => $table->string('nomor_dokumen_pb', 100)->nullable(),
            'departemen' => fn (Blueprint $table) => $table->string('departemen', 100)->nullable(),
            'rig_charge' => fn (Blueprint $table) => $table->string('rig_charge', 100)->nullable(),
            'satuan' => fn (Blueprint $table) => $table->string('satuan', 50)->default('Ea'),
            'status_kembali' => fn (Blueprint $table) => $table->string('status_kembali', 50)->default('Belum Kembali'),
        ]);

        $this->addMissingColumns('work_orders', [
            'prioritas' => fn (Blueprint $table) => $table->string('prioritas', 50)->default('medium'),
            'target_selesai_at' => fn (Blueprint $table) => $table->timestamp('target_selesai_at')->nullable(),
        ]);
    }

    /**
     * Intentionally empty: these columns may have come from database.sql and
     * hold real data, so rolling back must not drop them.
     */
    public function down(): void
    {
        //
    }

    /**
     * @param  array<string, Closure(Blueprint): mixed>  $columns
     */
    private function addMissingColumns(string $tableName, array $columns): void
    {
        foreach ($columns as $column => $definition) {
            if (! Schema::hasColumn($tableName, $column)) {
                Schema::table($tableName, $definition);
            }
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Store the after photos as a JSON list, keeping each existing photo as
     * the first entry.
     */
    public function up(): void
    {
        Schema::table('work_orders', function (Blueprint $table) {
            $table->text('foto_after')->nullable()->change();
        });

        foreach (DB::table('work_orders')->whereNotNull('foto_after')->pluck('foto_after', 'id') as $id => $path) {
            if (! is_array(json_decode($path, true))) {
                DB::table('work_orders')->where('id', $id)->update(['foto_after' => json_encode([$path]), 'updated_at' => DB::raw('updated_at')]);
            }
        }
    }

    /**
     * The old column holds a single path, so only the first photo is kept.
     */
    public function down(): void
    {
        foreach (DB::table('work_orders')->whereNotNull('foto_after')->pluck('foto_after', 'id') as $id => $photos) {
            DB::table('work_orders')->where('id', $id)->update(['foto_after' => json_decode($photos, true)[0] ?? null, 'updated_at' => DB::raw('updated_at')]);
        }

        Schema::table('work_orders', function (Blueprint $table) {
            $table->string('foto_after')->nullable()->change();
        });
    }
};

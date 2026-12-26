<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pic_lapangans')) {
            Schema::create('pic_lapangans', function (Blueprint $table) {
                $table->id();
                $table->string('nama');
                $table->string('nomor_identitas')->nullable()->unique();
                $table->string('departemen')->nullable();
                $table->string('lokasi')->nullable();
                $table->boolean('aktif')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('teknisis')) {
            Schema::create('teknisis', function (Blueprint $table) {
                $table->id();
                $table->string('nama');
                $table->string('keahlian')->nullable();
                $table->string('kontak')->nullable();
                $table->boolean('aktif')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasColumn('users', 'role')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('role')->default('admin');
            });
        }
        if (! Schema::hasColumn('users', 'aktif')) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('aktif')->default(true);
            });
        }

        Schema::table('transaksi_penukarans', function (Blueprint $table) {
            $table->foreignId('replacement_barang_id')->nullable()->constrained('master_barangs');
            $table->foreignId('pic_lapangan_id')->nullable()->constrained('pic_lapangans');
        });

        Schema::table('work_orders', function (Blueprint $table) {
            $table->foreignId('teknisi_id')->nullable()->constrained('teknisis');
        });

        Schema::create('inventory_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users');
            $table->string('aksi');
            $table->string('subject_type');
            $table->unsignedBigInteger('subject_id');
            $table->json('perubahan')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_audit_logs');
        Schema::table('work_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('teknisi_id');
        });
        Schema::table('transaksi_penukarans', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pic_lapangan_id');
            $table->dropConstrainedForeignId('replacement_barang_id');
        });
        // Do not drop role: another authentication module may own that column.
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('aktif');
        });
        Schema::dropIfExists('teknisis');
        Schema::dropIfExists('pic_lapangans');
    }
};

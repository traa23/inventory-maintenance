<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('stock_ins', function (Blueprint $table) {
            $table->id();
            $table->string('nomor_masuk', 50)->index(); // shared by every item of one delivery
            $table->foreignId('master_barang_id')->constrained('master_barangs');
            $table->foreignId('user_id')->constrained('users');
            $table->unsignedInteger('jumlah');
            $table->date('tanggal_masuk')->index();
            $table->string('pemasok', 150)->nullable();
            $table->string('nomor_dokumen', 100)->nullable();
            $table->text('keterangan')->nullable();
            $table->timestamp('dibatalkan_at')->nullable();
            $table->foreignId('dibatalkan_oleh')->nullable()->constrained('users');
            $table->text('alasan_batal')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stock_ins');
    }
};

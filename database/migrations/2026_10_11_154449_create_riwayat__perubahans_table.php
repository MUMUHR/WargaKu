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
        Schema::create('riwayat__perubahans', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('warga_id')->nullable();
            $table->foreign('warga_id')->references('id')->on('wargas')->nullOnDelete();

            $table->unsignedInteger('keluarga_id');
            $table->foreign('keluarga_id')->references('id')->on('keluargas')->cascadeOnDelete();
            $table->enum('jenis_pengajuan', ['ubah_data', 'tambah_anggota']);
            $table->json('data_lama')->nullable();
            $table->json('data_baru');
            $table->string('bukti_path', 255);
            $table->enum('status', ['menunggu', 'disetujui', 'ditolak', 'dibatalkan'])->default('menunggu');
            $table->text('alasan')->nullable();
            $table->unsignedInteger('admin_id')->nullable();
            $table->foreign('admin_id')->references('id')->on('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('riwayat__perubahans');
    }
};

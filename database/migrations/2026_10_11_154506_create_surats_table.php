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
        Schema::create('surats', function (Blueprint $table) {
            $table->increments('id');

            $table->unsignedInteger('pemohon_id')->nullable();
            $table->foreign('pemohon_id')->references('id')->on('wargas')->nullOnDelete();

            $table->unsignedInteger('warga_tujuan_id')->nullable();
            $table->foreign('warga_tujuan_id')->references('id')->on('wargas')->nullOnDelete();

            $table->text('keperluan');

            $table->string('nomor_surat', 50)->nullable()->unique();

            $table->enum('status', ['menunggu', 'disetujui', 'ditolak', 'dibatalkan'])
                ->default('menunggu');

            $table->text('alasan')->nullable();
            
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('surats');
    }
};

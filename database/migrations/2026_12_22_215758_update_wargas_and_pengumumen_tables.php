<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. pekerjaan tidak boleh NULL
        DB::table('wargas')
            ->whereNull('pekerjaan')
            ->update(['pekerjaan' => 'Belum Bekerja']);

        Schema::table('wargas', function (Blueprint $table) {
            $table->string('pekerjaan', 100)->nullable(false)->change();
        });

        // 2. hapus admin_id
        Schema::table('pengumumen', function (Blueprint $table) {
            $table->dropForeign(['admin_id']);
            $table->dropColumn('admin_id');
        });
    }

    public function down(): void
    {
        Schema::table('pengumumen', function (Blueprint $table) {
            $table->foreignId('admin_id')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::table('wargas', function (Blueprint $table) {
            $table->string('pekerjaan', 100)->nullable()->change();
        });
    }
};
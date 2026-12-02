<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Hapus" dokter berarti mengarsipkannya, sama seperti poliklinik: dokter hilang dari daftar dan
 * pemesanan, sementara antrean, pemeriksaan, dan laporan lama tetap menunjuk ke sana.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('doctors', function (Blueprint $table) {
            $table->timestamp('archived_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('doctors', function (Blueprint $table) {
            $table->dropColumn('archived_at');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tanda komponen gaji yang otomatis berlaku untuk semua pegawai aktif,
 * tanpa perlu dipasang satu per satu di Atur Komponen Gaji.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['allowances', 'deductions'] as $tabel) {
            Schema::table($tabel, function (Blueprint $table) {
                $table->boolean('otomatis')->default(false)->after('jenis');
            });
        }
    }

    public function down(): void
    {
        foreach (['allowances', 'deductions'] as $tabel) {
            Schema::table($tabel, function (Blueprint $table) {
                $table->dropColumn('otomatis');
            });
        }
    }
};
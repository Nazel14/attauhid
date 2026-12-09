<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Kolom `panel` memisahkan log panel tahfizh dan panel keuangan yang
 * tersimpan di satu tabel. Log lama diisi dari nama modulnya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('log_activities', function (Blueprint $table) {
            $table->string('panel', 20)->default('tahfizh')->after('role')->index();
        });

        DB::table('log_activities')
            ->whereIn('module', [
                'pembayaran', 'tagihan', 'invoice-header', 'item-tagihan', 'pengeluaran',
                'payroll-header', 'payroll-detail', 'mutasi-kas', 'rekening', 'rkas-header',
                'rkas-detail', 'jabatan', 'tunjangan', 'potongan', 'tarif', 'pegawai', 'absensi',
            ])
            ->update(['panel' => 'keuangan']);

        DB::table('log_activities')->where('module', 'auth')->update(['panel' => 'umum']);
    }

    public function down(): void
    {
        Schema::table('log_activities', function (Blueprint $table) {
            $table->dropIndex(['panel']);
            $table->dropColumn('panel');
        });
    }
};
<?php

namespace App\Http\Controllers\Keuangan;

use App\Http\Controllers\Admin\LogActivityController;
use App\Models\LogActivity;

/**
 * Log aktivitas panel keuangan.
 *
 * Seluruh logika diwarisi dari log activity panel tahfizh; yang berbeda
 * hanya panel yang ditampilkan, halaman Inertia, dan nama route-nya.
 * Datanya satu tabel (log_activities), dipisah lewat kolom `panel`.
 */
class LogAktivitasController extends LogActivityController
{
    protected string $panel         = LogActivity::PANEL_KEUANGAN;
    protected string $halaman       = 'Keuangan/Logs';
    protected string $rute          = 'keuangan.pengaturan.logs';
    protected string $ruteDashboard = 'keuangan.dashboard';
}
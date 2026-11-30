<?php

namespace App\Models\Keuangan\Payroll;

use App\Models\Keuangan\MasterData\Pegawai;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Absensi extends Model
{
    protected $table = 'attendances';

    protected $fillable = ['employee_id', 'date', 'status'];

    /*
     * 'date:Y-m-d', BUKAN 'date'.
     *
     * Cast 'date' biasa dikirim ke frontend sebagai waktu UTC lengkap.
     * Karena zona waktu aplikasi Asia/Jakarta (UTC+7), tanggal
     * 2026-11-02 00:00 WIB terkirim sebagai "2026-11-01T17:00:00.000000Z",
     * dan timesheet membaca 10 karakter pertamanya → "2026-11-01".
     * Akibatnya SEMUA absensi tampil mundur satu hari (Hadir muncul di
     * hari Minggu, simpan terlihat "pindah" ke tanggal sebelumnya).
     *
     * Dengan format Y-m-d, yang terkirim persis "2026-11-02" — tanpa jam,
     * tanpa zona waktu. Di sisi PHP nilainya tetap objek Carbon, jadi
     * $absensi->date->format(...) di controller tidak berubah.
     */
    protected $casts = [
        'date' => 'date:Y-m-d',
    ];

    public const STATUS = ['Hadir', 'Sakit', 'Izin', 'Alfa'];

    /** Status yang dihitung sebagai tidak masuk saat penggajian. */
    public const TIDAK_MASUK = ['Sakit', 'Izin', 'Alfa'];

    public function pegawai(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class, 'employee_id')->withTrashed();
    }
}
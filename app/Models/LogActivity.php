<?php
// app/Models/LogActivity.php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;

class LogActivity extends Model
{
    use HasFactory;

    /**
     * Panel asal sebuah log. Satu tabel untuk dua panel; halaman log
     * masing-masing panel hanya menampilkan miliknya sendiri.
     *
     *  - tahfizh  : aksi dari panel raport (admin, guru, santri)
     *  - keuangan : aksi dari panel keuangan (/keuangan/...)
     *  - umum     : login & logout — halaman login dipakai bersama
     */
    public const PANEL_TAHFIZH  = 'tahfizh';
    public const PANEL_KEUANGAN = 'keuangan';
    public const PANEL_UMUM     = 'umum';

    /**
     * Label modul. Satu sumber untuk accessor formatted_module dan
     * daftar filter di LogActivityController.
     *
     * Modul keuangan: kuncinya harus sama persis dengan hasil
     * Str::kebab(class_basename($model)) di AuditObserver.
     */
    public const MODUL_TAHFIZH = [
        'auth'          => 'Autentikasi',
        'santri'        => 'Santri',
        'guru'          => 'Guru',
        'kelas'         => 'Kelas',
        'presensi'      => 'Presensi',
        'setoran'       => 'Setoran',
        'rapot'         => 'Rapot',
        'sesi-presensi' => 'Sesi Presensi',
        'monitoring'    => 'Monitoring',
        'log-activity'  => 'Log Activity',
    ];

    public const MODUL_KEUANGAN = [
        'pembayaran'     => 'Pembayaran',
        'tagihan'        => 'Tagihan',
        'invoice-header' => 'Tagihan (Induk)',
        'item-tagihan'   => 'Item Tagihan',
        'pengeluaran'    => 'Pengeluaran',
        'payroll-header' => 'Penggajian',
        'payroll-detail' => 'Rincian Gaji',
        'mutasi-kas'     => 'Mutasi Kas',
        'rekening'       => 'Rekening',
        'rkas-header'    => 'RKAS',
        'rkas-detail'    => 'Rincian RKAS',
        'jabatan'        => 'Jabatan',
        'tunjangan'      => 'Tunjangan',
        'potongan'       => 'Potongan',
        'tarif'          => 'Tarif',
        'pegawai'        => 'Pegawai',
        'absensi'        => 'Absensi Pegawai',
    ];

    protected $fillable = [
        'user_id',
        'role',
        'panel',
        'activity_type',
        'module',
        'description',
        'model_type',
        'model_id',
        'old_values',
        'new_values',
        'ip_address',
        'user_agent',
    ];

    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Panel diisi otomatis saat log dibuat — dari LogActivity::log(),
     * trait LogsActivity, maupun AuditObserver. Kode pencatat yang sudah
     * ada tidak perlu diubah sama sekali.
     */
    protected static function booted(): void
    {
        static::creating(function (LogActivity $log) {
            $log->panel ??= self::tebakPanel($log->module);
        });
    }

    /**
     * Ditentukan dari panel tempat aksi dilakukan, bukan jenis datanya:
     * data guru yang diedit dari Data Pegawai masuk log keuangan,
     * yang diedit dari Management Guru masuk log tahfizh.
     */
    public static function tebakPanel(?string $module): string
    {
        if ($module === 'auth') {
            return self::PANEL_UMUM;
        }

        if (Request::is('keuangan', 'keuangan/*')) {
            return self::PANEL_KEUANGAN;
        }

        // Di luar request web (artisan, queue): tebak dari nama modul.
        if (app()->runningInConsole() && array_key_exists((string) $module, self::MODUL_KEUANGAN)) {
            return self::PANEL_KEUANGAN;
        }

        return self::PANEL_TAHFIZH;
    }

    /**
     * Relasi ke User
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Polymorphic relation ke model yang di-log
     */
    public function model()
    {
        return $this->morphTo();
    }

    /**
     * Helper static method untuk membuat log
     */
    public static function log(
        string $activityType,
        string $module,
        string $description,
        $model = null,
        ?array $oldValues = null,
        ?array $newValues = null
    ) {
        $user = Auth::user();

        return self::create([
            'user_id' => $user?->id,
            'role' => $user?->role ?? 'guest',
            'activity_type' => $activityType,
            'module' => $module,
            'description' => $description,
            'model_type' => $model ? get_class($model) : null,
            'model_id' => $model?->id ?? null,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'ip_address' => Request::ip(),
            'user_agent' => Request::userAgent(),
        ]);
    }

    /* ========================================
     * QUERY SCOPES
     * ======================================== */

    /**
     * Filter by panel. Panel tahfizh ikut menampilkan log 'umum'
     * (login/logout), sama seperti sebelum kolom panel ada.
     * Nilai 'semua' = tanpa filter (khusus super-admin).
     */
    public function scopeByPanel($query, string $panel)
    {
        return match ($panel) {
            'semua'              => $query,
            self::PANEL_TAHFIZH  => $query->whereIn('panel', [self::PANEL_TAHFIZH, self::PANEL_UMUM]),
            default              => $query->where('panel', $panel),
        };
    }

    /**
     * Filter by role
     */
    public function scopeByRole($query, string $role)
    {
        return $query->where('role', $role);
    }

    /**
     * Filter by module
     */
    public function scopeByModule($query, string $module)
    {
        return $query->where('module', $module);
    }

    /**
     * Filter by activity type
     */
    public function scopeByActivityType($query, string $type)
    {
        return $query->where('activity_type', $type);
    }

    /**
     * Filter by date range
     */
    public function scopeDateRange($query, $startDate, $endDate)
    {
        return $query->whereBetween('created_at', [$startDate, $endDate]);
    }

    /**
     * Get recent logs (default 30 days)
     */
    public function scopeRecent($query, int $days = 30)
    {
        return $query->where('created_at', '>=', now()->subDays($days));
    }

    /**
     * Get today's logs
     */
    public function scopeToday($query)
    {
        return $query->whereDate('created_at', today());
    }

    /**
     * Search in description
     */
    public function scopeSearch($query, string $keyword)
    {
        return $query->where('description', 'like', "%{$keyword}%");
    }

    /* ========================================
     * ACCESSOR & MUTATOR
     * ======================================== */

    /**
     * Format activity type untuk display
     */
    public function getFormattedActivityTypeAttribute(): string
    {
        return match($this->activity_type) {
            'login' => 'Login',
            'logout' => 'Logout',
            'create' => 'Tambah Data',
            'update' => 'Edit Data',
            'delete' => 'Hapus Data',
            'download' => 'Download',
            'view' => 'Lihat Data',
            'import' => 'Import Data',
            'submit' => 'Submit Data',
            'approve' => 'Approve',
            'reject' => 'Reject',
            default => ucfirst($this->activity_type),
        };
    }

    /**
     * Format module untuk display
     */
    public function getFormattedModuleAttribute(): string
    {
        return self::MODUL_TAHFIZH[$this->module]
            ?? self::MODUL_KEUANGAN[$this->module]
            ?? ucfirst((string) $this->module);
    }

    /**
     * Get badge color based on activity type
     */
    public function getBadgeColorAttribute(): string
    {
        return match($this->activity_type) {
            'login' => 'success',
            'logout' => 'secondary',
            'create' => 'primary',
            'update' => 'info',
            'delete' => 'danger',
            'download' => 'warning',
            'view' => 'secondary',
            'submit' => 'violet',
            'approve' => 'lime',
            'reject' => 'rose',
            default => 'secondary',
        };
    }
}
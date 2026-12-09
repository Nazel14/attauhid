<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LogActivity;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/**
 * Log activity panel tahfizh.
 *
 * Panel keuangan memakai controller yang sama lewat turunan
 * App\Http\Controllers\Keuangan\LogAktivitasController, yang cukup
 * mengganti tiga properti di bawah. Datanya satu tabel, dipisah lewat
 * kolom `panel`.
 */
class LogActivityController extends Controller
{
    /** Panel yang ditampilkan halaman ini (lihat LogActivity::PANEL_*). */
    protected string $panel = LogActivity::PANEL_TAHFIZH;

    /** Folder halaman Inertia: {$halaman}/Index dan {$halaman}/Show. */
    protected string $halaman = 'Admin/Logs';

    /** Prefix nama route: {$rute}.index, .show, .destroy, .cleanup. */
    protected string $rute = 'admin.logs';

    /** Route tombol "Kembali ke Dashboard" di mobile. */
    protected string $ruteDashboard = 'admin.dashboard';

    public function index(Request $request)
    {
        $panel = $this->panelAktif($request);

        $query = LogActivity::with('user')->byPanel($panel)->latest();

        $tab = $request->input('tab', 'all');

        match ($tab) {
            'auth'     => $query->whereIn('activity_type', ['login', 'logout']),
            'crud'     => $query->whereIn('activity_type', ['create', 'update', 'delete']),
            'approval' => $query->whereIn('activity_type', ['submit', 'approve', 'reject']),
            'admin'    => $query->where('role', 'admin'),
            'guru'     => $query->where('role', 'guru'),
            'santri'   => $query->where('role', 'santri'),
            default    => null,
        };

        if ($request->filled('role') && $tab === 'all') {
            $query->byRole($request->role);
        }
        if ($request->filled('module')) {
            $query->byModule($request->module);
        }
        if ($request->filled('activity_type')) {
            $query->byActivityType($request->activity_type);
        }
        if ($request->filled('user_id')) {
            $query->where('user_id', $request->user_id);
        }
        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }
        if ($request->filled('search')) {
            $query->search($request->search);
        }

        $logs = $query->paginate(20)->withQueryString()->onEachSide(0);

        // ✅ Serialize setiap item log jadi array plain agar field yang dipakai
        // di frontend (formatted_activity_type, formatted_module, dsb) selalu
        // ikut terkirim, terlepas dari $appends di model.
        $logs->getCollection()->transform(function (LogActivity $log) {
            return [
                'id' => $log->id,
                'user' => $log->user ? [
                    'id' => $log->user->id,
                    'name' => $log->user->name,
                ] : null,
                'role' => $log->role,
                'panel' => $log->panel,
                'activity_type' => $log->activity_type,
                'formatted_activity_type' => $log->formatted_activity_type,
                'module' => $log->module,
                'formatted_module' => $log->formatted_module,
                'description' => $log->description,
                'created_at_full' => optional($log->created_at)->format('d/m/Y H:i'),
                'created_at_short' => optional($log->created_at)->format('d/m H:i'),
            ];
        });

        // Hanya user & role yang pernah muncul di log panel ini — daftar
        // filter panel keuangan tidak dipenuhi ratusan akun santri.
        $userIds = LogActivity::byPanel($panel)->select('user_id')->distinct()->pluck('user_id')->filter();
        $users   = User::whereIn('id', $userIds)->orderBy('name')->get(['id', 'name', 'role']);
        $roles   = LogActivity::byPanel($panel)
            ->select('role')->distinct()->orderBy('role')
            ->pluck('role')->filter()->values();

        $modules       = $this->getModules($panel);
        $activityTypes = $this->getActivityTypes($panel);
        $stats         = $this->getStatistics($request, $panel);

        return Inertia::render("{$this->halaman}/Index", [
            'logs'          => $logs,
            'users'         => $users,
            'roles'         => $roles,
            'modules'       => $modules,
            'activityTypes' => $activityTypes,
            'stats'         => $stats,
            'filters'       => $request->only([
                'tab', 'role', 'module', 'activity_type', 'user_id', 'date_from', 'date_to', 'search', 'panel',
            ]),
            'canManage'     => $this->bolehKelola(),
            'panel'         => $this->panel,
            'panelAktif'    => $panel,
            'routePrefix'   => $this->rute,
            'dashboardRoute'=> $this->ruteDashboard,
        ]);
    }

    public function show(LogActivity $log)
    {
        $this->pastikanMilikPanel($log);

        $log->load('user');

        return Inertia::render("{$this->halaman}/Show", [
            'log' => [
                'id' => $log->id,
                'user' => $log->user ? [
                    'id' => $log->user->id,
                    'name' => $log->user->name,
                ] : null,
                'role' => $log->role,
                'panel' => $log->panel,
                'activity_type' => $log->activity_type,
                'formatted_activity_type' => $log->formatted_activity_type,
                'module' => $log->module,
                'formatted_module' => $log->formatted_module,
                'description' => $log->description,
                'ip_address' => $log->ip_address,
                'user_agent' => $log->user_agent,
                'old_values' => $log->old_values,
                'new_values' => $log->new_values,
                'model_type' => $log->model_type,
                'model_type_short' => $log->model_type ? class_basename($log->model_type) : null,
                'model_id' => $log->model_id,
                'created_at_date' => optional($log->created_at)->format('d F Y'),
                'created_at_time' => optional($log->created_at)->format('H:i:s'),
                'created_at_human' => optional($log->created_at)->diffForHumans(),
            ],
            'canManage'   => $this->bolehKelola(),
            'routePrefix' => $this->rute,
        ]);
    }

    public function cleanup(Request $request)
    {
        if (! $this->bolehKelola()) {
            return redirect()->route("{$this->rute}.index")
                ->with('error', 'Hanya Super Admin yang dapat menghapus log activity!');
        }

        $request->validate(['days' => 'required|integer|min:1']);

        $days       = $request->days;
        $cutoffDate = now()->subDays($days);

        // Cleanup hanya menyentuh log panel ini — membersihkan log tahfizh
        // tidak ikut menghapus jejak keuangan, dan sebaliknya.
        $target = fn () => LogActivity::byPanel($this->panel)->where('created_at', '<', $cutoffDate);
        $count  = $target()->count();

        if ($count === 0) {
            return redirect()->route("{$this->rute}.index")
                ->with('success', 'Tidak ada log yang perlu dihapus untuk periode yang dipilih.');
        }

        $target()->delete();

        return redirect()->route("{$this->rute}.index")
            ->with('success', "Berhasil menghapus {$count} log activity yang lebih dari {$days} hari.");
    }

    public function destroy(LogActivity $log)
    {
        if (! $this->bolehKelola()) {
            return redirect()->route("{$this->rute}.index")
                ->with('error', 'Hanya Super Admin yang dapat menghapus log activity!');
        }

        $this->pastikanMilikPanel($log);

        try {
            $log->delete();
            return redirect()->route("{$this->rute}.index")
                ->with('success', 'Log activity berhasil dihapus.');
        } catch (\Exception $e) {
            return redirect()->back()
                ->with('error', 'Gagal menghapus log activity: ' . $e->getMessage());
        }
    }

    /* ================= Helper ================= */

    protected function bolehKelola(): bool
    {
        return (bool) auth()->user()?->hasPermissionTo('kelola-admin');
    }

    /**
     * Panel yang sedang dilihat. Super-admin boleh memilih "semua" lewat
     * ?panel=semua untuk melihat log kedua panel sekaligus; pengguna lain
     * selalu terkunci ke panel halaman ini.
     */
    protected function panelAktif(Request $request): string
    {
        return $request->input('panel') === 'semua' && $this->bolehKelola()
            ? 'semua'
            : $this->panel;
    }

    /**
     * Log panel lain tidak boleh dibuka lewat URL panel ini — admin
     * tahfizh tidak bisa mengintip log keuangan dengan menebak id.
     * Super-admin dikecualikan.
     */
    protected function pastikanMilikPanel(LogActivity $log): void
    {
        if ($this->bolehKelola()) {
            return;
        }

        $boleh = $this->panel === LogActivity::PANEL_TAHFIZH
            ? in_array($log->panel, [LogActivity::PANEL_TAHFIZH, LogActivity::PANEL_UMUM], true)
            : $log->panel === $this->panel;

        abort_unless($boleh, 404);
    }

    protected function getStatistics($request, string $panel)
    {
        // Satu sumber untuk semua angka, dibatasi panel dan rentang tanggal.
        $dasar = fn () => LogActivity::byPanel($panel)
            ->when($request->filled('date_from'),
                fn ($q) => $q->whereDate('created_at', '>=', $request->date_from))
            ->when($request->filled('date_to'),
                fn ($q) => $q->whereDate('created_at', '<=', $request->date_to));

        return [
            'total' => $dasar()->count(),
            'today' => LogActivity::byPanel($panel)->today()->count(),

            // Diurutkan dari yang terbanyak. Halaman mengambil tiga teratas.
            'by_role' => $dasar()
                ->select('role', DB::raw('count(*) as total'))
                ->groupBy('role')
                ->orderByDesc('total')
                ->pluck('total', 'role')
                ->toArray(),

            'by_activity' => $dasar()
                ->select('activity_type', DB::raw('count(*) as total'))
                ->groupBy('activity_type')
                ->orderByDesc('total')
                ->limit(5)
                ->pluck('total', 'activity_type')
                ->toArray(),

            'by_module' => $dasar()
                ->select('module', DB::raw('count(*) as total'))
                ->groupBy('module')
                ->orderByDesc('total')
                ->limit(5)
                ->pluck('total', 'module')
                ->toArray(),
        ];
    }

    protected function getModules(string $panel)
    {
        // Label rapi dari model, lalu modul yang benar-benar ada di log
        // panel ini tapi belum berlabel ikut ditambahkan sendiri.
        $label = match ($panel) {
            LogActivity::PANEL_KEUANGAN => LogActivity::MODUL_KEUANGAN,
            LogActivity::PANEL_TAHFIZH  => LogActivity::MODUL_TAHFIZH,
            default                     => LogActivity::MODUL_TAHFIZH + LogActivity::MODUL_KEUANGAN,
        };

        $ada = LogActivity::byPanel($panel)->select('module')->distinct()->pluck('module')->filter();

        foreach ($ada as $modul) {
            $label[$modul] ??= ucfirst($modul);
        }

        // Hanya modul yang memang punya log di panel ini.
        return array_intersect_key($label, array_flip($ada->all()));
    }

    /**
     * Tipe aktivitas untuk filter — hanya yang benar-benar ada di log
     * panel ini. Panel keuangan tidak lagi menawarkan Login/Logout atau
     * Submit yang tidak pernah terjadi di sana.
     */
    protected function getActivityTypes(string $panel)
    {
        $label = [
            'login'    => 'Login',
            'logout'   => 'Logout',
            'create'   => 'Tambah Data',
            'update'   => 'Edit Data',
            'delete'   => 'Hapus Data',
            'download' => 'Download',
            'view'     => 'Lihat Data',
            'import'   => 'Import Data',
            'submit'   => 'Submit Data',
            'approve'  => 'Approve',
            'reject'   => 'Reject',
        ];

        $ada = LogActivity::byPanel($panel)
            ->select('activity_type')->distinct()
            ->pluck('activity_type')->filter();

        foreach ($ada as $tipe) {
            $label[$tipe] ??= ucfirst($tipe);
        }

        // Urutan tetap mengikuti daftar di atas, bukan urutan database.
        return array_intersect_key($label, array_flip($ada->all()));
    }
}
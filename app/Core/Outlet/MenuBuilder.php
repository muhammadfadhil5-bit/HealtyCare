<?php

namespace App\Core\Outlet;

use Illuminate\Support\Facades\Route;

class MenuBuilder
{
    public function __construct(private ModuleResolver $modules, private DoctorMenuPolicy $poli) {}

    public function build($user): array
    {
        $catalog = config('erp.module_catalog');
        $items = [];
        foreach ($this->modules->enabled() as $m) {
            $c = $catalog[$m] ?? null;
            if (! $c) {
                continue;
            }
            if (! empty($c['permission']) && (! $user || $user->cannot($c['permission']))) {
                continue;
            }
            // Menu poli khusus: aturan jadwal praktik hari ini + layanan outlet ada di DoctorMenuPolicy.
            if (! $this->poli->allows($user, $m)) {
                continue;
            }
            if ($m === 'Users' && ! ($user?->account_type === 'OUTLET' && $user?->role === 'outlet_admin') && config('erp.mode') === 'local') continue;
            $route = $c['route'] ?? null;
            $url = ($route && Route::has($route)) ? route($route, $c['params'] ?? []) : route('placeholder', ['module' => $m]);
            if ($m === 'Registration' && Route::has('queue.index')) $url = route('queue.index');
            $items[] = [
                'module' => $m,
                'label' => $c['label'],
                'icon' => $c['icon'],
                'url' => $url,
                'active' => $m === 'Registration'
                    ? (request()->routeIs('queue.index') || request()->routeIs('patients.*') || request()->routeIs('visits.*'))
                    : (request()->url() === $url || str_starts_with(request()->url(), rtrim($url, '/').'/') || ($m !== 'Dashboard' && request()->route('module') === $m)),
                'built' => (bool) ($c['built'] ?? false),
            ];
        }

        // Spec Role Manajemen 6: menu tarif untuk Operasional (mengubah) dan Finance (menyetujui).
        if ($user && ($user->can('tariffs.manage') || $user->can('tariffs.approve')) && config('erp.mode') === 'cloud' && Route::has('billing.tariffs') && $user->role !== 'owner') {
            $items[] = ['module' => 'Tariffs', 'label' => 'Tarif', 'icon' => 'receipt', 'url' => route('billing.tariffs'), 'active' => request()->routeIs('billing.tariffs*'), 'built' => true];
        }
        // Role manajemen baru hanya melihat menunya sendiri; item pertama "Dashboard [Role]".
        if ($user && ($only = config("rbac.menus.{$user->role}"))) {
            $byModule = collect($items)->keyBy('module');
            $items = collect($only)->map(fn ($m) => $byModule[$m] ?? null)->filter()->values()->all();
            if (($items[0]['module'] ?? null) === 'Dashboard') {
                $items[0]['label'] = 'Dashboard '.$user->roleLabel();
            }

            return $this->personal($user, $items);
        }

        // Keep the front-desk flow in a predictable order regardless of outlet service order.
        $frontDeskOrder = ['Registration', 'BookingDesk', 'PackageSales'];
        $positions = [];
        $frontDeskItems = [];
        foreach ($items as $index => $item) {
            if (in_array($item['module'], $frontDeskOrder, true)) {
                $positions[] = $index;
                $frontDeskItems[$item['module']] = $item;
            }
        }
        $orderedFrontDeskItems = [];
        foreach ($frontDeskOrder as $module) {
            if (isset($frontDeskItems[$module])) $orderedFrontDeskItems[] = $frontDeskItems[$module];
        }
        foreach ($positions as $offset => $position) {
            $items[$position] = $orderedFrontDeskItems[$offset];
        }

        // Menu dokter (Spec Rekam Medis 2): Antrian Saya (memanggil), Pemeriksaan (menulis RME Draf), Rekam Medis (membaca RME Terkunci).
        if ($user?->role === 'doctor' && ($at = array_search('Emr', array_column($items, 'module'), true)) !== false && Route::has('emr.index')) {
            $records = $items[$at];
            $records['url'] = route('emr.records');
            $records['active'] = request()->routeIs('emr.records*', 'emr.readings.*');
            array_splice($items, $at, 1, [
                ['module' => 'DoctorQueue', 'label' => 'Antrian Saya', 'icon' => 'stethoscope', 'url' => route('emr.index'), 'active' => request()->routeIs('emr.index'), 'built' => true],
                ['module' => 'DoctorExam', 'label' => 'Pemeriksaan', 'icon' => 'scroll-text', 'url' => route('emr.exams'), 'active' => request()->routeIs('emr.exams', 'emr.show'), 'built' => true],
                $records,
            ]);
        }

        // Spec Rawat Inap 6: menu menampilkan jumlah permintaan kamar Menunggu.
        if ($user && in_array($user->role, [...\App\Core\Inpatient\InpatientService::NURSES, 'outlet_admin'], true) && $user->can('inpatient.view') && Route::has('inpatient.requests')
            && ($at = array_search('Inpatient', array_column($items, 'module'), true)) !== false) {
            $n = \App\Models\RoomRequest::where('outlet_id', CurrentOutlet::id())->where('status', 'waiting')->count();
            array_splice($items, $at + 1, 0, [['module' => 'RoomRequests', 'label' => 'Permintaan Kamar'.($n ? " ($n)" : ''), 'icon' => 'bell',
                'url' => route('inpatient.requests'), 'active' => request()->routeIs('inpatient.requests'), 'built' => true]]);
        }

        if ($user?->can('triage.view') && Route::has('triage.index')) {
            $triage = [
                'module' => 'Triage', 'label' => 'Antrian Triase', 'icon' => 'activity',
                'url' => route('triage.index'), 'active' => request()->routeIs('triage.*'), 'built' => true,
            ];
            // Antrian Triase tepat di bawah Absensi (atau di akhir bila Absensi tidak ada).
            $after = array_search('Attendance', array_column($items, 'module'), true);
            array_splice($items, $after === false ? count($items) : $after + 1, 0, [$triage]);
        }

        // Spec Rujukan 5.2: Rujukan Siap Diambil untuk pendaftaran.
        if ($user?->can('registration.view') && Route::has('referrals.index')) {
            $n = \App\Models\Referral::where('outlet_id', \App\Core\Outlet\CurrentOutlet::id())->whereIn('status', \App\Models\Referral::HANDABLE)->count();
            $items[] = ['module' => 'Referrals', 'label' => 'Rujukan'.($n ? " ($n)" : ''), 'icon' => 'scroll-text', 'url' => route('referrals.index'),
                'active' => request()->routeIs('referrals.*'), 'built' => true];
        }

        if (($user?->can('registration.view') || $user?->can('triage.view') || $user?->can('emr.view')) && Route::has('queue.screen')) {
            $items[] = [
                'module' => 'QueueScreen',
                'label' => 'Layar Antrian',
                'icon' => 'monitor',
                'url' => route('queue.screen'),
                'active' => request()->routeIs('queue.screen'),
                'built' => true,
            ];
        }

        return $this->personal($user, $items);
    }

    /** Spec HR §6: Persetujuan Tim untuk atasan, dan Data Saya untuk semua role (di bagian bawah menu). */
    private function personal($user, array $items): array
    {
        if (! $user || ! Route::has('self.index')) {
            return $items;
        }
        if (Route::has('team.index') && \App\Core\Hr\HrService::isSupervisor($user)) {
            $items[] = ['module' => 'TeamApproval', 'label' => 'Persetujuan Tim', 'icon' => 'users', 'url' => route('team.index'), 'active' => request()->routeIs('team.*'), 'built' => true];
        }
        if (Route::has('tasks.index')) {
            $items[] = ['module' => 'MyTasks', 'label' => 'Tugas Saya', 'icon' => 'clipboard', 'url' => route('tasks.index'), 'active' => request()->routeIs('tasks.*'), 'built' => true];
        }
        $items[] = ['module' => 'MyData', 'label' => 'Data Saya', 'icon' => 'user', 'url' => route('self.index'), 'active' => request()->routeIs('self.*'), 'built' => true];

        return $items;
    }
}

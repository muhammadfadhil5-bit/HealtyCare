@props(['module', 'homeLabel' => 'Ringkasan'])
{{-- Tab submenu untuk modul berbasis data master: halaman modul + setiap jenis data, yang aktif ditandai. --}}
@php
    $cfg = config("erp.module_catalog.$module", []);
    $home = ! empty($cfg['route']) && \Illuminate\Support\Facades\Route::has($cfg['route']) ? route($cfg['route'], $cfg['params'] ?? []) : route('placeholder', $module);
    $current = request()->route('entity');
    $items = collect(\App\Core\Entities\EntityRegistry::forModule($module))
        ->filter(fn ($s) => in_array($s['mode'] ?? 'both', ['both', config('erp.mode')], true))
        ->map(fn ($s, $k) => ['label' => $s['label'], 'url' => route('entity.index', $k), 'active' => $current === $k])->values()
        ->prepend(['label' => $homeLabel, 'url' => $home, 'active' => url()->current() === $home]);
    if ($module === 'Finance') {
        // Spec Keuangan bagian 5: halaman Keuangan, lalu data pendukung (biaya, kas & bank, anggaran, aset). Akun & jurnal lewat halamannya sendiri.
        $pendingApprovals = \Illuminate\Support\Facades\DB::table('finance_approvals')->where('status', 'pending')->count();
        $pages = collect([['Ringkasan', 'finance.index'], ['Daftar akun', 'finance.accounts'], ['Jurnal', 'finance.journals'], ['Setoran kasir', 'finance.deposits'],
            ['Rekonsiliasi bank', 'finance.bank'], ['Piutang', 'finance.receivables'], ['Hutang', 'finance.payables'], ['Fee dokter', 'finance.fees'],
            ['Laporan', 'finance.reports'], ['Pajak', 'finance.tax'], ['Tutup buku', 'finance.closing'], ['Persetujuan', 'finance.approvals']])
            ->map(fn ($p) => ['label' => $p[0], 'url' => route($p[1]), 'active' => request()->routeIs($p[1]), 'count' => $p[1] === 'finance.approvals' && $pendingApprovals ? $pendingApprovals : null]);
        $items = $pages->concat($items->slice(1)->reject(fn ($i) => str_contains($i['url'], '/e/accounts') || str_contains($i['url'], '/e/journals')))->values();
    }
    if ($module === 'Insurance') {
        $items = $items->reject(fn ($i) => str_contains($i['url'], '/e/claims'))->values();
        $items->splice(1, 0, [['label' => 'Klaim', 'url' => route('claims.index'), 'active' => request()->routeIs('claims.index')]]);
    }
    if ($module === 'HrPayroll') {
        $items = $items->reject(fn ($i) => str_contains($i['url'], '/e/payslips'))->values();
        $items->push(['label' => 'Persetujuan cuti', 'url' => route('payroll.leaves'), 'active' => request()->routeIs('payroll.leaves')]);
    }
@endphp
@php
    // Modul yang halaman depannya berupa kartu: tab tidak dipakai lagi, cukup tombol kembali ke halaman kartu.
    $cardHome = empty($cfg['route']) || in_array($module, ['Finance', 'Insurance', 'Satusehat', 'HrPayroll', 'Procurement'], true);
@endphp
@if($cardHome)
    @if(url()->current() !== $home)<div class="mb-4"><a href="{{ $home }}" class="btn btn-ghost btn-sm -ml-2">← Kembali ke {{ $cfg['label'] ?? $module }}</a></div>@endif
@elseif($items->count() > 1)<x-page-tabs :items="$items->all()" />@endif

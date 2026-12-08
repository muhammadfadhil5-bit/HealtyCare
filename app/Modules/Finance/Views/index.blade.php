@extends('layouts.app')
@section('title', 'Keuangan')
@section('content')
@php $rp = fn ($v) => ((float) $v < 0 ? '−' : '').'Rp'.number_format(abs((float) $v), 0, ',', '.'); $isFinance = auth()->user()->role !== 'owner' && auth()->user()->can('finance.manage'); $isOwner = auth()->user()->role === 'owner'; @endphp
<x-page-header title="Keuangan & Akuntansi" subtitle="Pilih halaman yang ingin dikelola." />
@if($errors->any())<div class="alert alert-error mb-4 text-sm">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
@foreach($stale as $o)<div class="alert alert-warning mb-3 text-sm">Data {{ $o->name }} mungkin belum lengkap.</div>@endforeach
@php
    $cards = [
        ['Daftar akun', 'Pos pencatatan keuangan (COA)', 'finance.accounts'],
        ['Jurnal', 'Kas '.$rp($cash).' · Bank '.$rp($bank), 'finance.journals'],
        ['Setoran kasir', $depWaiting.' setoran menunggu', 'finance.deposits'],
        ['Rekonsiliasi bank', 'Cocokkan mutasi bank', 'finance.bank'],
        ['Piutang', $rp($recOpen).' belum dibayar · lewat tempo '.$rp($recOverdue), 'finance.receivables'],
        ['Hutang', $rp($payDue).' jatuh tempo 7 hari', 'finance.payables'],
        ['Rekap fee nakes', 'Sahkan fee sebelum payroll', 'finance.fees'],
        ['Laporan', 'Laba rugi, neraca, arus kas', 'finance.reports'],
        ['Pajak', 'Rekap PPN & PPh 21', 'finance.tax'],
        ['Tutup buku', 'Kunci bulan yang sudah selesai', 'finance.closing'],
        ['Persetujuan', $approvals.' menunggu Owner', 'finance.approvals'],
    ];
    // Spec Purchasing §9: Finance menyetujui PO ≥ batas dan harga di luar kontrak.
    if (auth()->user()->can('procurement.approve.finance') && \Illuminate\Support\Facades\Route::has('procurement.po.index')) {
        $cards[] = ['Persetujuan PO', \Illuminate\Support\Facades\DB::table('e_purchase_orders')->where('status', 'pending_finance')->count().' PO menunggu Finance', ['procurement.po.index', ['status' => 'pending_finance']]];
    }
    // Spec HR §8: Finance menyetujui & membayar gaji, serta menyetujui aturan PPh 21 dan BPJS.
    if (auth()->user()->can('hr.payroll.approve') && \Illuminate\Support\Facades\Route::has('payroll.finance')) {
        $cards[] = ['Gaji', \Illuminate\Support\Facades\DB::table('e_payslips')->where('status', 'menunggu')->count().' slip menunggu persetujuan · '.\Illuminate\Support\Facades\DB::table('e_payslips')->where('status', 'disetujui')->count().' siap dibayar', 'payroll.finance'];
        $cards[] = ['Aturan PPh 21 & BPJS', \Illuminate\Support\Facades\DB::table('hr_rules')->where('status', 'pending')->count().' usulan SDM menunggu', 'payroll.rules'];
    }
    // Spec Gudang Pusat: Finance menyetujui selisih opname pusat dan penyesuaian stok.
    if (auth()->user()->can('warehouse.adjust.approve') && \Illuminate\Support\Facades\Route::has('warehouse.adjustments')) {
        $cards[] = ['Penyesuaian & opname gudang', \Illuminate\Support\Facades\DB::table('stock_adjustments')->where('status', 'pending')->count().' penyesuaian · '.\Illuminate\Support\Facades\DB::table('warehouse_opnames')->where('status', 'pending')->count().' opname menunggu', 'warehouse.adjustments'];
    }
    // Spec Integrasi: rekap fee, harga paket, aset GA, rekonsiliasi.
    $u = auth()->user();
    if ($u->can('reconcile.view')) { $cards[] = ['Rekonsiliasi', \App\Core\Integration\IntegrationService::unexplained(now()->subMonth()->format('Y-m')).' selisih tanpa keterangan bulan lalu', 'finance.reconcile']; }
    if ($u->can('packages.approve')) { $cards[] = ['Harga paket', \Illuminate\Support\Facades\DB::table('e_packages')->where('approval_status', 'pending')->count().' paket menunggu Finance', 'finance.packages']; }
    if ($u->can('assets.confirm')) { $cards[] = ['Aset dari GA', \Illuminate\Support\Facades\DB::table('e_ga_assets')->where('asset_status', 'proposed')->count().' usulan aset tetap', 'finance.assets']; }
    foreach (\App\Core\Entities\EntityRegistry::forModule('Finance') as $k => $e) {
        if (! ($e['hidden'] ?? false) && in_array($e['mode'] ?? 'both', ['both', config('erp.mode')], true)) {
            $cards[] = [$e['label'], \Illuminate\Support\Facades\DB::table('e_'.$k)->count().' data · '.count($e['fields']).' kolom', ['entity.index', $k]];
        }
    }
@endphp
<div class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3">
    @foreach($cards as [$label, $hint, $r])
        <a href="{{ is_array($r) ? route($r[0], $r[1]) : route($r) }}" class="group flex items-center gap-3 rounded-xl bg-base-100 p-4 shadow transition hover:shadow-md hover:ring-2 hover:ring-primary/40">
            <div class="grid size-10 shrink-0 place-items-center rounded-lg bg-primary/10 text-primary"><x-menu-icon name="landmark" /></div>
            <div class="min-w-0 flex-1"><div class="font-medium">{{ $label }}</div><div class="truncate text-xs text-base-content/65">{{ $hint }}</div></div>
            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="size-4 text-base-content/40 group-hover:text-primary"><path d="m9 6 6 6-6 6"/></svg></a>
    @endforeach
</div>
@if($isFinance)
<div class="mt-4 grid grid-cols-1 gap-3 text-sm lg:grid-cols-2">
    <form method="POST" action="{{ route('finance.auto') }}" class="card bg-base-100 shadow-sm"><div class="card-body gap-2 p-4">@csrf<div class="font-semibold">Jurnal otomatis</div><p class="text-base-content/70">Transaksi outlet dijurnal langsung saat tersinkron. Tombol ini hanya untuk mengulang; transaksi yang sudah dijurnal tidak dijurnal dua kali.</p><div><button class="btn btn-sm btn-primary">Jalankan ulang</button></div></div></form>
    <form method="POST" action="{{ route('finance.depreciate') }}" class="card bg-base-100 shadow-sm"><div class="card-body gap-2 p-4">@csrf<div class="font-semibold">Penyusutan aset tetap</div><p class="text-base-content/70">Membagi harga aset ke beban bulanan selama umur pakainya.</p><div class="flex gap-2"><input name="period" value="{{ now()->subMonth()->format('Y-m') }}" class="input input-bordered input-sm w-32" aria-label="Periode"><button class="btn btn-sm">Susutkan</button></div></div></form>
</div>
@endif
@endsection

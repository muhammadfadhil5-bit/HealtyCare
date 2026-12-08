@extends('layouts.app')
@section('title', 'Dashboard Owner')
@section('content')
<x-sync-warning />
<x-handoff-alert />
@php
    $rp = fn ($n) => 'Rp'.number_format((float) $n, 0, ',', '.');
    $num = fn ($n) => number_format((float) $n, 0, ',', '.');
    $keep = array_filter($q ?? []);
    $range = isset($from) ? ['dari' => $from->toDateString(), 'sampai' => $to->toDateString()] + ($outletId ? ['outlet' => $outletId] : []) : [];
    $cmpClass = fn ($c) => ($c['dir'] ?? null) === 1 ? 'text-success' : (($c['dir'] ?? null) === -1 ? 'text-error' : 'text-base-content/60');
    $failMsg = 'Bagian ini gagal dimuat. Muat ulang halaman.';
@endphp
<x-page-header title="Dashboard Owner" :subtitle="isset($label) ? $label.' · '.($outletId ? $allOutlets->firstWhere('id', $outletId)?->name : 'Semua outlet').' · dihitung dari data yang sudah tersinkron' : null" />
<x-data-completeness />

{{-- A. Filter --}}
<form method="GET" action="{{ route('dashboard') }}" class="mb-4 flex flex-col gap-3 rounded-xl bg-base-100 p-4 shadow sm:flex-row sm:flex-wrap sm:items-end" data-owner-filter>
    <label class="form-control"><span class="label-text">Periode</span>
        <select name="periode" class="select select-bordered min-h-11 w-full sm:w-44" onchange="document.querySelector('[data-custom-range]').hidden = this.value !== 'bebas'">
            @foreach(['hari' => 'Hari ini', 'minggu' => 'Minggu ini', 'bulan' => 'Bulan ini', 'bebas' => 'Tanggal bebas'] as $k => $l)<option value="{{ $k }}" @selected($periode === $k)>{{ $l }}</option>@endforeach
        </select></label>
    <div class="flex flex-col gap-3 sm:flex-row" data-custom-range @if($periode !== 'bebas') hidden @endif>
        <label class="form-control"><span class="label-text">Dari</span><input type="date" name="dari" value="{{ $q['dari'] ?? '' }}" class="input input-bordered min-h-11"></label>
        <label class="form-control"><span class="label-text">Sampai</span><input type="date" name="sampai" value="{{ $q['sampai'] ?? '' }}" class="input input-bordered min-h-11"></label>
    </div>
    <label class="form-control"><span class="label-text">Outlet</span>
        <select name="outlet" class="select select-bordered min-h-11 w-full sm:w-56"><option value="">Semua outlet</option>@foreach($allOutlets as $o)<option value="{{ $o->id }}" @selected($outletId === $o->id)>{{ $o->name }}</option>@endforeach</select></label>
    <button class="btn btn-primary min-h-11">Tampilkan</button>
    <div class="flex gap-2 sm:ml-auto">
        <a class="btn btn-outline min-h-11 flex-1" target="_blank" href="{{ route('dashboard.owner.export', ['pdf'] + $keep) }}">Ekspor PDF</a>
        <a class="btn btn-outline min-h-11 flex-1" href="{{ route('dashboard.owner.export', ['excel'] + $keep) }}">Ekspor Excel</a>
    </div>
</form>

@if(isset($error))
    <div class="alert alert-error" role="alert">{{ $error }}</div>
@else

{{-- B. Perlu perhatian --}}
<section class="mb-4 rounded-xl bg-base-100 p-4 shadow" data-owner-alerts>
    <h2 class="mb-2 font-semibold">Perlu perhatian</h2>
    @if(isset($failed['b']))<p class="text-sm text-error">{{ $failMsg }}</p>
    @elseif(empty($alerts))<p class="text-sm text-base-content/70">Tidak ada yang perlu perhatian.</p>
    @else<ul class="divide-y divide-base-200 text-sm">@foreach($alerts as $a)<li><a href="{{ $a['url'] }}" class="flex min-h-11 items-center gap-2 py-2 hover:text-primary" data-alert="{{ $a['type'] }}"><span class="size-2 shrink-0 rounded-full {{ $a['type'] === 'cash' ? 'bg-error' : 'bg-warning' }}"></span><span class="flex-1">{{ $a['text'] }}</span><span aria-hidden="true">›</span></a></li>@endforeach</ul>@endif
</section>

@foreach($stale as $n)<div class="alert alert-warning mb-2 text-sm" role="status">Angka {{ $n }} mungkin belum lengkap.</div>@endforeach
@if($empty)<div class="mb-2 text-sm text-base-content/70">Belum ada data untuk periode ini.</div>@endif

{{-- C. Angka utama --}}
<section class="mb-4 grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-5" data-owner-kpi>
    @if(isset($failed['c']))<div class="rounded-xl bg-base-100 p-4 text-sm text-error shadow sm:col-span-2 xl:col-span-5">{{ $failMsg }}</div>@else
    @php
        $cards = [['key' => 'revenue', 'label' => 'Omzet (total tagihan)', 'hint' => 'Semua tagihan, termasuk yang belum dibayar penjamin', 'value' => $rp($c['revenue']['value']), 'url' => route('bi.index', $range)]];
        if ($finance) {
            $cards[] = ['key' => 'profit', 'label' => 'Laba (dari laporan keuangan)', 'hint' => 'Pendapatan dikurangi biaya, dari jurnal keuangan',
                'value' => $c['profit']['value'] === null ? null : $rp($c['profit']['value']), 'url' => route('finance.reports', ['from' => $from->toDateString(), 'to' => $to->toDateString()])];
        }
    @endphp
    @foreach($cards as $card)
        <a href="{{ $card['url'] }}" class="rounded-xl bg-base-100 p-4 shadow transition hover:shadow-md" data-kpi="{{ $card['key'] }}">
            <div class="text-sm font-medium text-base-content/70">{{ $card['label'] }}</div>
            <div class="text-xs text-base-content/55">{{ $card['hint'] }}</div>
            @if($card['value'] === null)<div class="mt-2 text-sm text-base-content/70">Laba per outlet belum tersedia</div>
            @else<div class="mt-2 text-2xl font-semibold tabular-nums">{{ $card['value'] }}</div><div class="text-xs {{ $cmpClass($c[$card['key']]['cmp']) }}">{{ $c[$card['key']]['cmp']['text'] }}</div>@endif
        </a>
    @endforeach
    @if($finance)
        <a href="{{ route('bi.index', $range) }}" class="rounded-xl bg-base-100 p-4 shadow transition hover:shadow-md" data-kpi="cash">
            <div class="text-sm font-medium text-base-content/70">Uang masuk</div>
            <div class="mt-1 text-2xl font-semibold tabular-nums">{{ $rp($c['collected']['value']) }}</div><div class="text-xs {{ $cmpClass($c['collected']['cmp']) }}">{{ $c['collected']['cmp']['text'] }}</div>
            <div class="mt-2 border-t border-base-200 pt-2 text-sm text-base-content/70">Belum dibayar penjamin</div>
            <div class="font-semibold tabular-nums">{{ $rp($c['unpaid']['value']) }}</div>
        </a>
    @endif
    <a href="{{ route('bi.index', $range) }}" class="rounded-xl bg-base-100 p-4 shadow transition hover:shadow-md" data-kpi="visits">
        <div class="text-sm font-medium text-base-content/70">Kunjungan</div><div class="text-xs text-base-content/55">Klinik saja</div>
        <div class="mt-2 text-2xl font-semibold tabular-nums">{{ $num($c['visits']['value']) }}</div>
        <div class="text-xs text-base-content/70">baru {{ $num($c['visits']['new']) }} · lama {{ $num($c['visits']['old']) }}</div>
        <div class="text-xs {{ $cmpClass($c['visits']['cmp']) }}">{{ $c['visits']['cmp']['text'] }}</div>
    </a>
    <a href="{{ route('bi.index', $range) }}" class="rounded-xl bg-base-100 p-4 shadow transition hover:shadow-md" data-kpi="avg">
        <div class="text-sm font-medium text-base-content/70">Rata-rata per kunjungan</div><div class="text-xs text-base-content/55">Omzet klinik ÷ kunjungan klinik</div>
        <div class="mt-2 text-2xl font-semibold tabular-nums">{{ $rp($c['avg']['value']) }}</div>
        <div class="text-xs {{ $cmpClass($c['avg']['cmp']) }}">{{ $c['avg']['cmp']['text'] }}</div>
    </a>
    @endif
</section>

{{-- D. Per outlet --}}
<section class="mb-4 rounded-xl bg-base-100 shadow" data-owner-outlets>
    <h2 class="px-4 pt-4 font-semibold">Per outlet</h2>
    @if(isset($failed['d']))<p class="p-4 text-sm text-error">{{ $failMsg }}</p>@else
    <div class="overflow-x-auto"><table class="table text-sm">
        <thead><tr><th class="sticky left-0 z-10 bg-base-100">Outlet</th><th class="text-right">Omzet</th><th class="text-right">Kunjungan / transaksi</th><th>Dibanding periode lalu</th><th>Data terakhir</th></tr></thead>
        <tbody>
        @foreach($rows as $r)
            <tr class="cursor-pointer hover:bg-base-200/60" onclick="location.href='{{ route('dashboard', array_merge($keep, ['outlet' => $r['id']])) }}'">
                <td class="sticky left-0 z-10 bg-base-100 font-medium"><a href="{{ route('dashboard', array_merge($keep, ['outlet' => $r['id']])) }}" class="hover:text-primary">{{ $r['name'] }}</a>@if($r['apotek'])<div class="text-xs text-base-content/60">Apotek</div>@endif</td>
                <td class="text-right tabular-nums">{{ $rp($r['revenue']) }}</td>
                <td class="text-right tabular-nums">{{ $num($r['count']) }} <span class="text-xs text-base-content/60">{{ $r['apotek'] ? 'transaksi' : 'kunjungan' }}</span></td>
                <td class="{{ $cmpClass($r['cmp']) }} whitespace-nowrap">{{ $r['cmp']['text'] }}</td>
                <td class="whitespace-nowrap {{ $r['last']['stale'] ? 'text-warning font-medium' : '' }}">{{ $r['last']['text'] }}</td>
            </tr>
        @endforeach
        </tbody>
        @if(count($rows) > 1)<tfoot><tr class="font-semibold"><td class="sticky left-0 z-10 bg-base-100">Total</td><td class="text-right tabular-nums">{{ $rp(collect($rows)->sum('revenue')) }}</td><td class="text-right tabular-nums">{{ $num(collect($rows)->where('apotek', false)->sum('count')) }} <span class="text-xs font-normal text-base-content/60">kunjungan klinik</span></td><td></td><td></td></tr></tfoot>@endif
    </table></div>@endif
</section>

{{-- E. Sekilas rincian --}}
<section class="grid grid-cols-1 gap-3 sm:grid-cols-2 {{ $finance ? 'xl:grid-cols-4' : 'xl:grid-cols-3' }}" data-owner-detail>
    @if(isset($failed['e']))<div class="rounded-xl bg-base-100 p-4 text-sm text-error shadow">{{ $failMsg }}</div>@else
    <div class="rounded-xl bg-base-100 p-4 shadow"><h2 class="mb-2 font-semibold">Penjamin</h2>
        <ul class="space-y-1 text-sm">@foreach($payers as $p)<li class="flex justify-between gap-2"><span>{{ $p['label'] }}</span><span class="tabular-nums">{{ $num($p['count']) }} <span class="text-base-content/60">({{ $p['pct'] }}%)</span></span></li>@endforeach</ul>
        <a class="link link-primary mt-2 inline-block text-xs" href="{{ route('bi.index', $range) }}">Lihat semua</a></div>
    <div class="rounded-xl bg-base-100 p-4 shadow"><h2 class="mb-2 font-semibold">Layanan teratas</h2>
        <ol class="space-y-1 text-sm">@forelse($services as $s)<li class="flex justify-between gap-2"><span class="truncate">{{ $s['label'] }}</span><span class="tabular-nums">{{ $rp($s['value']) }}</span></li>@empty<li class="text-base-content/60">Belum ada data.</li>@endforelse</ol>
        <a class="link link-primary mt-2 inline-block text-xs" href="{{ route('bi.index', $range) }}">Lihat semua</a></div>
    <div class="rounded-xl bg-base-100 p-4 shadow"><h2 class="mb-2 font-semibold">Obat terlaris</h2>
        <ol class="space-y-1 text-sm">@forelse($drugs as $d)<li class="flex justify-between gap-2"><span class="truncate">{{ $d['label'] }}</span><span class="tabular-nums">{{ $num($d['value']) }}</span></li>@empty<li class="text-base-content/60">Belum ada data.</li>@endforelse</ol>
        <a class="link link-primary mt-2 inline-block text-xs" href="{{ route('bi.index', $range) }}">Lihat semua</a></div>
    @if($finance)
    <div class="rounded-xl bg-base-100 p-4 shadow" data-owner-fee><h2 class="mb-2 font-semibold">Fee dokter</h2>
        <div class="text-2xl font-semibold tabular-nums">{{ $rp($fees['total']) }}</div><div class="text-xs text-base-content/70">{{ str_replace('.', ',', (string) $fees['pct']) }}% dari omzet klinik</div>
        <a class="link link-primary mt-2 inline-block text-xs" href="{{ route('finance.fees') }}">Lihat semua</a></div>
    @endif
    @endif
</section>
@endif
@endsection

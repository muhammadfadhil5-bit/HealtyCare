@extends('layouts.app')
@section('title', 'Pajak')
@section('content')
@php $rp = fn ($v) => ((float) $v < 0 ? '−' : '').'Rp'.number_format(abs((float) $v), 0, ',', '.'); $isFinance = auth()->user()->role !== 'owner' && auth()->user()->can('finance.manage'); $isOwner = auth()->user()->role === 'owner'; @endphp
<x-page-header title="Pajak" subtitle="Rekap bahan pajak untuk konsultan. Sistem tidak menghitung pajak terutang dan tidak melapor.">
    <form class="flex gap-2"><input name="tahun" value="{{ $year }}" class="input input-bordered input-sm w-24" aria-label="Tahun"><button class="btn btn-sm">Tampilkan</button></form>
    @if($isFinance)<a href="{{ route('finance.tax.export', ['tahun' => $year]) }}" class="btn btn-primary btn-sm">Ekspor</a>@endif
</x-page-header>
@include('finance::_tabs')
<div class="grid grid-cols-1 gap-4 lg:grid-cols-2 text-sm">
<div class="card bg-base-100 shadow-sm"><div class="card-body p-4"><div class="font-semibold">PPN apotek <span class="font-normal text-base-content/60">(dasar pengenaan: penjualan apotek)</span></div>
    <table class="table table-sm"><thead><tr><th>Bulan</th><th class="text-right">Penjualan</th></tr></thead><tbody>@forelse($ppn as $m => $v)<tr><td>{{ \Illuminate\Support\Carbon::parse($m.'-01')->translatedFormat('F Y') }}</td><td class="text-right">{{ $rp($v) }}</td></tr>@empty<tr><td colspan="2" class="text-base-content/60">Belum ada penjualan.</td></tr>@endforelse</tbody></table></div></div>
<div class="card bg-base-100 shadow-sm"><div class="card-body p-4"><div class="font-semibold">PPh 21 <span class="font-normal text-base-content/60">(dari slip gaji, perkiraan)</span></div>
    <table class="table table-sm"><thead><tr><th>Periode</th><th>Pegawai</th><th class="text-right">Bruto</th><th class="text-right">PPh 21</th></tr></thead><tbody>@forelse($pph21 as $p)<tr><td>{{ $p['period'] }}</td><td>{{ $p['employee'] }}</td><td class="text-right">{{ $rp($p['gross']) }}</td><td class="text-right">{{ $rp($p['pph21']) }}</td></tr>@empty<tr><td colspan="4" class="text-base-content/60">Belum ada slip gaji.</td></tr>@endforelse</tbody></table></div></div>
<div class="card bg-base-100 shadow-sm lg:col-span-2"><div class="card-body p-4"><div class="font-semibold">PPh 23 / 25</div><p class="text-base-content/70">Sumber rekap belum ditentukan (PT-8).</p></div></div>
</div>
@endsection

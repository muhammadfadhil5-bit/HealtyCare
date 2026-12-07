@extends('layouts.app')
@section('title', 'Laporan Keuangan')
@section('content')
@php $rp = fn ($v) => ((float) $v < 0 ? '−' : '').'Rp'.number_format(abs((float) $v), 0, ',', '.'); $isFinance = auth()->user()->role !== 'owner' && auth()->user()->can('finance.manage'); $isOwner = auth()->user()->role === 'owner'; @endphp
<x-page-header title="Laporan keuangan" subtitle="Dasar kas: pendapatan dihitung dari uang yang sudah dibayar, sehingga berbeda dengan omzet (total tagihan) di Dashboard Owner." />
@include('finance::_tabs')
<form class="card bg-base-100 shadow-sm mb-4"><div class="card-body grid grid-cols-2 gap-2 p-4 text-sm md:grid-cols-4 md:items-end">
    <label class="form-control"><span class="label-text">Dari</span><input type="date" name="from" value="{{ $from }}" class="input input-bordered input-sm"></label>
    <label class="form-control"><span class="label-text">Sampai</span><input type="date" name="to" value="{{ $to }}" class="input input-bordered input-sm"></label>
    <label class="form-control"><span class="label-text">Outlet</span><select name="outlet" class="select select-bordered select-sm"><option value="">Gabungan</option>@foreach($outlets as $o)<option value="{{ $o->id }}" @selected($outlet === $o->id)>{{ $o->name }}</option>@endforeach<option value="pusat" @selected($outlet === 'pusat')>Pusat</option></select></label>
    <button class="btn btn-primary btn-sm">Tampilkan</button></div></form>

<div class="grid grid-cols-1 gap-4 text-sm lg:grid-cols-3">
    <div class="card bg-base-100 shadow-sm"><div class="card-body gap-1 p-4"><div class="font-semibold">Laba rugi</div>
        <div class="flex justify-between"><span>Pendapatan</span><span>{{ $rp($r['revenue']) }}</span></div><div class="flex justify-between"><span>Beban</span><span>{{ $rp($r['expense']) }}</span></div>
        <div class="flex justify-between border-t border-base-200 pt-1 font-semibold"><span>Laba bersih</span><span>{{ $rp($r['net_income']) }}</span></div></div></div>
    <div class="card bg-base-100 shadow-sm"><div class="card-body gap-1 p-4"><div class="font-semibold">Neraca <span class="font-normal text-base-content/60">(harta, utang, modal)</span></div>
        <div class="flex justify-between"><span>Aset</span><span>{{ $rp($r['assets']) }}</span></div><div class="flex justify-between"><span>Kewajiban</span><span>{{ $rp($r['liabilities']) }}</span></div>
        <div class="flex justify-between"><span>Ekuitas</span><span>{{ $rp($r['equity']) }}</span></div><div class="flex justify-between"><span>Laba berjalan</span><span>{{ $rp($r['net_income']) }}</span></div></div></div>
    <div class="card bg-base-100 shadow-sm" data-cash-flow><div class="card-body gap-1 p-4"><div class="font-semibold">Arus kas <span class="font-normal text-base-content/60">(Kas + Bank)</span></div>
        <div class="flex justify-between"><span>Saldo awal</span><span>{{ $rp($cash['opening']) }}</span></div>
        <div class="flex justify-between"><span>Uang masuk</span><span>{{ $rp($cash['in_total']) }}</span></div>
        @foreach($cash['in'] as $c)<div class="flex justify-between pl-3 text-xs text-base-content/70"><span>{{ $c['name'] }}</span><span>{{ $rp($c['amount']) }}</span></div>@endforeach
        <div class="flex justify-between"><span>Uang keluar</span><span>{{ $rp(-$cash['out_total']) }}</span></div>
        @foreach($cash['out'] as $c)<div class="flex justify-between pl-3 text-xs text-base-content/70"><span>{{ $c['name'] }}</span><span>{{ $rp(-$c['amount']) }}</span></div>@endforeach
        <div class="flex justify-between border-t border-base-200 pt-1 font-semibold"><span>Saldo akhir</span><span>{{ $rp($cash['closing']) }}</span></div></div></div>
</div>

<div class="card bg-base-100 shadow-sm mt-4 overflow-x-auto" data-profit-by-outlet><div class="p-4 pb-0 font-semibold">Laba rugi per outlet</div><table class="table table-sm">
    <thead><tr><th></th>@foreach($byOutlet as $c)<th class="text-right {{ $c['label'] === 'Gabungan' ? 'font-bold' : '' }}">{{ $c['label'] }}</th>@endforeach</tr></thead>
    <tbody>
        <tr><td>Pendapatan</td>@foreach($byOutlet as $c)<td class="text-right">{{ $rp($c['revenue']) }}</td>@endforeach</tr>
        <tr><td>Beban</td>@foreach($byOutlet as $c)<td class="text-right">{{ $rp($c['expense']) }}</td>@endforeach</tr>
        <tr class="font-semibold"><td>Laba</td>@foreach($byOutlet as $c)<td class="text-right">{{ $rp($c['net_income']) }}</td>@endforeach</tr>
    </tbody></table><p class="px-4 pb-4 text-xs text-base-content/60">Pusat = biaya tanpa outlet (mis. gaji kantor pusat), tidak dibagi ke outlet.</p></div>

<div class="card bg-base-100 shadow-sm mt-4 overflow-x-auto"><div class="p-4 pb-0 font-semibold">Neraca saldo</div><table class="table table-sm">
    <thead><tr><th>Kode</th><th>Akun</th><th class="text-right">Debit</th><th class="text-right">Kredit</th><th class="text-right">Saldo</th></tr></thead>
    <tbody>@foreach($r['rows'] as $row)<tr><td>{{ $row['code'] }}</td><td>{{ $row['name'] }}</td><td class="text-right">{{ $rp($row['debit']) }}</td><td class="text-right">{{ $rp($row['credit']) }}</td><td class="text-right">{{ $rp($row['balance']) }}</td></tr>@endforeach
    <tr class="font-semibold"><td colspan="2">Total</td><td class="text-right">{{ $rp($r['debit_total']) }}</td><td class="text-right">{{ $rp($r['credit_total']) }}</td><td></td></tr></tbody></table></div>
@endsection

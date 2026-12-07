@extends('layouts.app')
@section('title', 'Rekonsiliasi Bank')
@section('content')
@php $rp = fn ($v) => ((float) $v < 0 ? '−' : '').'Rp'.number_format(abs((float) $v), 0, ',', '.'); $isFinance = auth()->user()->role !== 'owner' && auth()->user()->can('finance.manage'); $isOwner = auth()->user()->role === 'owner'; @endphp
@php $st = ['matched' => ['Cocok', 'badge-success'], 'unmatched' => ['Belum cocok', 'badge-warning'], 'follow_up' => ['Perlu ditindaklanjuti', 'badge-error']]; @endphp
<x-page-header title="Rekonsiliasi bank" subtitle="Mencocokkan mutasi rekening bank dengan catatan Bank di sistem. Cocok otomatis bila nominal sama dan tanggal selisih paling lama {{ config('erp.finance.match_days') }} hari." />
@include('finance::_tabs')
@if($isFinance)
<form method="POST" action="{{ route('finance.bank.upload') }}" enctype="multipart/form-data" class="card bg-base-100 shadow-sm mb-4"><div class="card-body p-4 text-sm">@csrf
    <div class="font-semibold">Unggah Mutasi</div>
    <p class="text-base-content/70">File CSV (Excel bisa disimpan sebagai CSV) dengan kolom: tanggal; keterangan; nominal. Nominal positif = uang masuk, negatif = uang keluar.</p>
    <div class="flex flex-wrap items-end gap-2">
        <label class="form-control"><span class="label-text">Rekening</span><select name="bank_account" class="select select-bordered select-sm">@forelse($banks as $b)<option>{{ $b->name }}{{ $b->account_no ? ' · '.$b->account_no : '' }}</option>@empty<option>Rekening utama</option>@endforelse</select></label>
        <input type="file" name="file" accept=".csv,.txt" class="file-input file-input-bordered file-input-sm" required aria-label="File mutasi">
        <button class="btn btn-sm btn-primary">Unggah Mutasi</button>
    </div></div></form>
@endif
<div class="card bg-base-100 shadow-sm overflow-x-auto"><table class="table table-sm">
    <thead><tr><th>Tanggal</th><th>Keterangan</th><th class="text-right">Nominal</th><th>Status</th><th>Pasangan di sistem</th></tr></thead>
    <tbody>@forelse($lines as $l)<tr>
        <td class="whitespace-nowrap">{{ \Illuminate\Support\Carbon::parse($l->date)->format('d/m/Y') }}</td><td>{{ $l->description }}<div class="text-xs text-base-content/60">{{ $l->bank_account }}</div></td>
        <td class="text-right whitespace-nowrap">{{ $rp($l->amount) }}</td><td><span class="badge badge-sm {{ $st[$l->status][1] }}">{{ $st[$l->status][0] }}</span></td>
        <td>@if($l->journal_id && isset($journals[$l->journal_id])){{ $journals[$l->journal_id]->journal_no }} · {{ $journals[$l->journal_id]->description }}
            @elseif($l->status === 'follow_up'){{ $l->note }}
            @elseif($isFinance)<form method="POST" action="{{ route('finance.bank.match', $l->id) }}" class="flex flex-wrap gap-1">@csrf
                <select name="journal_id" class="select select-bordered select-sm max-w-64"><option value="">— Tandai perlu ditindaklanjuti —</option>@foreach($cands[$l->id] ?? [] as $c)<option value="{{ $c->id }}">{{ \Illuminate\Support\Carbon::parse($c->date)->format('d/m') }} · {{ $rp($c->amount) }} · {{ \Illuminate\Support\Str::limit($c->description, 30) }}</option>@endforeach</select>
                <input name="note" placeholder="Keterangan" class="input input-bordered input-sm w-32"><button class="btn btn-sm">Cocokkan</button></form>@endif</td></tr>
    @empty<tr><td colspan="5" class="text-center text-base-content/60">Belum ada mutasi diunggah.</td></tr>@endforelse</tbody>
</table></div>
@endsection

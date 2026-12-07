@extends('layouts.app')
@section('title', 'Jurnal')
@section('content')
@php $rp = fn ($v) => ((float) $v < 0 ? '−' : '').'Rp'.number_format(abs((float) $v), 0, ',', '.'); $isFinance = auth()->user()->role !== 'owner' && auth()->user()->can('finance.manage'); $isOwner = auth()->user()->role === 'owner'; @endphp
@php $status = ['posted' => ['Diposting', 'badge-success'], 'pending' => ['Menunggu persetujuan', 'badge-warning'], 'rejected' => ['Ditolak', 'badge-error']]; @endphp
<x-page-header title="Jurnal" subtitle="Catatan setiap uang masuk dan keluar: akun yang bertambah (debit) dan berkurang (kredit). Jurnal yang sudah diposting tidak bisa diubah atau dihapus.">
    @if($isFinance)<button class="btn btn-primary btn-sm" onclick="jm.showModal()">Jurnal Manual</button>@endif
</x-page-header>
@include('finance::_tabs')
<form class="card bg-base-100 shadow-sm mb-4"><div class="card-body grid grid-cols-2 gap-2 p-4 text-sm md:grid-cols-6 md:items-end">
    <label class="form-control"><span class="label-text">Dari</span><input type="date" name="from" value="{{ $from }}" class="input input-bordered input-sm"></label>
    <label class="form-control"><span class="label-text">Sampai</span><input type="date" name="to" value="{{ $to }}" class="input input-bordered input-sm"></label>
    <label class="form-control"><span class="label-text">Outlet</span><select name="outlet" class="select select-bordered select-sm"><option value="">Semua</option><option value="pusat" @selected(request('outlet') === 'pusat')>Pusat</option>@foreach($outlets as $o)<option value="{{ $o->id }}" @selected(request('outlet') === $o->id)>{{ $o->name }}</option>@endforeach</select></label>
    <label class="form-control"><span class="label-text">Akun</span><select name="account" class="select select-bordered select-sm"><option value="">Semua</option>@foreach($accounts as $a)<option value="{{ $a->id }}" @selected(request('account') === $a->id)>{{ $a->code }} {{ $a->name }}</option>@endforeach</select></label>
    <label class="form-control"><span class="label-text">Sumber</span><select name="source" class="select select-bordered select-sm"><option value="">Semua</option><option value="auto" @selected(request('source') === 'auto')>Otomatis</option><option value="manual" @selected(request('source') === 'manual')>Manual</option></select></label>
    <button class="btn btn-sm btn-primary">Tampilkan</button>
</div></form>
<div class="card bg-base-100 shadow-sm overflow-x-auto"><table class="table table-sm">
    <thead><tr><th>Tanggal</th><th>No.</th><th>Keterangan</th><th>Outlet</th><th>Debit</th><th>Kredit</th><th class="text-right">Nominal</th><th>Status</th></tr></thead>
    <tbody>@forelse($rows as $j)<tr>
        <td class="whitespace-nowrap">{{ \Illuminate\Support\Carbon::parse($j->date)->format('d/m/Y') }}</td><td class="font-mono text-xs">{{ \Illuminate\Support\Str::limit($j->journal_no, 22) }}</td>
        <td>{{ $j->description }}@if($j->reject_reason)<div class="text-xs text-error">Ditolak: {{ $j->reject_reason }}</div>@endif</td>
        <td>{{ $j->outlet_id ? ($outletNames[$j->outlet_id] ?? '—') : 'Pusat' }}</td>
        <td>{{ $codes[$j->debit_account_id] ?? '' }} {{ $names[$j->debit_account_id] ?? '' }}</td><td>{{ $codes[$j->credit_account_id] ?? '' }} {{ $names[$j->credit_account_id] ?? '' }}</td>
        <td class="text-right whitespace-nowrap">{{ $rp($j->amount) }}</td><td><span class="badge badge-sm {{ $status[$j->status ?? 'posted'][1] }}">{{ $status[$j->status ?? 'posted'][0] }}</span></td></tr>
    @empty<tr><td colspan="8" class="text-center text-base-content/60">Belum ada jurnal pada filter ini.</td></tr>@endforelse</tbody>
</table></div>
<div class="mt-3">{{ $rows->links() }}</div>
@if($isFinance)
<dialog id="jm" class="modal" @if($errors->hasAny(['date', 'debit_account_id', 'credit_account_id', 'amount', 'description'])) open @endif><form method="POST" action="{{ route('finance.journals.store') }}" class="modal-box space-y-3">@csrf
    <h3 class="text-lg font-semibold">Jurnal Manual</h3><p class="text-sm text-base-content/70">Masuk buku setelah disetujui Owner.</p>
    <div class="grid grid-cols-2 gap-3">
        <label class="form-control"><span class="label-text">Tanggal</span><input type="date" name="date" value="{{ old('date', today()->toDateString()) }}" class="input input-bordered" required></label>
        <label class="form-control"><span class="label-text">Outlet</span><select name="outlet_id" class="select select-bordered"><option value="">Pusat</option>@foreach($outlets as $o)<option value="{{ $o->id }}" @selected(old('outlet_id') === $o->id)>{{ $o->name }}</option>@endforeach</select></label>
        <label class="form-control"><span class="label-text">Akun debit (bertambah)</span><select name="debit_account_id" class="select select-bordered" required><option value="">Pilih</option>@foreach($accounts as $a)<option value="{{ $a->id }}" @selected(old('debit_account_id') === $a->id)>{{ $a->code }} {{ $a->name }}</option>@endforeach</select></label>
        <label class="form-control"><span class="label-text">Akun kredit (berkurang)</span><select name="credit_account_id" class="select select-bordered" required><option value="">Pilih</option>@foreach($accounts as $a)<option value="{{ $a->id }}" @selected(old('credit_account_id') === $a->id)>{{ $a->code }} {{ $a->name }}</option>@endforeach</select></label>
    </div>
    <label class="form-control"><span class="label-text">Nominal</span><input type="number" name="amount" step="1" value="{{ old('amount') }}" class="input input-bordered"></label>
    <label class="form-control"><span class="label-text">Keterangan</span><input name="description" value="{{ old('description') }}" class="input input-bordered"></label>
    <div class="modal-action"><button type="button" class="btn btn-ghost" onclick="jm.close()">Batal</button><button class="btn btn-primary">Simpan</button></div>
</form></dialog>
@endif
@endsection

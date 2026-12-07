@extends('layouts.app')
@section('title', 'Daftar Akun')
@section('content')
@php $rp = fn ($v) => ((float) $v < 0 ? '−' : '').'Rp'.number_format(abs((float) $v), 0, ',', '.'); $isFinance = auth()->user()->role !== 'owner' && auth()->user()->can('finance.manage'); $isOwner = auth()->user()->role === 'owner'; @endphp
<x-page-header title="Daftar akun" subtitle="Pos-pos pencatatan keuangan (COA). 17 akun bawaan dipakai jurnal otomatis; Finance bisa menambah akun.">
    @if($isFinance)<button class="btn btn-primary btn-sm" onclick="addAcc.showModal()">Tambah Akun</button>@endif
</x-page-header>
@include('finance::_tabs')
<div class="card bg-base-100 shadow-sm overflow-x-auto"><table class="table table-sm">
    <thead><tr><th>Kode</th><th>Nama</th><th>Jenis</th><th>Status</th></tr></thead>
    <tbody>@foreach($rows as $a)<tr><td class="font-mono">{{ $a->code }}</td><td>{{ $a->name }}</td><td>{{ $types[$a->type] ?? $a->type }}</td><td>{!! $a->is_active ? '<span class="badge badge-success badge-sm">Aktif</span>' : '<span class="badge badge-ghost badge-sm">Nonaktif</span>' !!}</td></tr>@endforeach</tbody>
</table></div>
@if($isFinance)
<dialog id="addAcc" class="modal"><form method="POST" action="{{ route('finance.accounts.store') }}" class="modal-box space-y-3">@csrf
    <h3 class="text-lg font-semibold">Tambah Akun</h3>
    <label class="form-control"><span class="label-text">Kode</span><input name="code" class="input input-bordered" required maxlength="10" placeholder="mis. 5930"></label>
    <label class="form-control"><span class="label-text">Nama akun</span><input name="name" class="input input-bordered" required></label>
    <label class="form-control"><span class="label-text">Jenis</span><select name="type" class="select select-bordered">@foreach($types as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></label>
    <div class="modal-action"><button type="button" class="btn btn-ghost" onclick="addAcc.close()">Batal</button><button class="btn btn-primary">Simpan</button></div>
</form></dialog>
@endif
@endsection

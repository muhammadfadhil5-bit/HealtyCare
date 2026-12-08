@extends('layouts.app')
@section('title', 'Persetujuan Harga Paket')
@section('content')
<x-page-header title="Persetujuan harga paket" subtitle="Paket dari Marketing aktif dan dikirim ke outlet setelah harganya disetujui Finance." />
@include('finance::_tabs')
@if(session('status'))<div class="alert alert-success mb-4 text-sm">{{ session('status') }}</div>@endif
@php $st = ['pending' => ['Menunggu Finance', 'badge-warning'], 'approved' => ['Disetujui', 'badge-success'], 'rejected' => ['Ditolak', 'badge-error']]; @endphp
<div class="card bg-base-100 shadow-sm"><div class="card-body p-4 text-sm">
@forelse($rows as $p)@php $s = $st[$p->approval_status ?? 'approved'] ?? [$p->approval_status, '']; @endphp
<div class="flex flex-wrap items-center gap-2 border-t border-base-200 py-2"><span class="flex-1">{{ $p->code }} · {{ $p->name }} · {{ $p->sessions }} sesi · <b>Rp{{ number_format((float) $p->price, 0, ',', '.') }}</b> <span class="badge badge-sm {{ $s[1] }}">{{ $s[0] }}</span>@if($p->reject_reason) · {{ $p->reject_reason }}@endif</span>
@if($p->approval_status === 'pending')<form method="POST" action="{{ route('finance.packages.decide', $p->id) }}" class="flex gap-1">@csrf<button name="decision" value="approve" class="btn btn-primary btn-xs">Setujui</button><input name="reason" placeholder="Alasan tolak" class="input input-bordered input-xs"><button name="decision" value="reject" class="btn btn-outline btn-xs">Tolak</button></form>@endif</div>
@empty<div class="text-base-content/60">Belum ada paket.</div>@endforelse</div></div>
@endsection

@extends('layouts.app')
@section('title', 'Persetujuan Keuangan')
@section('content')
@php $rp = fn ($v) => ((float) $v < 0 ? '−' : '').'Rp'.number_format(abs((float) $v), 0, ',', '.'); $isFinance = auth()->user()->role !== 'owner' && auth()->user()->can('finance.manage'); $isOwner = auth()->user()->role === 'owner'; @endphp
@php $types = ['journal' => 'Jurnal manual', 'deposit_diff' => 'Selisih setoran', 'write_off' => 'Hapus buku klaim', 'payable' => 'Bayar hutang', 'fee' => 'Bayar fee dokter', 'po' => 'Purchase Order']; @endphp
<x-page-header title="Persetujuan" subtitle="Pengajuan Finance yang perlu keputusan Owner. Setelah disetujui, jurnalnya langsung masuk buku." />
@include('finance::_tabs')
<div class="card bg-base-100 shadow-sm overflow-x-auto mb-4"><table class="table table-sm">
    <thead><tr><th>Jenis</th><th>Pengajuan</th><th class="text-right">Nominal</th><th>Diajukan</th><th></th></tr></thead>
    <tbody>@forelse($pending as $a)<tr>
        <td><span class="badge badge-sm badge-outline">{{ $types[$a->type] ?? $a->type }}</span></td><td>{{ $a->title }}</td><td class="text-right">{{ $rp($a->amount) }}</td>
        <td class="text-xs">{{ $users[$a->requested_by] ?? '—' }}<div class="text-base-content/60">{{ \Illuminate\Support\Carbon::parse($a->created_at)->format('d/m H.i') }}</div></td>
        <td>@if($isOwner)<form method="POST" action="{{ route('finance.approvals.decide', $a->id) }}" class="flex flex-wrap gap-1">@csrf
            <button name="decision" value="approve" class="btn btn-sm btn-primary min-h-11 sm:min-h-0">Setujui</button>
            <input name="reason" placeholder="Alasan tolak" class="input input-bordered input-sm w-36" aria-label="Alasan tolak"><button name="decision" value="reject" class="btn btn-sm">Tolak</button></form>
            @else<span class="text-xs text-base-content/60">Menunggu Owner</span>@endif</td></tr>
    @empty<tr><td colspan="5" class="text-center text-base-content/60">Tidak ada pengajuan yang menunggu.</td></tr>@endforelse</tbody>
</table></div>
<div class="card bg-base-100 shadow-sm overflow-x-auto"><div class="p-4 pb-0 font-semibold">Riwayat</div><table class="table table-sm">
    <tbody>@foreach($done as $a)<tr><td>{{ $types[$a->type] ?? $a->type }}</td><td>{{ $a->title }}</td><td class="text-right">{{ $rp($a->amount) }}</td>
        <td><span class="badge badge-sm {{ $a->status === 'approved' ? 'badge-success' : 'badge-error' }}">{{ $a->status === 'approved' ? 'Disetujui' : 'Ditolak' }}</span>@if($a->reject_reason)<div class="text-xs">{{ $a->reject_reason }}</div>@endif</td></tr>@endforeach</tbody></table></div>
@endsection

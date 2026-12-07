@extends('layouts.app')
@section('title', 'Stok Opname Pusat')
@section('content')
@include('centralwarehouse::_head')
<x-page-header title="Stok Opname Pusat" subtitle="Saat opname, seluruh gudang beku. Selisih disetujui Finance." />
@if(! $op || ! in_array($op->status, ['counting', 'pending']))
    @can('warehouse.opname')<form method="POST" action="{{ route('warehouse.opname.start') }}" class="mb-6">@csrf<button class="btn btn-primary btn-sm">Mulai opname</button></form>@endcan
@endif
@if($op && $op->status === 'counting')
<form method="POST" action="{{ route('warehouse.opname.count', $op->id) }}" class="bg-base-100 rounded-xl shadow p-4 text-sm mb-6">@csrf<div class="font-semibold mb-2">{{ $op->number }} · hitung fisik @if($op->reject_reason)<span class="text-error">(ditolak: {{ $op->reject_reason }} — hitung ulang)</span>@endif</div>
<table class="table table-sm"><thead><tr><th>Barang</th><th>Batch</th><th>ED</th><th>Sistem</th><th>Fisik</th></tr></thead>@foreach($lines as $k => $l)<tr><td>{{ $l['name'] }}</td><td>{{ $l['batch_no'] }}</td><td>{{ $l['expiry'] }}</td><td>{{ $l['system'] }}</td><td><input type="number" step="0.01" min="0" name="actual[{{ $k }}]" value="{{ $l['actual'] }}" class="input input-bordered input-xs w-24" @cannot('warehouse.opname') disabled @endcannot></td></tr>@endforeach</table>
@can('warehouse.opname')<div class="flex gap-2 mt-3"><button class="btn btn-sm">Simpan</button><button name="finish" value="1" class="btn btn-primary btn-sm">Selesai hitung</button></div>@endcan</form>
@endif
@if($op && $op->status === 'pending')
<div class="bg-base-100 rounded-xl shadow p-4 text-sm mb-6"><div class="font-semibold mb-2">{{ $op->number }} · selisih menunggu persetujuan</div>
@forelse($diffs as $l)<div class="border-t py-1">{{ $l['name'] }} · batch {{ $l['batch_no'] }} · sistem {{ $l['system'] }} · fisik {{ $l['actual'] }} · <b class="{{ $l['diff'] < 0 ? 'text-error' : 'text-success' }}">{{ $l['diff'] > 0 ? '+' : '' }}{{ $l['diff'] }}</b></div>@empty<div>Tidak ada selisih.</div>@endforelse
@can('warehouse.opname.approve')<form method="POST" action="{{ route('warehouse.opname.decide', $op->id) }}" class="flex flex-wrap gap-2 mt-3">@csrf<button name="decision" value="approve" class="btn btn-primary btn-sm">Setujui</button><input name="reason" placeholder="Alasan tolak" class="input input-bordered input-sm"><button name="decision" value="reject" class="btn btn-outline btn-sm">Tolak (hitung ulang)</button></form>@endcan</div>
@endif
<div class="bg-base-100 rounded-xl shadow p-4 text-sm"><div class="font-semibold mb-2">Riwayat</div>@foreach($history as $h)<div class="border-t py-1">{{ $h->number }} · {{ ['counting' => 'Dihitung', 'pending' => 'Menunggu persetujuan', 'approved' => 'Disetujui'][$h->status] ?? $h->status }} · {{ $h->created_at }}</div>@endforeach</div>
@endsection

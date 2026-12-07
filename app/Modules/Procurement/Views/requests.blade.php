@extends('layouts.app')
@section('title', 'Permintaan Pembelian')
@section('content')
@php $st = \App\Core\Procurement\ProcurementService::STATUS; $src = ['warehouse' => 'Gudang Pusat', 'ga' => 'GA', 'suggestion' => 'Saran']; @endphp
<x-page-header title="Permintaan Pembelian" :subtitle="$mine ? 'Permintaan Anda ke Purchasing dan status PO-nya.' : 'PR dari Gudang Pusat dan GA. Pilih PR lalu buat PO.'" />
@if(! $mine)@include('procurement::_back')@else
@if(session('status'))<div class="alert alert-success mb-4">{{ session('status') }}</div>@endif
@if($errors->any())<div class="alert alert-error mb-4">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
<form method="POST" action="{{ route('procurement.pr.store') }}" class="mb-4 grid grid-cols-1 gap-2 rounded-xl bg-base-100 p-4 text-sm shadow md:grid-cols-6">@csrf
    <select name="item_id" class="select select-bordered select-sm md:col-span-2"><option value="">Barang master (opsional)</option>@foreach($items as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>
    <input name="description" placeholder="Uraian (non-medis, mis. ATK)" class="input input-bordered input-sm md:col-span-2">
    <input name="qty" type="number" step="0.01" placeholder="Jumlah" required class="input input-bordered input-sm"><input type="date" name="needed_by" class="input input-bordered input-sm">
    <input name="reason" placeholder="Alasan" class="input input-bordered input-sm md:col-span-5"><button class="btn btn-primary btn-sm">Ajukan</button></form>
@endif
<form method="GET" action="{{ route('procurement.po.create') }}">
<div class="overflow-x-auto rounded-xl bg-base-100 shadow"><table class="table table-sm"><thead><tr>@if(! $mine)<th></th>@endif<th>No.</th><th>Dari</th><th>Barang</th><th class="text-right">Jumlah</th><th>Dibutuhkan</th><th>Status</th><th>PO</th>@if(! $mine)<th></th>@endif</tr></thead>
@forelse($rows as $r)<tr>
    @if(! $mine)<td>@if($r->status === 'diajukan')<input type="checkbox" name="pr[]" value="{{ $r->id }}" class="checkbox checkbox-sm">@endif</td>@endif
    <td>{{ $r->number }}</td><td>{{ $src[$r->source] ?? $r->source }} · {{ $users[$r->requested_by] ?? '' }}</td><td>{{ $items[$r->item_id] ?? $r->description }}<div class="text-xs text-base-content/60">{{ $r->reason }}</div></td>
    <td class="text-right">{{ $r->qty + 0 }}</td><td>{{ $r->needed_by }}</td><td>{{ ['diajukan' => 'Diajukan', 'diproses' => 'Diproses', 'ditolak' => 'Ditolak'][$r->status] ?? $r->status }}@if($r->reject_reason)<div class="text-xs text-error">{{ $r->reject_reason }}</div>@endif</td>
    <td>@if($r->po_id){{ $poNos[$r->po_id] ?? '' }} · {{ $st[$poStatus[$r->po_id] ?? ''] ?? '' }}@endif</td>
    @if(! $mine)<td>@if($r->status === 'diajukan')@can('procurement.manage')<button form="tolak-{{ $r->id }}" class="btn btn-ghost btn-xs">Tolak</button>@endcan @endif</td>@endif
</tr>@empty<tr><td colspan="9" class="text-base-content/65">Belum ada permintaan.</td></tr>@endforelse</table></div>
@if(! $mine)@can('procurement.manage')<button class="btn btn-primary btn-sm mt-3">Buat PO dari PR terpilih</button>@endcan @endif
</form>
@if(! $mine)@foreach($rows->where('status', 'diajukan') as $r)<form id="tolak-{{ $r->id }}" method="POST" action="{{ route('procurement.pr.reject', $r->id) }}" onsubmit="this.reason.value = prompt('Alasan menolak?') || ''; return this.reason.value !== '';">@csrf<input type="hidden" name="reason"></form>@endforeach @endif
@endsection

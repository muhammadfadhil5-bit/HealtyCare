@extends('layouts.app')
@section('title', 'PO '.$po->po_no)
@section('content')
@php $st = \App\Core\Procurement\ProcurementService::STATUS; $rp = fn ($v) => 'Rp'.number_format((float) $v, 0, ',', '.'); $u = auth()->user(); $draft = $po->status === 'draft'; @endphp
<x-page-header :title="'PO '.$po->po_no" :subtitle="($supplier->name ?? '').' · '.$po->order_date.' · '.($st[$po->status] ?? $po->status)" />
@include('procurement::_back')
@if($po->reject_reason && $draft)<div class="alert alert-warning mb-4">Ditolak: {{ $po->reject_reason }}</div>@endif
@if(session('print'))<script>window.open(@json(route('procurement.po.print', $po->id)), '_blank');</script>@endif
<div class="mb-4 overflow-x-auto rounded-xl bg-base-100 shadow"><table class="table table-sm"><thead><tr><th>Barang</th><th class="text-right">Jumlah</th><th class="text-right">Harga</th><th class="text-right">Kontrak</th><th class="text-right">Subtotal</th><th></th></tr></thead>
@foreach($lines as $l)<tr>
    <td>{{ $items[$l->item_id] ?? $l->description }}@if($l->off_contract)<span class="badge badge-warning badge-xs ml-1">di luar kontrak</span>@endif</td>
    @if($draft && $u->can('procurement.manage'))
        <td colspan="2"><form method="POST" action="{{ route('procurement.po.line', [$po->id, $l->id]) }}" class="flex justify-end gap-1">@csrf<input name="qty" type="number" step="0.01" value="{{ $l->qty + 0 }}" class="input input-bordered input-xs w-20"><input name="unit_price" type="number" step="0.01" value="{{ $l->unit_price + 0 }}" class="input input-bordered input-xs w-28"><button class="btn btn-ghost btn-xs">Simpan</button></form></td>
    @else<td class="text-right">{{ $l->qty + 0 }}</td><td class="text-right">{{ $rp($l->unit_price) }}</td>@endif
    <td class="text-right">{{ $l->contract_price !== null ? $rp($l->contract_price) : '—' }}</td><td class="text-right">{{ $rp($l->qty * $l->unit_price) }}</td><td></td></tr>@endforeach
<tr class="font-semibold"><td colspan="4">Total</td><td class="text-right">{{ $rp($po->total) }}</td><td></td></tr></table></div>
<div class="mb-4 text-sm text-base-content/70">
    Batas persetujuan {{ $rp($limit) }}. Dibuat oleh {{ $users[$po->created_by] ?? 'sistem (saran)' }}@if($po->finance_by) · Finance: {{ $users[$po->finance_by] ?? '' }}@endif @if($po->owner_by) · Owner: {{ $users[$po->owner_by] ?? '' }}@endif
    @if($requests->isNotEmpty()) · Dari PR {{ $requests->pluck('number')->implode(', ') }}@endif
    @if($po->invoice_no) · Faktur {{ $po->invoice_no }}@endif
    @if($payable) · Hutang {{ $rp($payable->amount - $payable->paid_amount) }} sisa (jatuh tempo {{ $payable->due_date }})@endif
</div>
<div class="flex flex-wrap items-end gap-2">
    @can('procurement.manage')
        @if($draft)<form method="POST" action="{{ route('procurement.po.submit', $po->id) }}">@csrf<button class="btn btn-primary btn-sm">Ajukan</button></form>@endif
        @if($po->status === 'approved')<form method="POST" action="{{ route('procurement.po.send', $po->id) }}">@csrf<button class="btn btn-primary btn-sm">Kirim ke supplier</button></form>@endif
        @if(! in_array($po->status, ['received', 'cancelled'], true))<form method="POST" action="{{ route('procurement.po.cancel', $po->id) }}" class="flex gap-1">@csrf<input name="reason" required placeholder="Alasan batal" class="input input-bordered input-sm"><button class="btn btn-outline btn-sm">Batalkan PO</button></form>@endif
    @endcan
    @if(($po->status === 'pending_finance' && $u->can('procurement.approve.finance')) || ($po->status === 'pending_owner' && $u->can('procurement.approve.owner')))
        <form method="POST" action="{{ route('procurement.po.decide', $po->id) }}">@csrf<button name="decision" value="approve" class="btn btn-primary btn-sm">Setujui ({{ $po->status === 'pending_finance' ? 'Finance' : 'Owner' }})</button></form>
        <form method="POST" action="{{ route('procurement.po.decide', $po->id) }}" class="flex gap-1">@csrf<input name="reason" placeholder="Alasan tolak" class="input input-bordered input-sm"><button name="decision" value="reject" class="btn btn-outline btn-sm">Tolak</button></form>
    @endif
    @if(in_array($po->status, ['approved', 'ordered', 'received'], true))<a href="{{ route('procurement.po.print', $po->id) }}" target="_blank" class="btn btn-ghost btn-sm">Cetak / PDF</a>@endif
</div>
@endsection

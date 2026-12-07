@extends('layouts.app')
@section('title', 'Retur ke Supplier')
@section('content')
@php $st = ['diajukan' => 'Diajukan', 'diproses' => 'Diproses', 'dikirim' => 'Dikirim ke supplier', 'dikonfirmasi' => 'Dikonfirmasi']; $btn = ['diajukan' => 'Proses', 'diproses' => 'Kirim ke supplier', 'dikirim' => 'Konfirmasi supplier']; $rp = fn ($v) => 'Rp'.number_format((float) $v, 0, ',', '.'); @endphp
<x-page-header title="Retur ke Supplier" subtitle="Diajukan Gudang Pusat, diproses Purchasing. Saat dikonfirmasi, nilai retur memotong sisa hutang PO." />
@include('procurement::_back')
<div class="overflow-x-auto rounded-xl bg-base-100 shadow"><table class="table table-sm"><thead><tr><th>No.</th><th>Barang</th><th>Batch</th><th class="text-right">Jumlah</th><th class="text-right">Nilai</th><th>PO / Supplier</th><th>Status</th><th></th></tr></thead>
@forelse($rows as $r)<tr><td>{{ $r->number }}</td><td>{{ $items[$r->item_id] ?? '' }}<div class="text-xs text-base-content/60">{{ $r->reason }}</div></td><td>{{ $r->batch_no }}</td><td class="text-right">{{ $r->qty + 0 }}</td>
    <td class="text-right">{{ $rp($r->qty * $r->unit_price) }}</td><td>{{ $poNos[$r->po_id] ?? '-' }} · {{ $suppliers[$r->supplier_id] ?? '' }}</td>
    <td>{{ $st[$r->status] ?? $r->status }}@if($r->status === 'dikonfirmasi')<div class="text-xs">Potong hutang {{ $rp($r->payable_cut) }}@if($r->credit_amount > 0) · piutang supplier {{ $rp($r->credit_amount) }}@endif</div>@endif</td>
    <td>@if(isset($btn[$r->status]))@can('procurement.manage')<form method="POST" action="{{ route('procurement.returns.next', $r->id) }}">@csrf<button class="btn btn-outline btn-xs">{{ $btn[$r->status] }}</button></form>@endcan @endif</td></tr>
@empty<tr><td colspan="8" class="text-base-content/65">Belum ada retur.</td></tr>@endforelse</table></div>
@endsection

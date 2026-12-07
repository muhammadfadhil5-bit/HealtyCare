@extends('layouts.app')
@section('title', 'Stok Ruangan')
@section('content')
@include('inpatient::_nav', ['title' => 'Stok Ruangan'])
<div class="grid items-start gap-4 lg:grid-cols-2">
    <section class="rounded-xl bg-base-100 p-4 shadow"><h2 class="mb-2 font-semibold">Stok di ruangan</h2>
        <table class="table text-sm"><tbody>@forelse($balances as $b)<tr><td>{{ $b['item']->name }}</td><td class="text-right tabular-nums">{{ $b['qty'] }} {{ $b['item']->unit }}</td></tr>@empty<tr><td class="text-base-content/65">Stok ruangan kosong.</td></tr>@endforelse</tbody></table>
    </section>
    <section class="rounded-xl bg-base-100 p-4 shadow"><h2 class="mb-2 font-semibold">Minta Isi Ulang</h2>
        <form method="POST" action="{{ route('inpatient.stock.request') }}" class="flex flex-wrap items-end gap-2">@csrf
            <label class="form-control flex grow flex-col gap-1"><span class="label-text text-xs">Obat / BHP</span><select name="item_id" class="select select-bordered select-sm w-full">@foreach($items as $i)<option value="{{ $i->id }}">{{ $i->name }}</option>@endforeach</select></label>
            <label class="form-control flex flex-col gap-1"><span class="label-text text-xs">Jumlah</span><input name="qty" inputmode="decimal" class="input input-bordered input-sm w-24"></label>
            <button class="btn btn-sm btn-primary">Minta Isi Ulang</button></form>
        <h3 class="mb-1 mt-4 text-sm font-semibold">Riwayat permintaan</h3>
        <table class="table text-sm"><tbody>@foreach($requests as $r)<tr><td>{{ $r->created_at->format('d/m H.i') }}</td><td>{{ $r->item_name }} × {{ (float) $r->qty }}</td><td>{{ \App\Models\WardStockRequest::STATUS[$r->status] }}</td>
            <td>@if($r->status === 'sent')<form method="POST" action="{{ route('inpatient.stock.receive', $r) }}">@csrf<button class="btn btn-xs btn-primary">Terima</button></form>@endif</td></tr>@endforeach</tbody></table>
    </section>
</div>
@endsection

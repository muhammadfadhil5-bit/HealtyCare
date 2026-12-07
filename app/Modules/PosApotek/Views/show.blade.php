@extends('layouts.app')
@section('title', $sale->number)
@section('content')
<h1 class="text-2xl font-semibold mb-4">{{ $sale->number }} <span class="text-sm text-base-content/65">{{ $sale->status }}</span></h1>
<div class="bg-base-100 rounded-xl shadow p-4 text-sm max-w-xl">
    @foreach($sale->items as $it)<div class="flex justify-between border-t py-1.5"><span>{{ $it['name'] }} x {{ $it['qty'] }}</span><span>Rp {{ number_format($it['amount'], 0, ',', '.') }}</span></div>@endforeach
    <div class="flex justify-between border-t py-1.5 font-semibold"><span>Total</span><span>Rp {{ number_format($sale->total, 0, ',', '.') }}</span></div>
    @foreach($sale->payments as $p)<div class="flex justify-between text-base-content/75"><span>{{ config("erp.payment_methods.{$p['method']}") }}</span><span>Rp {{ number_format($p['amount'], 0, ',', '.') }}</span></div>@endforeach
    @if($sale->status === 'void')<div class="text-error mt-2">Void: {{ $sale->void_reason }}</div>
    @else @can('billing.void')<div class="mt-4"><x-risk-dialog :id="'void-sale-'.$sale->id" :action="route('pos.void', $sale)" title="Void transaksi?" :summary="$sale->number.' · Rp '.number_format($sale->total, 0, ',', '.')" trigger="Void" submit="Void" /></div>@endcan @endif
</div>
@endsection

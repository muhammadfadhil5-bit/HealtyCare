@extends('layouts.app')
@section('title', 'POS Apotek')
@section('content')
<h1 class="text-2xl font-semibold mb-4">POS Apotek</h1>
@if($errors->any())<div class="alert alert-error mb-4">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
<form method="POST" action="{{ route('pos.store') }}" class="bg-base-100 rounded-xl shadow p-4 text-sm space-y-2 max-w-3xl">
    @csrf
    <div class="font-semibold">Barang</div>
    @for($i = 0; $i < 6; $i++)
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-2"><select name="lines[{{ $i }}][item_id]" class="border rounded-lg px-2 py-1.5 col-span-1 md:col-span-2 lg:col-span-3"><option value="">-</option>@foreach($items as $it)<option value="{{ $it['id'] }}">{{ $it['name'] }} · stok {{ $it['stock'] }} · Rp {{ number_format($it['price'], 0, ',', '.') }}</option>@endforeach</select><input type="number" step="0.01" name="lines[{{ $i }}][qty]" placeholder="Jumlah" class="border rounded-lg px-2 py-1.5"></div>
    @endfor
    <div class="font-semibold pt-2">Pembayaran (bisa dipecah)</div>
    @for($i = 0; $i < 2; $i++)
        <div class="grid grid-cols-1 md:grid-cols-2 gap-2"><select name="pay[{{ $i }}][method]" class="border rounded-lg px-2 py-1.5"><option value="">-</option>@foreach($methods as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select><input type="number" step="0.01" name="pay[{{ $i }}][amount]" placeholder="Nominal" class="border rounded-lg px-2 py-1.5"></div>
    @endfor
    <button class="bg-primary text-base-100 rounded-lg px-5 py-2 btn">Selesaikan penjualan</button>
</form>
<div class="bg-base-100 rounded-xl shadow overflow-x-auto mt-6 max-w-3xl"><table class="w-full text-sm table">
    @foreach($sales as $s)<tr class="border-t"><td class="p-3"><a class="text-primary" href="{{ route('pos.show', $s) }}">{{ $s->number }}</a></td><td>Rp {{ number_format($s->total, 0, ',', '.') }}</td><td>{{ $s->status }}</td></tr>@endforeach
</table></div>
@endsection

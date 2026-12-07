@extends('layouts.app')
@section('title', 'Setor Kasir')
@section('content')
<h1 class="text-2xl font-semibold mb-4">Laporan setor kasir</h1>
<div class="bg-base-100 rounded-xl shadow p-4 mb-4 max-w-md text-sm">
    <div class="mb-2">Tunai diterima hari ini (Anda): <b>Rp {{ number_format($expectedToday, 0, ',', '.') }}</b></div>
    @if($todayDeposit)
        <div class="text-success">Sudah disetor Rp {{ number_format($todayDeposit->actual, 0, ',', '.') }} (selisih Rp {{ number_format($todayDeposit->actual - $todayDeposit->expected, 0, ',', '.') }})</div>
    @else
        <form method="POST" action="{{ route('billing.deposits.store') }}" class="space-y-2">@csrf
            @error('actual')<div class="text-error">{{ $message }}</div>@enderror
            <input type="number" step="0.01" name="actual" placeholder="Uang yang disetor" class="w-full border rounded-lg px-3 py-2" required>
            <input name="note" placeholder="Catatan" class="w-full border rounded-lg px-3 py-2">
            <button class="bg-primary text-base-100 rounded-lg px-4 py-2 btn">Catat setoran</button></form>
    @endif
</div>
<div class="bg-base-100 rounded-xl shadow overflow-x-auto"><table class="w-full text-sm table">
    <thead class="bg-base-200 text-left text-base-content/65"><tr><th class="p-3">Tanggal</th><th>Kasir</th><th class="text-right">Seharusnya</th><th class="text-right">Disetor</th><th class="text-right">Selisih</th><th>Catatan</th></tr></thead>
    @foreach($deposits as $d)<tr class="border-t"><td class="p-3">{{ $d->business_date->format('d M Y') }}</td><td>{{ $d->cashier->name }}</td><td class="text-right">{{ number_format($d->expected, 0, ',', '.') }}</td><td class="text-right">{{ number_format($d->actual, 0, ',', '.') }}</td><td class="text-right {{ $d->actual - $d->expected != 0 ? 'text-error' : '' }}">{{ number_format($d->actual - $d->expected, 0, ',', '.') }}</td><td>{{ $d->note }}</td></tr>@endforeach
</table></div>
@endsection

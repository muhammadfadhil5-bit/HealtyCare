@extends('layouts.app')
@section('title', 'Shift Kasir')
@section('content')
@php $rp = fn ($n) => 'Rp'.number_format((float) $n, 0, ',', '.'); @endphp
@include('billing::cashier._nav', ['title' => 'Shift Kasir'])
@if(! $shift)
    <form method="POST" action="{{ route('billing.shift.open') }}" class="bg-base-100 rounded-xl shadow p-4 max-w-md space-y-2 text-sm">@csrf
        <h2 class="font-semibold">Buka Shift</h2>
        <p class="text-base-content/70">Kasir: {{ auth()->user()->name }} · {{ now()->format('d/m/Y H.i') }}</p>
        <label class="block">Modal awal tunai<input name="opening_cash" value="{{ old('opening_cash') }}" inputmode="numeric" class="input input-bordered w-full"></label>
        <button class="btn btn-primary w-full">Buka Shift</button>
    </form>
@else
    @php $s = $summary; @endphp
    <div class="grid gap-4 lg:grid-cols-2">
    <div class="bg-base-100 rounded-xl shadow p-4 text-sm"><h2 class="font-semibold mb-2">Rekap shift (dibuka {{ $shift->opened_at->format('d/m H.i') }})</h2><table class="w-full tabular-nums">
        <tr><td>Modal awal</td><td class="text-right">{{ $rp($s['opening']) }}</td></tr>
        <tr><td>Tunai masuk</td><td class="text-right">{{ $rp($s['cash_in']) }}</td></tr>
        <tr><td>Kembalian keluar</td><td class="text-right">− {{ $rp($s['change']) }}</td></tr>
        <tr><td>Void/refund tunai</td><td class="text-right">− {{ $rp($s['cash_out']) }}</td></tr>
        <tr class="border-t font-semibold"><td>Tunai seharusnya</td><td class="text-right" id="expected" data-v="{{ $s['expected'] }}">{{ $rp($s['expected']) }}</td></tr>
        @foreach($s['non_cash'] as $m => $nc)<tr><td>{{ config("erp.cashier_methods.$m") }} ({{ $nc['count'] }})</td><td class="text-right">{{ $rp($nc['amount']) }}</td></tr>@endforeach
        <tr><td>Void ({{ $s['voids']['count'] }})</td><td class="text-right">{{ $rp($s['voids']['amount']) }}</td></tr>
        <tr><td>Refund ({{ $s['refunds']['count'] }})</td><td class="text-right">{{ $rp($s['refunds']['amount']) }}</td></tr>
    </table></div>
    <form method="POST" action="{{ route('billing.shift.close') }}" class="bg-base-100 rounded-xl shadow p-4 text-sm space-y-2">@csrf
        <h2 class="font-semibold">Tutup Shift</h2>
        <label class="block">Tunai dihitung<input name="counted_cash" value="{{ old('counted_cash') }}" inputmode="numeric" class="input input-bordered w-full" id="counted"></label>
        <p>Selisih: <strong id="diff">—</strong></p>
        <label class="block">Alasan selisih<input name="difference_reason" value="{{ old('difference_reason') }}" class="input input-bordered w-full"></label>
        <button class="btn btn-primary w-full">Tutup Shift</button>
    </form>
    </div>
    <script>document.getElementById('counted').addEventListener('input', e => { const d = (parseFloat(e.target.value.replace(/\./g, '')) || 0) - parseFloat(document.getElementById('expected').dataset.v); document.getElementById('diff').textContent = (d < 0 ? 'kurang ' : d > 0 ? 'lebih ' : '') + 'Rp' + Math.abs(Math.round(d)).toLocaleString('id-ID'); });</script>
@endif
@if($recent->isNotEmpty())
<div class="bg-base-100 rounded-xl shadow overflow-x-auto mt-4"><table class="table text-sm"><thead class="bg-base-200 text-base-content/65"><tr><th>Dibuka</th><th>Ditutup</th><th class="text-right">Seharusnya</th><th class="text-right">Dihitung</th><th class="text-right">Selisih</th><th>Alasan</th><th>Status</th></tr></thead>
<tbody>@foreach($recent as $r)<tr><td>{{ $r->opened_at->format('d/m H.i') }}</td><td>{{ $r->closed_at?->format('d/m H.i') }}</td><td class="text-right">{{ $rp($r->expected_cash) }}</td><td class="text-right">{{ $rp($r->counted_cash) }}</td><td class="text-right">{{ $rp($r->difference) }}</td><td>{{ $r->difference_reason }}</td><td>{{ \App\Models\CashierShift::STATUS[$r->status] }}</td></tr>@endforeach</tbody></table></div>
@endif
@endsection

@extends('layouts.app')
@section('title', 'Laporan & BI')
@section('content')
<x-page-header title="Laporan lintas outlet" :subtitle="'Bulan '.now()->translatedFormat('F Y').'. Data berasal dari sinkronisasi outlet ke cloud.'"><a class="btn btn-outline btn-sm" href="{{ route('bi.export') }}">Ekspor CSV</a></x-page-header>
<x-data-completeness />
@php $max = max(1, collect($outlets)->map(fn ($o) => (float) ($billed[$o->id] ?? 0))->max()); @endphp
<div class="bg-base-100 rounded-xl shadow p-4 mb-6"><div class="font-semibold text-sm mb-2">Tagihan bulan ini per outlet</div>
    <svg viewBox="0 0 600 {{ max(40, count($outlets) * 28) }}" class="w-full" role="img" aria-label="Tagihan per outlet">
    @foreach($outlets as $i => $o)@php $w = 380 * ((float) ($billed[$o->id] ?? 0)) / $max; @endphp
        <text x="0" y="{{ $i * 28 + 16 }}" font-size="12" fill="currentColor">{{ \Illuminate\Support\Str::limit($o->name, 22) }}</text>
        <rect x="170" y="{{ $i * 28 + 4 }}" width="{{ $w }}" height="16" rx="3" fill="#0d9488"/>
        <text x="{{ 176 + $w }}" y="{{ $i * 28 + 16 }}" font-size="11" fill="currentColor">{{ number_format($billed[$o->id] ?? 0, 0, ',', '.') }}</text>
    @endforeach</svg></div>
<div class="bg-base-100 rounded-xl shadow overflow-x-auto mb-6"><table class="w-full text-sm table"><thead class="bg-base-200 text-left text-base-content/65"><tr><th class="p-3">Outlet</th><th class="text-right">Kunjungan hari ini</th><th class="text-right">Kunjungan bulan ini</th><th class="text-right">Ditagih</th><th class="text-right">Diterima</th></tr></thead>
    @foreach($outlets as $o)<tr class="border-t"><td class="p-3">{{ $o->name }}</td><td class="text-right">{{ $visitsToday[$o->id] ?? 0 }}</td><td class="text-right">{{ $visitsMonth[$o->id] ?? 0 }}</td><td class="text-right">Rp {{ number_format($billed[$o->id] ?? 0, 0, ',', '.') }}</td><td class="text-right">Rp {{ number_format($collected[$o->id] ?? 0, 0, ',', '.') }}</td></tr>@endforeach
    <tr class="border-t font-semibold"><td class="p-3">Total</td><td class="text-right">{{ $visitsToday->sum() }}</td><td class="text-right">{{ $visitsMonth->sum() }}</td><td class="text-right">Rp {{ number_format($billed->sum(), 0, ',', '.') }}</td><td class="text-right">Rp {{ number_format($collected->sum(), 0, ',', '.') }}</td></tr></table></div>
<div class="bg-base-100 rounded-xl shadow p-4 max-w-md text-sm"><div class="font-semibold mb-2">Penerimaan per metode</div>@forelse($byMethod as $m => $s)<div class="flex justify-between border-t py-1"><span>{{ is_string($pm = config("erp.payment_methods.$m")) ? $pm : (["tunai" => "Tunai", "debit" => "Kartu debit", "kredit" => "Kartu kredit", "qris" => "QRIS", "transfer" => "Transfer", "deposit" => "Potong deposit"][strtolower($m)] ?? ucfirst($m)) }}</span><span>Rp {{ number_format($s, 0, ',', '.') }}</span></div>@empty<div class="text-base-content/65">Belum ada data.</div>@endforelse</div>
@endsection

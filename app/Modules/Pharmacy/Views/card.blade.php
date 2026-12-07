@extends('layouts.app')
@section('title', 'Kartu Stok')
@section('content')
@include('pharmacy::_nav', ['title' => 'Kartu Stok · '.$item->name])
<div class="bg-base-100 rounded-xl shadow overflow-x-auto"><table class="table table-sm text-sm">
    <thead class="bg-base-200"><tr><th>Waktu</th><th>Jenis</th><th>Lokasi</th><th>Batch</th><th class="text-right">Masuk</th><th class="text-right">Keluar</th><th class="text-right">Saldo depo</th><th>Keterangan</th></tr></thead>
    <tbody>@php $bal = 0; @endphp @forelse($moves as $m) @php if (! $m->location) $bal += $m->qty; @endphp
        <tr><td>{{ \Carbon\Carbon::parse($m->created_at)->format('d/m/Y H.i') }}</td><td>{{ $m->type }}</td><td>{{ $m->location === 'ward' ? 'Stok ruangan' : 'Depo' }}</td><td>{{ $m->batch_no }}</td>
            <td class="text-right">{{ $m->qty > 0 ? $m->qty : '' }}</td><td class="text-right">{{ $m->qty < 0 ? -$m->qty : '' }}</td><td class="text-right">{{ $m->location ? '' : round($bal, 2) }}</td><td class="text-xs">{{ $m->note }}</td></tr>
    @empty<tr><td colspan="8" class="text-base-content/65">Belum ada mutasi.</td></tr>@endforelse</tbody></table></div>
@endsection

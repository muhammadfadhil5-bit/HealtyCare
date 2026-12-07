@extends('layouts.app')
@section('title', 'Papan IGD')
@section('content')
@include('emergency::_nav', ['title' => 'Papan IGD'])
@if($duty->isEmpty())<div class="alert alert-warning mb-4 text-sm" role="status">Tidak ada dokter jaga IGD hari ini.</div>@endif
<div class="bg-base-100 rounded-xl shadow overflow-x-auto"><table class="table text-sm" data-er-board>
    <thead class="bg-base-200 text-base-content/65"><tr><th>Tiket</th><th>Kategori</th><th>Pasien</th><th>Keluhan utama</th><th>Status</th><th>Lama di IGD</th><th>Dokter</th><th></th></tr></thead>
    <tbody>@forelse($active as $c)
        <tr data-ticket="{{ $c->ticket }}"><td class="font-mono font-semibold">{{ $c->ticket }}</td>
            <td>@include('emergency::_category', ['cat' => $c->category])</td>
            <td>{{ $c->patient->name }}<div class="text-xs text-base-content/65">{{ $c->patient->sex }} · {{ $c->patient->age }} th @if($c->patient->is_temporary)· <strong>Pasien sementara</strong>@endif</div></td>
            <td>{{ \Illuminate\Support\Str::limit($c->visit->complaint, 40) }}</td>
            <td>{{ \App\Models\ErCase::STATUS[$c->status] }}</td>
            <td class="tabular-nums">{{ $c->durationLabel() }}@if($c->over24h())<div class="text-xs font-semibold text-error">Lewat 24 jam</div>@endif</td>
            <td>{{ $c->doctor?->name ?? '—' }}</td>
            <td class="whitespace-nowrap text-right">
                @if(auth()->user()->role === 'doctor')
                    <form method="POST" action="{{ route('igd.handle', $c) }}" class="inline">@csrf<button class="btn btn-sm btn-primary">{{ in_array($c->status, ['handled', 'observation'], true) ? 'Lanjutkan' : 'Tangani' }}</button></form>
                @endif
                <a class="btn btn-sm btn-ghost" href="{{ route('igd.show', $c) }}" title="Buka kasus" aria-label="Buka kasus">@if($c->status === 'triage_waiting' && auth()->user()->role === 'nurse') Triase @else <x-menu-icon name="eye" /><span class="sr-only">Buka kasus</span>@endif</a>
            </td></tr>
    @empty<tr><td colspan="8" class="text-base-content/65">Tidak ada pasien aktif di IGD.</td></tr>@endforelse</tbody>
</table></div>

@if($disposed->isNotEmpty())
<h2 class="mt-6 mb-2 font-semibold">Sudah disposisi, belum selesai</h2>
<div class="bg-base-100 rounded-xl shadow overflow-x-auto"><table class="table text-sm">
    <thead class="bg-base-200 text-base-content/65"><tr><th>Tiket</th><th>Pasien</th><th>Disposisi</th><th>Waktu</th><th>Menunggu</th><th></th></tr></thead>
    <tbody>@foreach($disposed as $c)
        <tr><td class="font-mono">{{ $c->ticket }}</td><td>{{ $c->patient->name }}</td><td>{{ \App\Models\ErCase::STATUS[$c->status] }}</td><td>{{ $c->disposed_at->format('d/m H.i') }}</td>
            <td>{{ $c->status === 'ranap' ? 'Penempatan kamar (Rawat Inap)' : 'Kasir' }}</td><td><a class="btn btn-sm btn-ghost btn-square" href="{{ route('igd.show', $c) }}" title="Buka kasus" aria-label="Buka kasus"><x-menu-icon name="eye" /><span class="sr-only">Buka kasus</span></a></td></tr>
    @endforeach</tbody>
</table></div>
@endif
@endsection

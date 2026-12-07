@extends('layouts.app')
@section('title', 'Antrian Farmasi')
@section('content')
@include('pharmacy::_nav', ['title' => 'Antrian Farmasi'])
@php $PS = \App\Core\Pharmacy\PharmacyService::class; @endphp
<div class="bg-base-100 rounded-xl shadow overflow-x-auto"><table class="table text-sm">
    <thead class="bg-base-200 text-base-content/65"><tr><th>Tiket</th><th>Pasien</th><th>Item</th><th>Status</th><th>Menunggu</th><th>Aksi</th></tr></thead>
    <tbody>@forelse($list as $d)
        @php $active = collect($d->lines)->where('status', 'active'); @endphp
        <tr data-rx="{{ $d->id }}"><td class="font-mono font-semibold">{{ $d->visit->queue_code }}@if($d->visit->poli === 'igd') <span class="badge badge-error badge-sm">IGD</span>@endif</td>
            <td>{{ $d->visit->patient->name }}<div class="text-xs text-base-content/65">{{ optional($d->visit->patient->birth_date)->format('d/m/Y') }} · {{ $d->visit->patient->mrn }}</div></td>
            <td>{{ $active->count() }} item @if($active->contains('type', 'compound'))<span class="badge badge-sm">Racikan</span>@endif @if(collect($d->lines)->contains('substituted', true))<span class="badge badge-sm badge-warning">Ada penggantian</span>@endif</td>
            <td>{{ $PS::STATUS[$d->status] }}</td>
            <td class="tabular-nums">{{ $d->queued_at ? (int) $d->queued_at->diffInMinutes(now()).' menit' : '—' }}</td>
            <td>@if($d->status === 'queued')<form method="POST" action="{{ route('pharmacy.start', $d) }}">@csrf<button class="btn btn-sm btn-primary">Siapkan</button></form>
                @else<a class="btn btn-sm {{ $d->status === 'ready' ? 'btn-primary' : '' }}" href="{{ route('pharmacy.show', $d) }}">{{ $d->status === 'ready' ? 'Serahkan' : 'Lanjutkan' }}</a>@endif</td></tr>
    @empty<tr><td colspan="6" class="text-base-content/65">Tidak ada resep di antrian. Resep rawat jalan masuk setelah tagihan Lunas.</td></tr>@endforelse</tbody>
</table></div>
@if($done->isNotEmpty())<h2 class="mt-6 mb-2 font-semibold">Sudah diserahkan hari ini</h2>
<div class="bg-base-100 rounded-xl shadow overflow-x-auto"><table class="table table-sm text-sm"><tbody>@foreach($done as $d)<tr><td class="font-mono">{{ $d->visit->queue_code }}</td><td>{{ $d->visit->patient->name }}</td><td>{{ $d->dispensed_at->format('H.i') }} · diambil {{ $d->picker_name }} ({{ $d->picker_relation }})</td><td><a class="btn btn-sm btn-ghost btn-square" href="{{ route('pharmacy.show', $d) }}" title="Lihat resep" aria-label="Lihat resep"><x-menu-icon name="eye" /><span class="sr-only">Lihat resep</span></a></td></tr>@endforeach</tbody></table></div>@endif
@endsection

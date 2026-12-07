@extends('layouts.app')
@section('title', 'Antrian Radiologi')
@section('content')
<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <h1 class="text-2xl font-semibold">Antrian Radiologi</h1>
    <form method="POST" action="{{ route('radiology.queue.call-next') }}">@csrf<button class="btn btn-primary" @disabled($rows->every(fn ($r) => $r['entry']?->status !== 'waiting'))>Panggil berikutnya</button></form>
</div>
<div role="tablist" class="tabs tabs-box mb-3 w-fit">
    @foreach(['' => 'Dalam proses', 'bacaan' => 'Menunggu bacaan', 'selesai' => 'Selesai hari ini'] as $k => $l)<a role="tab" href="{{ route('radiology.index', $k ? ['f' => $k] : []) }}" class="tab {{ $tab === $k ? 'tab-active' : '' }}">{{ $l }}</a>@endforeach
</div>
<div class="bg-base-100 rounded-xl shadow overflow-x-auto"><table class="table text-sm">
    <thead class="bg-base-200 text-base-content/65"><tr><th>Tiket</th><th>Pasien</th><th>Pemeriksaan</th><th>Dokter pengirim</th><th>Status</th><th>Bayar</th><th></th></tr></thead>
    <tbody>
    @forelse($rows as $r)
        @php $v = $r['visit']; $os = $r['orders']; $e = $r['entry']; $pay = \App\Core\Lab\SupportOrders::payLabel($os); @endphp
        <tr>
            <td class="font-mono">{{ $v->queue_code }}</td>
            <td>{{ $v->patient->name }}<div class="text-xs text-base-content/65">{{ $v->patient->birth_date?->format('d/m/Y') }} · {{ $v->patient->mrn }} · {{ config("erp.payers.{$v->payer_type}") }}</div></td>
            <td>@foreach($os as $o)<div><a class="link" href="{{ route('radiology.show', $o) }}">{{ $o->exam_name }}</a>@if($o->scheduled_at && $o->status === 'scheduled') <span class="text-xs text-base-content/65">({{ $o->scheduled_at->format('d/m H.i') }})</span>@endif</div>@endforeach</td>
            <td>{{ $os->first()->doctor_name ?? '—' }}</td>
            <td class="whitespace-nowrap">{{ $os->pluck('status_label')->unique()->join(', ') }}@if($e?->status === 'called')<div class="text-xs text-warning">Dipanggil</div>@endif @if($e?->skip_count)<div class="text-xs text-warning">Dilewati {{ $e->skip_count }}×</div>@endif</td>
            <td><span class="badge whitespace-nowrap {{ $pay === 'Belum dibayar' ? 'badge-warning' : 'badge-ghost' }}">{{ $pay }}</span></td>
            <td class="text-right"><div class="inline-flex flex-nowrap gap-1 whitespace-nowrap">
                @if($pay !== 'Belum dibayar' && $e?->status === 'waiting')
                    <form method="POST" action="{{ route('radiology.queue.call', $e) }}">@csrf<button class="btn btn-sm btn-outline">Panggil</button></form>
                @elseif($e?->status === 'called')
                    <form method="POST" action="{{ route('radiology.queue.recall', $e) }}">@csrf<button class="btn btn-sm btn-ghost">Panggil Ulang</button></form>
                    <form method="POST" action="{{ route('radiology.queue.skip', $e) }}">@csrf<button class="btn btn-sm btn-ghost">Lewati</button></form>
                @endif
                <a href="{{ route('radiology.show', $os->first()) }}" class="btn btn-sm btn-square {{ $e?->status === 'called' ? 'btn-primary' : 'btn-ghost' }}" title="Buka pemeriksaan" aria-label="Buka pemeriksaan"><x-menu-icon name="eye" /><span class="sr-only">Buka pemeriksaan</span></a>
            </div></td>
        </tr>
    @empty
        <tr><td colspan="7" class="text-base-content/65">Tidak ada order radiologi.</td></tr>
    @endforelse
    </tbody>
</table></div>
@endsection

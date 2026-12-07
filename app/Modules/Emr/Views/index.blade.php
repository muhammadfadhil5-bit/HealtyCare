@extends('layouts.app')
@section('title', 'Antrian Saya')
@section('content')
<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <h1 class="text-2xl font-semibold">Antrian Saya</h1>
    @php $waitingCount = $visits->filter(fn ($v) => $v->queueEntries->last()?->status === 'waiting')->count(); @endphp
    <form method="POST" action="{{ route('emr.queue.call-next') }}">@csrf<button class="btn btn-primary" @disabled(! $waitingCount)>Panggil berikutnya</button></form>
</div>
@php $toRead = \Illuminate\Support\Facades\Schema::hasTable('e_rad_orders') ? \App\Models\RadOrder::where('doctor_id', auth()->id())->where('status', 'awaiting_reading')->count() : 0; @endphp
@if($toRead)<div class="alert alert-warning mb-4 text-sm" role="status" data-readings-pending>{{ $toRead }} gambar radiologi menunggu bacaan Anda. <a class="link font-medium" href="{{ route('emr.records') }}">Baca sekarang</a></div>@endif
<div class="bg-base-100 rounded-xl shadow overflow-x-auto"><table class="w-full text-sm table">
    <thead class="bg-base-200 text-left text-base-content/65"><tr><th class="p-3">Tiket</th><th>Pasien</th><th>Umur</th><th>Penjamin</th><th>Daftar</th><th>Poli</th><th>Status</th><th></th></tr></thead>
    @forelse($visits as $v)
        @php $q = $v->queueEntries->last(); @endphp
        <tr class="border-t"><td class="p-3 font-mono">{{ $v->queue_code }}</td>
            <td>{{ $v->patient->name }}@if($v->patient->allergies) <span class="badge badge-error badge-xs">Alergi</span>@endif</td>
            <td class="whitespace-nowrap">{{ $v->patient->age }} th</td><td>{{ config("erp.payers.{$v->payer_type}") }}</td><td>{{ $v->created_at->format('H.i') }}</td><td>{{ $polis[$v->poli] ?? $v->poli }}</td>
            <td>@if($v->status === 'in_exam')<span class="badge badge-info whitespace-nowrap">Diperiksa dokter</span>
                @elseif($q?->status === 'called')<span class="badge badge-warning">Dipanggil</span><div class="text-xs text-base-content/60">{{ $q->room }}</div>
                @else<span class="badge badge-ghost">Menunggu</span>@endif
                @if($q?->skip_count)<div class="text-xs text-warning">Dilewati {{ $q->skip_count }}×</div>@endif</td>
            <td class="text-right"><div class="inline-flex flex-nowrap items-center justify-end gap-1 whitespace-nowrap">
                @if($q?->status === 'waiting')
                    <form method="POST" action="{{ route('emr.queue.call', $q) }}">@csrf<button class="btn btn-sm btn-outline">Panggil</button></form>
                @elseif(in_array($q?->status, ['called', 'serving'], true))
                    <form method="POST" action="{{ route('emr.queue.recall', $q) }}">@csrf<button class="btn btn-sm btn-ghost">Panggil Ulang</button></form>
                    @if($q->status === 'called')<form method="POST" action="{{ route('emr.queue.skip', $q) }}">@csrf<button class="btn btn-sm btn-ghost">Lewati</button></form>@endif
                @endif
            </div></td></tr>
    @empty
        <tr><td class="p-4 text-base-content/65" colspan="8">Tidak ada pasien yang menunggu.</td></tr>
    @endforelse
</table></div>
@endsection

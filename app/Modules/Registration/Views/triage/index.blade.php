@extends('layouts.app')
@section('title', 'Antrian Triase')
@section('content')
@php use App\Models\QueueEntry; $waiting = $entries->where('status', 'waiting'); @endphp
<div class="mb-4 flex flex-wrap items-end justify-between gap-3">
    <div>
        <h1>Antrian triase</h1>
        <p class="text-sm text-base-content/65">{{ $waiting->count() }} menunggu · {{ $entries->whereIn('status', ['called', 'serving'])->count() }} dipanggil/dilayani · {{ $doneToday }} selesai hari ini</p>
    </div>
    <form method="POST" action="{{ route('triage.call-next') }}" class="flex flex-wrap items-end gap-2">@csrf
        <label class="form-control"><span class="label-text">Ruang</span>
            <select name="room" class="select select-bordered">@foreach($rooms as $r)<option value="{{ $r }}" @selected($r === $room)>{{ $r }}</option>@endforeach</select></label>
        <button class="btn btn-primary" @disabled($waiting->isEmpty())>Panggil berikutnya{{ $waiting->first() ? ' · '.$waiting->first()->queue_code : '' }}</button>
    </form>
</div>
@if($errors->any())<div class="alert alert-error mb-4">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

<div class="bg-base-100 rounded-xl shadow overflow-x-auto">
<table class="table w-full text-sm">
    <thead><tr><th class="p-3">Urutan</th><th>No.</th><th>Pasien</th><th>Poli</th><th>Masuk</th><th>Status</th><th class="text-right">Aksi</th></tr></thead>
    <tbody>
    @forelse($entries as $i => $e)
        <tr class="border-t {{ $e->status !== 'waiting' ? 'bg-primary/5' : '' }}">
            <td class="p-3 text-base-content/60">{{ $loop->iteration }}</td>
            <td class="font-mono text-base font-bold">{{ $e->queue_code }}</td>
            <td>{{ $e->visit->patient->name }}<div class="text-xs text-base-content/60">{{ $e->visit->patient->mrn }}</div></td>
            <td>{{ $polis[$e->visit->poli] ?? $e->visit->poli }}</td>
            <td>{{ $e->created_at->format('H:i') }}</td>
            <td><span class="badge {{ ['waiting' => 'badge-ghost', 'called' => 'badge-warning', 'serving' => 'badge-info'][$e->status] ?? '' }}">{{ QueueEntry::STATUS[$e->status] }}</span>
                @if($e->room && $e->status !== 'waiting')<div class="text-xs text-base-content/60">{{ $e->room }}</div>@endif
                @if($e->skip_count)<div class="text-xs text-warning">Dilewati {{ $e->skip_count }}×</div>@endif</td>
            <td class="text-right"><div class="inline-flex flex-wrap justify-end gap-1">
                @if($e->status === 'waiting')
                    <form method="POST" action="{{ route('triage.call', $e) }}">@csrf<input type="hidden" name="room" value="{{ $room }}"><button class="btn btn-sm btn-outline">Panggil</button></form>
                @elseif($e->status === 'called')
                    <form method="POST" action="{{ route('triage.recall', $e) }}">@csrf<button class="btn btn-sm btn-ghost">Panggil Ulang</button></form>
                    <form method="POST" action="{{ route('triage.skip', $e) }}">@csrf<button class="btn btn-sm btn-ghost">Lewati</button></form>
                    <form method="POST" action="{{ route('triage.start', $e) }}">@csrf<button class="btn btn-sm btn-primary">Mulai Periksa</button></form>
                @elseif($e->status === 'serving')
                    <a href="{{ route('triage.form', $e) }}" class="btn btn-sm btn-primary">Lanjutkan triase</a>
                @endif
            </div></td>
        </tr>
    @empty
        <tr><td colspan="7" class="p-6 text-center text-base-content/60">Belum ada pasien di Antrian Triase.</td></tr>
    @endforelse
    </tbody>
</table>
</div>
<script>
    // Suara panggilan hanya keluar dari Layar Antrian di TV; halaman perawat cukup memperbarui daftar.
    setTimeout(function autoRefresh() {
        if (document.querySelector('form:focus-within')) return setTimeout(autoRefresh, 5000);
        location.reload();
    }, 15000);
</script>
@endsection

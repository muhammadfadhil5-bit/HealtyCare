@extends('layouts.app')
@section('title', 'Housekeeping')
@section('content')
@php $label = config('entities.rooms.fields.status.o'); $classes = config('entities.rooms.fields.class.o'); @endphp
<h1 class="mb-4 text-2xl font-semibold">Housekeeping</h1>
@if($errors->any())<div class="alert alert-error mb-4 text-sm" role="alert">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
@foreach(['cleaning' => 'Perlu dibersihkan', 'maintenance' => 'Perawatan'] as $st => $title)
<h2 class="mb-2 mt-4 font-semibold">{{ $title }} ({{ $rooms->where('status', $st)->count() }})</h2>
<div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
    @forelse($rooms->where('status', $st) as $r)
        <div class="rounded-xl bg-base-100 p-4 shadow" data-room="{{ $r->code }}">
            <div class="font-semibold">{{ $r->code }} · {{ $r->name }}</div><div class="text-sm text-base-content/70">{{ $classes[$r->class] ?? $r->class }} · {{ $label[$r->status] }}</div>
            <form method="POST" action="{{ route('housekeeping.update', [$r->id, $st === 'cleaning' ? 'cleaned' : 'maintenance_done']) }}" class="mt-3">@csrf<button class="btn btn-sm btn-primary w-full">{{ $st === 'cleaning' ? 'Selesai Dibersihkan' : 'Selesai Perawatan' }}</button></form>
        </div>
    @empty<p class="text-sm text-base-content/65">Tidak ada kamar.</p>@endforelse
</div>
@endforeach
<h2 class="mb-2 mt-6 font-semibold">Semua kamar</h2>
<div class="overflow-x-auto rounded-xl bg-base-100 shadow"><table class="table text-sm">
    <thead class="bg-base-200 text-base-content/65"><tr><th>Kamar</th><th>Kelas</th><th>Status</th><th>Tandai Perawatan</th></tr></thead>
    <tbody>@foreach($rooms as $r)<tr><td>{{ $r->code }} · {{ $r->name }}</td><td>{{ $classes[$r->class] ?? $r->class }}</td><td>{{ $label[$r->status] ?? $r->status }}</td>
        <td>@if(in_array($r->status, ['available', 'cleaning'], true))<form method="POST" action="{{ route('housekeeping.update', [$r->id, 'maintenance']) }}" class="flex gap-2">@csrf<input name="note" placeholder="Kerusakan, mis. AC bocor" aria-label="Kerusakan kamar {{ $r->code }}" class="input input-bordered input-xs w-48"><button class="btn btn-xs btn-outline">Tandai Perawatan</button></form>@endif</td></tr>@endforeach</tbody>
</table></div>
@endsection

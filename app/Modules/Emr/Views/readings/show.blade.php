@extends('layouts.app')
@section('title', 'Bacaan '.$o->exam_name)
@section('content')
@php $v = $o->visit; $p = $v->patient; $done = $o->status === 'done'; @endphp
<a href="{{ route('emr.index') }}" class="text-sm text-base-content/65">← Antrian Saya</a>
<h1 class="text-2xl font-semibold">Bacaan {{ $o->exam_name }}</h1>
<p class="mb-4 text-sm text-base-content/70">{{ $p->name }} · Lahir {{ $p->birth_date?->format('d/m/Y') }} · No. RM {{ $p->mrn }} · Tiket {{ $v->queue_code }}@if($o->corrected) · <span class="badge badge-sm badge-warning">Dikoreksi</span>@endif</p>
@if($errors->any())<div class="alert alert-error mb-4 text-sm" role="alert">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
<div class="grid gap-4 lg:grid-cols-2">
    <div class="bg-base-100 rounded-xl shadow p-4 text-sm">
        <h2 class="font-semibold mb-2">Gambar</h2>
        @forelse($o->images ?? [] as $i => $img)
            <figure class="border-t py-2">
                @if(preg_match('/\.(png|jpe?g|gif|webp)$/i', $img['name'] ?? ''))<a target="_blank" href="{{ route('radiology.image', [$o, $i]) }}"><img src="{{ route('radiology.image', [$o, $i]) }}" alt="{{ $img['name'] }}" class="max-h-96 w-full rounded bg-black object-contain"></a>@endif
                <figcaption><a class="link" target="_blank" href="{{ route('radiology.image', [$o, $i]) }}">{{ $img['name'] }}</a></figcaption>
            </figure>
        @empty<p class="text-base-content/60">Tidak ada gambar.</p>@endforelse
        <p class="mt-3"><span class="text-base-content/65">Catatan klinis:</span> {{ $v->consultation?->assessment ?: '—' }}</p>
    </div>
    <form method="POST" action="{{ $done ? route('emr.readings.correct', $o) : route('emr.readings.store', $o) }}" class="bg-base-100 rounded-xl shadow p-4 text-sm space-y-3">@csrf
        <label class="block"><span class="font-medium">Temuan</span><textarea name="findings" rows="5" class="textarea textarea-bordered w-full">{{ old('findings', $o->findings) }}</textarea></label>
        <label class="block"><span class="font-medium">Kesan</span><textarea name="impression" rows="3" class="textarea textarea-bordered w-full">{{ old('impression', $o->impression) }}</textarea></label>
        @if($done)
            <label class="block"><span class="font-medium">Alasan koreksi</span><input name="reason" value="{{ old('reason') }}" class="input input-bordered w-full"></label>
            <button class="btn btn-warning w-full">Koreksi Bacaan</button>
            <p class="text-xs text-base-content/60">Dibaca {{ $o->read_by_name }} · {{ $o->read_at?->format('d/m/Y H.i') }}</p>
        @else
            <button class="btn btn-primary w-full">Simpan Bacaan</button>
        @endif
    </form>
</div>
@endsection

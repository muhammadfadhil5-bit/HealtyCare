@extends('layouts.app')
@section('title', 'Pemeriksaan Radiologi '.$o->visit->queue_code)
@section('content')
@php $v = $o->visit; $p = $v->patient; $c = $v->consultation; @endphp
<a href="{{ route('radiology.index') }}" class="text-sm text-base-content/65">← Antrian Radiologi</a>
<h1 class="text-2xl font-semibold"><span class="font-mono text-primary">{{ $v->queue_code }}</span> {{ $p->name }}</h1>
<p class="mb-4 text-sm text-base-content/70">Lahir {{ $p->birth_date?->format('d/m/Y') }} · No. RM {{ $p->mrn }} · {{ config("erp.payers.{$v->payer_type}") }} · <span class="badge badge-sm">{{ $o->status_label }}</span></p>
@if($errors->any())<div class="alert alert-error mb-4 text-sm" role="alert"><ul class="list-disc pl-5">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
<div class="grid gap-4 lg:grid-cols-2">
    <div class="bg-base-100 rounded-xl shadow p-4 text-sm space-y-1">
        <h2 class="font-semibold mb-2">Order</h2>
        <p><span class="text-base-content/65">Pemeriksaan:</span> {{ $o->exam_name }}</p>
        <p><span class="text-base-content/65">Dokter pengirim:</span> {{ $o->doctor_name }}</p>
        <p><span class="text-base-content/65">Catatan klinis:</span> {{ $c?->assessment ?: '—' }}</p>
        @if($o->scheduled_at)<p><span class="text-base-content/65">Jadwal:</span> {{ $o->scheduled_at->format('d/m/Y H.i') }}</p>@endif
        @if($o->started_at)<p><span class="text-base-content/65">Mulai:</span> {{ $o->started_at->format('d/m/Y H.i') }} oleh {{ $o->started_by_name }}</p>@endif

        @if($o->status === 'awaiting_payment')
            <div class="alert alert-warning mt-3">Order belum dibayar. Arahkan pasien ke kasir dulu.</div>
        @elseif(in_array($o->status, ['awaiting_exam', 'scheduled']))
            <form method="POST" action="{{ route('radiology.start', $o) }}" class="mt-3 space-y-2">@csrf
                <label class="flex items-start gap-2"><input type="checkbox" name="identity_confirmed" value="1" class="checkbox checkbox-sm mt-0.5"> Nama dan tanggal lahir sudah dikonfirmasi ke pasien</label>
                <button class="btn btn-primary w-full">Mulai Pemeriksaan</button>
            </form>
            <form method="POST" action="{{ route('radiology.schedule', $o) }}" class="mt-3 flex flex-wrap items-end gap-2">@csrf
                <label class="flex-1"><span class="text-base-content/65">Jadwalkan (bila tidak hari ini)</span><input type="datetime-local" name="scheduled_at" class="w-full border rounded-lg px-3 py-2"></label>
                <button class="btn btn-outline">Jadwalkan</button>
            </form>
        @endif
        @if(in_array($o->status, ['awaiting_payment', 'awaiting_exam', 'scheduled']))
            <details class="mt-3"><summary class="cursor-pointer text-error">Batalkan Order</summary>
                <form method="POST" action="{{ route('radiology.cancel', $o) }}" class="mt-2 flex gap-2">@csrf<input name="reason" class="flex-1 border rounded-lg px-3 py-2" placeholder="Alasan pembatalan"><button class="btn btn-sm btn-error btn-outline">Batalkan</button></form>
            </details>
        @endif
    </div>
    <div class="bg-base-100 rounded-xl shadow p-4 text-sm">
        <h2 class="font-semibold mb-2">Gambar</h2>
        @forelse($o->images ?? [] as $i => $img)
            <div class="border-t py-1.5"><a class="link" target="_blank" href="{{ route('radiology.image', [$o, $i]) }}">{{ $img['name'] }}</a> <span class="text-xs text-base-content/60">{{ \Illuminate\Support\Carbon::parse($img['at'])->format('H.i') }} · {{ $img['by'] }}</span></div>
        @empty<p class="text-base-content/60">Belum ada gambar.</p>@endforelse
        @if($o->status === 'in_exam')
            <form method="POST" action="{{ route('radiology.upload', $o) }}" enctype="multipart/form-data" class="mt-3 flex flex-wrap gap-2">@csrf
                <input type="file" name="images[]" multiple accept=".jpg,.jpeg,.png,.pdf" class="file-input file-input-bordered file-input-sm flex-1"><button class="btn btn-sm btn-outline">Unggah Gambar</button>
            </form>
            <form method="POST" action="{{ route('radiology.ready', $o) }}" class="mt-3">@csrf<button class="btn btn-primary w-full">Gambar Siap</button></form>
        @endif
        @if($o->status === 'done')
            <h2 class="font-semibold mt-4 mb-1">Bacaan</h2>
            <p><span class="text-base-content/65">Temuan:</span> {{ $o->findings }}</p>
            <p><span class="text-base-content/65">Kesan:</span> {{ $o->impression }}</p>
            <p class="text-xs text-base-content/60">{{ $o->read_by_name }} · {{ $o->read_at?->format('d/m/Y H.i') }}@if($o->corrected) · Dikoreksi @endif</p>
            <a target="_blank" class="btn btn-sm btn-outline mt-2" href="{{ route('radiology.print', $o) }}">Cetak hasil</a>
        @endif
    </div>
</div>
@endsection

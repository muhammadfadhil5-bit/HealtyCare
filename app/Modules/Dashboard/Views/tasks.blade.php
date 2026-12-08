@extends('layouts.app')
@section('title', 'Tugas Saya')
@section('content')
<x-page-header title="Tugas Saya" subtitle="Semua serah terima dari departemen lain yang menunggu Anda. Yang lewat batas waktu tampil merah di atas." />
<div class="space-y-2" data-tasks>
@forelse($rows as $h)
    <a href="{{ $h->url ?? '#' }}" class="flex flex-wrap items-center gap-3 rounded-xl bg-base-100 p-4 shadow-sm hover:shadow-md {{ $h->overdue ? 'ring-2 ring-error' : '' }}" @if($h->overdue) data-overdue @endif>
        <span class="badge {{ $h->overdue ? 'badge-error' : 'badge-ghost' }}">{{ $h->type }}</span>
        <div class="min-w-0 flex-1"><div class="font-medium {{ $h->overdue ? 'text-error' : '' }}">{{ $h->title }}</div>
            <div class="text-xs text-base-content/65">Dari {{ $h->from_dept ?? '—' }} · masuk {{ \Illuminate\Support\Carbon::parse($h->created_at)->translatedFormat('j M Y H:i') }}@if($h->due_at) · batas {{ \Illuminate\Support\Carbon::parse($h->due_at)->translatedFormat('j M Y') }}@endif</div></div>
        @if($h->amount)<div class="font-semibold tabular-nums">Rp{{ number_format((float) $h->amount, 0, ',', '.') }}</div>@endif
        @if($h->overdue)<span class="badge badge-error">Lewat batas</span>@endif
    </a>
@empty<div class="rounded-xl bg-base-100 p-6 text-base-content/65 shadow-sm">Tidak ada tugas yang menunggu Anda.</div>@endforelse
</div>
@endsection

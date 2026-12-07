@extends('layouts.app')
@section('title', 'Booking Hari Ini')
@section('content')
@php use App\Models\Booking; @endphp
<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <div>
        <h1 class="text-2xl font-semibold">{{ $showAll ? 'Semua booking' : 'Booking hari ini' }}</h1>
        <p class="text-sm text-base-content/65">{{ $showAll ? 'Semua tanggal' : today()->translatedFormat('l, d F Y') }} · cabang ini saja</p>
    </div>
    <div class="flex gap-2">
        <a href="{{ route('bookingdesk.index', array_filter(['q' => $q, 'all' => $showAll ? null : 1])) }}" class="btn btn-ghost">{{ $showAll ? 'Hanya hari ini' : 'Lihat semua tanggal' }}</a>
        <a href="{{ route('patients.index') }}" class="btn btn-outline">Pendaftaran Baru (walk-in)</a>
    </div>
</div>
@if($errors->any())<div class="alert alert-error mb-4">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
<form method="GET" class="mb-4 flex gap-2 erp-search">
    @if($showAll)<input type="hidden" name="all" value="1">@endif
    <input name="q" value="{{ $q }}" aria-label="Cari kode booking, nama, atau NIK" class="input input-bordered w-full max-w-lg" placeholder="Kode booking, nama, atau NIK">
    <button class="btn btn-primary">Cari</button>
</form>

@if($notice)
    <div class="alert {{ $notice['type'] === 'not_found' ? 'alert-warning' : 'alert-info' }} mb-4" role="status">
        <div class="flex-1">
            <div>{{ $notice['text'] }}</div>
            @if($notice['booking'])<div class="mt-1 text-sm">{{ $notice['booking']->patient_name }} · {{ $notice['booking']->booking_code }} · <span class="badge badge-sm">{{ Booking::STATUSES[$notice['booking']->status] ?? $notice['booking']->status }}</span></div>@endif
        </div>
        <div class="flex gap-2">
            @if($notice['booking'])<button type="button" class="btn btn-sm" disabled>Check-in</button>@endif
            <a href="{{ route('patients.index') }}" class="btn btn-sm btn-primary">Pendaftaran Baru</a>
        </div>
    </div>
@endif

<div class="space-y-3">
@forelse($bookings as $b)
<article class="bg-base-100 rounded-xl shadow p-4 text-sm">
    <div class="flex flex-wrap items-start justify-between gap-3"><div>
        <div class="font-semibold text-base">{{ $b->patient_name }} <span class="font-normal text-base-content/65">· {{ $b->booking_code ?: $b->id }}</span></div>
        <div class="mt-1 flex flex-wrap items-center gap-2"><span class="badge {{ Booking::BADGES[$b->status] ?? 'badge-neutral' }}">{{ Booking::STATUSES[$b->status] ?? ucfirst($b->status) }}</span><span>{{ $b->visit_date->format('d M Y') }}{{ $b->visit_time ? ' · '.$b->visit_time : '' }}</span></div>
        <div class="text-base-content/75">{{ $b->poli ? ($polis[$b->poli] ?? $b->poli) : config("erp.services.{$b->service}.label", $b->service) }}{{ $b->doctor_name ? ' · '.$b->doctor_name : '' }} · {{ $b->phone }}</div>
        <div class="text-base-content/65">Lahir {{ $b->birth_date?->format('d M Y') ?: '—' }} · {{ $b->identity_type ?: 'Identitas lama' }} {{ $b->identity_number ?: $b->nik }}</div>
        @if($b->complaint)<div class="mt-2">Keluhan: {{ $b->complaint }}</div>@endif
        @if($b->status === 'dipesan')<div class="mt-2 text-warning">Booking belum diterima cabang (menunggu sinkronisasi). Check-in belum bisa dilakukan.</div>@endif
        @if(! $b->visit_date->isToday() && in_array($b->status, ['dipesan', 'diterima'], true))<div class="mt-2 text-base-content/65">Check-in hanya pada tanggal booking ({{ $b->visit_date->translatedFormat('d F Y') }}).</div>@endif
    </div><div class="flex flex-wrap gap-2">
        @if($b->visit_id)
            <a href="{{ route('visits.show', $b->visit_id) }}" class="btn btn-outline btn-square" title="Lihat kunjungan" aria-label="Lihat kunjungan"><x-menu-icon name="eye" /><span class="sr-only">Lihat kunjungan</span></a>
        @elseif($b->status === 'hadir' && $b->visit_date->isToday())
            <a href="{{ route('bookingdesk.register.form', $b) }}" class="btn btn-primary">Jadikan Kunjungan</a>
        @else
            @php $canCheckIn = $b->status === 'diterima' && $b->visit_date->isToday(); @endphp
            <form method="POST" action="{{ route('bookingdesk.checkin', $b) }}">@csrf<button class="btn btn-primary" @disabled(! $canCheckIn)>Check-in</button></form>
        @endif
        @if(! $b->visit_id && in_array($b->status, ['dipesan', 'diterima'], true))
        <x-risk-dialog :id="'cancel-booking-'.$b->id" :action="route('bookingdesk.cancel', $b)" title="Batalkan booking?" :summary="$b->booking_code ?: $b->patient_name" trigger="Batalkan" submit="Batalkan" />@endif
    </div></div>
</article>
@empty
    @unless($notice)<div class="rounded-xl bg-base-100 p-6 text-base-content/65">{{ $showAll ? 'Belum ada booking di cabang ini.' : 'Belum ada booking untuk hari ini di cabang ini.' }}</div>@endunless
@endforelse
</div>
<x-pagination :items="$bookings" label="booking" />
@endsection

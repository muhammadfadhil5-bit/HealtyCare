@extends('layouts.app')
@section('title', 'Kunjungan '.$visit->queue_code)
@section('content')
@php use App\Models\Visit; use App\Models\QueueEntry; @endphp
<a href="{{ route('queue.index') }}" class="link link-primary text-sm">← Pendaftaran & Antrian</a>
<div class="mt-2 mb-5 flex flex-wrap items-start justify-between gap-4">
    <div>
        <h1>Kunjungan {{ $visit->patient->name }}</h1>
        <p class="text-sm text-base-content/70">{{ $visit->patient->mrn }} · {{ $polis[$visit->poli] ?? $visit->poli }} · {{ $visit->visit_date->translatedFormat('d F Y') }}</p>
    </div>
    <div class="text-right">
        <div class="text-xs uppercase tracking-wider text-base-content/60">Nomor antrian</div>
        <div class="font-mono text-5xl font-bold leading-none">{{ $visit->queue_code }}</div>
        <span class="badge mt-2 {{ in_array($visit->status, ['triage_waiting', 'in_triage'], true) ? 'badge-info' : ($visit->status === 'cancelled' ? 'badge-error' : 'badge-success') }}">{{ Visit::STATUS[$visit->status] ?? $visit->status }}</span>
    </div>
</div>
@if($errors->any())<div class="alert alert-error mb-4">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
@if(session('warning'))<div class="alert alert-warning mb-4" role="status">{{ session('warning') }}</div>@endif

{{-- Tiket: dicetak otomatis sekali setelah kunjungan dibuat. Gagal cetak tidak membatalkan kunjungan. --}}
<div id="ticket-failed" class="alert alert-warning mb-4 hidden" role="alert">
    Tiket gagal dicetak. Sebutkan nomor antrian {{ $visit->queue_code }} ke pasien, lalu klik Cetak Tiket setelah printer siap.
</div>

<div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
    <section class="bg-base-100 rounded-xl shadow p-4 lg:col-span-2">
        <h2 class="erp-section-title mb-3">Data kunjungan</h2>
        <dl class="grid grid-cols-1 gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
            <div><dt class="text-base-content/60">Dokter</dt><dd class="font-medium">{{ $visit->doctor?->name ?? ($visit->registration_data['doctor_name'] ?? '—') }}</dd></div>
            <div><dt class="text-base-content/60">Dibuat</dt><dd class="font-medium">{{ $visit->created_at->format('d/m/Y H:i') }}</dd></div>
            <div><dt class="text-base-content/60">Asal</dt><dd class="font-medium">@if($visit->booking)Booking {{ $visit->booking->booking_code }} <span class="badge badge-sm">{{ \App\Models\Booking::STATUSES[$visit->booking->status] ?? $visit->booking->status }}</span>@else Walk-in @endif</dd></div>
            <div><dt class="text-base-content/60">Keluhan</dt><dd class="font-medium">{{ $visit->complaint ?: '—' }}</dd></div>
            @if($visit->cancel_reason)<div class="sm:col-span-2"><dt class="text-base-content/60">Alasan batal</dt><dd class="font-medium text-error">{{ $visit->cancel_reason }}</dd></div>@endif
        </dl>

        <h3 class="mt-5 mb-2 font-semibold">Perjalanan antrian</h3>
        <ol class="space-y-2 text-sm">
            @forelse($visit->queueEntries as $entry)
                <li class="flex flex-wrap items-center gap-2"><span class="w-20 font-medium">{{ QueueEntry::STAGES[$entry->stage] ?? $entry->stage }}</span><span class="badge badge-sm">{{ QueueEntry::STATUS[$entry->status] ?? $entry->status }}</span>
                    <span class="text-base-content/60">{{ $entry->created_at->format('H:i') }}{{ $entry->room ? ' · '.$entry->room : '' }}{{ $entry->skip_count ? ' · dilewati '.$entry->skip_count.'×' : '' }}</span></li>
            @empty<li class="text-base-content/60">Kunjungan ini dibuat sebelum antrian per tahap.</li>@endforelse
        </ol>
        @if($visit->triage_data)
            <h3 class="mt-5 mb-2 font-semibold">Hasil triase</h3>
            <p class="text-sm">TD {{ $visit->triage_data['td'] ?? '—' }} · Nadi {{ $visit->triage_data['nadi'] ?? '—' }} · RR {{ $visit->triage_data['rr'] ?? '—' }} · Suhu {{ $visit->triage_data['suhu'] ?? '—' }} · SpO₂ {{ $visit->triage_data['spo2'] ?? '—' }} · BB {{ $visit->triage_data['bb'] ?? '—' }} · TB {{ $visit->triage_data['tb'] ?? '—' }}</p>
            <p class="text-sm text-base-content/60">oleh {{ $visit->triage_data['nurse_name'] ?? '—' }}</p>
        @endif
    </section>

    <div class="space-y-4">
        <section class="bg-base-100 rounded-xl shadow p-4">
            <h2 class="erp-section-title mb-2">Tiket</h2>
            <p class="mb-3 text-sm text-base-content/70">Dicetak {{ $visit->ticket_print_count }} kali.</p>
            <a href="{{ route('visits.ticket', $visit) }}" target="_blank" rel="noopener" class="btn btn-outline w-full" data-print-ticket>Cetak Tiket</a>
        </section>

        <section class="bg-base-100 rounded-xl shadow p-4">
            <h2 class="erp-section-title mb-2">Penjamin</h2>
            <p class="text-sm"><span class="font-medium">{{ $payers[$visit->payer_type] ?? $visit->payer_type }}</span>@if($visit->payer_requested) <span class="badge badge-warning badge-sm">sementara</span>@endif</p>
            @if($visit->payer_requested)
                <p class="mt-2 text-sm">Penjamin asal: <span class="font-medium">{{ $payers[$visit->payer_requested] ?? $visit->payer_requested }}</span> · <span class="badge badge-sm {{ $visit->payer_status === 'verified' ? 'badge-success' : ($visit->payer_status === 'rejected' ? 'badge-error' : 'badge-warning') }}">{{ Visit::PAYER_STATUS[$visit->payer_status] ?? 'Belum dicek' }}</span></p>
                @if($visit->payer_status === 'pending')
                    <form method="POST" action="{{ route('visits.payer.verify', $visit) }}" class="mt-3 space-y-2">@csrf
                        <input name="payer_note" class="input input-bordered input-sm w-full" placeholder="Catatan hasil cek (opsional)">
                        <div class="flex gap-2"><button name="result" value="verified" class="btn btn-sm btn-success flex-1">Terverifikasi</button><button name="result" value="rejected" class="btn btn-sm btn-outline btn-error flex-1">Ditolak</button></div>
                    </form>
                @endif
                <form method="POST" action="{{ route('visits.payer.switch', $visit) }}" class="mt-3">@csrf<button class="btn btn-primary w-full" @disabled($visit->payer_status !== 'verified' || $visit->status === 'cancelled')>Ganti Penjamin</button></form>
            @endif
            @if($visit->payer_note)<p class="mt-2 text-xs text-base-content/60">{{ $visit->payer_note }}</p>@endif
        </section>

        @if(in_array($visit->status, ['triage_waiting', 'registered'], true))
        <section class="bg-base-100 rounded-xl shadow p-4">
            <x-risk-dialog :id="'cancel-visit-'.$visit->id" :action="route('visits.cancel', $visit)" reason-name="cancel_reason" title="Batalkan kunjungan?" :summary="$visit->queue_code.' · '.$visit->patient->name" trigger="Batalkan Kunjungan" submit="Batalkan" />
        </section>
        @endif
    </div>
</div>

@if(session('print_ticket'))
<script>
    // Cetak tiket otomatis sekali. Bila jendela cetak diblokir/gagal, kunjungan tetap tersimpan.
    (() => {
        const win = window.open(@json(route('visits.ticket', ['visit' => $visit, 'auto' => 1])), 'ticket-{{ $visit->id }}', 'width=420,height=640');
        if (!win) document.getElementById('ticket-failed').classList.remove('hidden');
    })();
</script>
@endif
@endsection

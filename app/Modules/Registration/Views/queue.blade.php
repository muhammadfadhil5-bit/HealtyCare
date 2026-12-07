@extends('layouts.app')
@section('title', 'Antrian')
@section('content')
<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <h1 class="text-2xl font-semibold">Pendaftaran & Antrian</h1>
    <a href="{{ route('patients.create') }}" class="btn btn-primary">+ Pasien baru</a>
</div>
@if($errors->any())<div class="alert alert-error mb-4">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
<div class="mb-3 flex justify-end">
    <form method="GET" action="{{ route('queue.index') }}" class="flex w-full flex-col gap-2 sm:w-auto sm:flex-row">
        <label><span class="sr-only">Tanggal</span><input aria-label="Tanggal" type="date" name="date" value="{{ $filters['date'] ?? '' }}" class="input input-bordered input-sm min-h-11 w-full sm:w-40" onchange="this.form.submit()"></label>
        <label><span class="sr-only">Poli</span><select aria-label="Poli" name="poli" class="select select-bordered select-sm min-h-11 w-full sm:w-40" onchange="this.form.submit()"><option value="">Semua poli</option>@foreach($polis as $key => $label)<option value="{{ $key }}" @selected(($filters['poli'] ?? '') === $key)>{{ $label }}</option>@endforeach</select></label>
        <label><span class="sr-only">Status</span><select aria-label="Status" name="status" class="select select-bordered select-sm min-h-11 w-full sm:w-40" onchange="this.form.submit()"><option value="">Semua status</option>@foreach(\App\Models\Visit::STATUS as $key => $label)<option value="{{ $key }}" @selected(($filters['status'] ?? '') === $key)>{{ $label }}</option>@endforeach</select></label>
    </form>
</div>
@if(session('warning'))<div class="alert alert-warning mb-4" role="status">{{ session('warning') }}</div>@endif
<div class="bg-base-100 rounded-xl shadow overflow-x-auto"><table class="w-full text-sm table">
    <thead class="bg-base-200 text-left text-base-content/65"><tr><th class="p-3">Tiket</th><th>Pasien</th><th>Poli</th><th>Daftar</th><th>Status</th><th>Aksi</th></tr></thead>
    @php($badge = ['triage_waiting' => 'badge-info', 'in_triage' => 'badge-primary', 'registered' => 'badge-primary', 'in_exam' => 'badge-primary', 'done' => 'badge-success', 'cancelled' => 'badge-error', 'no_show' => 'badge-ghost'])
    @forelse($visits as $v)
        <tr class="border-t">
            <td class="p-3 font-mono"><a href="{{ route('visits.show', $v) }}" class="link link-hover text-base font-semibold">{{ $v->queue_code }}</a></td>
            <td><div class="font-medium">{{ $v->patient->name }}</div>
                <div class="text-xs text-base-content/65">{{ config("erp.payers.{$v->payer_type}") }}@if($v->payer_requested) <span class="text-warning">(sementara · {{ config("erp.payers.{$v->payer_requested}") }} {{ \App\Models\Visit::PAYER_STATUS[$v->payer_status] ?? '' }})</span>@endif</div></td>
            <td>{{ $polis[$v->poli] ?? $v->poli }}</td>
            <td class="tabular-nums">{{ $v->created_at?->format('H.i') }}</td>
            <td><span class="badge whitespace-nowrap {{ $badge[$v->status] ?? 'badge-ghost' }}">{{ \App\Models\Visit::STATUS[$v->status] ?? $v->status }}</span>
                @if($v->cancel_reason)<div class="mt-1 text-xs text-base-content/65">{{ $v->cancel_reason }}</div>@endif</td>
            <td>
                @if($v->status === 'triage_waiting')
                    <div class="flex flex-nowrap items-center gap-1 whitespace-nowrap">
                        <a href="{{ route('visits.ticket', $v) }}?auto=1" target="_blank" class="btn btn-ghost btn-sm">Tiket</a>
                        <x-risk-dialog :id="'cancel-visit-'.$v->id" :action="route('visits.cancel', $v)" reason-name="cancel_reason" reason-label="Alasan pembatalan" empty-message="Isi alasan pembatalan." title="Batalkan kunjungan?" :summary="$v->queue_code.' · '.$v->patient->name.'. Data kunjungan tetap tersimpan.'" trigger="Batal" submit="Batalkan" trigger-class="btn btn-ghost btn-sm text-error" />
                        <button type="button" class="btn btn-ghost btn-sm text-error" onclick="document.getElementById('noshow-{{ $v->id }}').showModal()">Tidak hadir</button>
                        <dialog id="noshow-{{ $v->id }}" class="modal modal-bottom sm:modal-middle"><div class="modal-box">
                            <h2 class="erp-section-title">Tandai tidak hadir?</h2>
                            <p class="mt-2 text-base-content/75">{{ $v->queue_code }} · {{ $v->patient->name }} keluar dari antrean panggil.</p>
                            <form method="POST" action="{{ route('visits.noshow', $v) }}" class="modal-action">@csrf
                                <button type="button" class="btn btn-outline" onclick="this.closest('dialog').close()">Kembali</button>
                                <button class="btn btn-error">Tidak hadir</button>
                            </form></div><form method="dialog" class="modal-backdrop"><button aria-label="Kembali">Kembali</button></form></dialog>
                    </div>
                @elseif($v->status === 'registered')
                    <div class="flex flex-nowrap items-center gap-1 whitespace-nowrap"><span class="text-base-content/70">Menunggu dokter</span>
                        <x-risk-dialog :id="'cancel-visit-'.$v->id" :action="route('visits.cancel', $v)" reason-name="cancel_reason" reason-label="Alasan pembatalan" empty-message="Isi alasan pembatalan." title="Batalkan kunjungan?" :summary="$v->queue_code.' · '.$v->patient->name.'. Data kunjungan tetap tersimpan.'" trigger="Batal" submit="Batalkan" trigger-class="btn btn-ghost btn-sm text-error" /></div>
                @else
                    <span class="text-base-content/70">{{ $v->locationLabel() }}</span>
                @endif
            </td>
        </tr>
    @empty
        <tr><td class="p-4 text-base-content/65" colspan="6">Belum ada antrian.</td></tr>
    @endforelse
</table></div>
<x-pagination :items="$visits" label="kunjungan" />
@endsection

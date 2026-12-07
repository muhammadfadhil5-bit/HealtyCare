@extends('layouts.app')
@section('title', 'Rujukan')
@section('content')
@php $polis = \App\Core\Outlet\CurrentOutlet::polis(); @endphp
<div class="mb-4 flex flex-wrap items-center gap-2">
    <h1 class="mr-auto text-xl font-semibold">Rujukan</h1>
    @foreach(\App\Modules\Registration\Http\ReferralController::FILTERS as $k => $l)
        <a href="{{ route('referrals.index', ['f' => $k]) }}" class="btn btn-sm {{ $f === $k ? 'btn-primary' : 'btn-ghost' }}">{{ $l }}</a>
    @endforeach
</div>
@if($errors->any())<div class="alert alert-error mb-4 text-sm" role="alert"><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
<div class="overflow-x-auto rounded-xl bg-base-100 shadow"><table class="table text-sm">
    <thead class="bg-base-200 text-base-content/65"><tr><th>Tiket</th><th>Pasien</th><th>Jenis</th><th>Tujuan</th><th>Dokter</th><th>Status</th><th>Aksi</th></tr></thead>
    <tbody>@forelse($list as $r)
        <tr data-referral-row="{{ $r->id }}">
            <td class="font-mono font-semibold">{{ $r->visit->queue_code }}<div class="font-sans text-xs font-normal text-base-content/65">{{ $r->created_at->format('d/m H.i') }}</div></td>
            <td>{{ $r->patient->name }}<div class="text-xs text-base-content/65">{{ $r->patient->mrn }} · {{ config('erp.payers.'.$r->payer_type) }}</div></td>
            <td>{{ \App\Models\Referral::KIND[$r->kind] }}</td>
            <td>{{ $r->target() }}@if($r->urgency)<div class="text-xs">{{ \App\Models\Referral::URGENCY[$r->urgency] }}</div>@endif</td>
            <td>{{ $r->doctor?->name }}</td>
            <td>{{ \App\Models\Referral::STATUS[$r->status] }}@if($r->bpjs_no)<div class="text-xs">No. BPJS {{ $r->bpjs_no }}</div>@endif</td>
            <td class="min-w-64">
                @if($r->kind === 'internal' && $r->status === 'ready')
                    <form method="POST" action="{{ route('referrals.register', $r) }}">@csrf<button class="btn btn-sm btn-primary">Daftarkan ke Poli Tujuan</button></form>
                @elseif($r->status === 'awaiting_bpjs' || ($r->payer_type === 'bpjs' && ! $r->bpjs_no && $r->kind === 'keluar'))
                    {{-- PT-1 belum diputuskan: sementara diinput manual dari aplikasi PCare. --}}
                    <form method="POST" action="{{ route('referrals.bpjs', $r) }}" class="flex gap-1">@csrf<input name="bpjs_no" placeholder="No. rujukan BPJS" aria-label="Nomor rujukan BPJS" class="input input-bordered input-sm w-40"><button class="btn btn-sm">Simpan</button></form>
                @elseif($r->status === 'awaiting_payment')
                    <span class="text-base-content/65">Tagihan belum lunas. Arahkan pasien ke kasir.</span>
                @elseif(in_array($r->status, \App\Models\Referral::HANDABLE, true))
                    <details><summary class="btn btn-sm btn-primary">{{ $r->status === 'needs_revision' ? 'Serahkan Revisi' : 'Serahkan & Cetak' }}</summary>
                        <form method="POST" action="{{ route('referrals.handover', $r) }}" class="mt-2 grid gap-2 rounded-lg border border-base-300 p-2" data-picker>@csrf
                            <label class="form-control flex flex-col gap-1"><span class="label-text">Nomor tiket (ketik ulang / pindai)</span><input name="ticket" required class="input input-bordered input-sm w-full" autocomplete="off"></label>
                            <label class="form-control flex flex-col gap-1"><span class="label-text">Tanggal lahir pasien (tanyakan ke pengambil)</span><input type="date" name="birth_date" required class="input input-bordered input-sm w-full"></label>
                            <fieldset class="flex gap-3"><legend class="label-text">Pengambil</legend>
                                <label class="flex items-center gap-1"><input type="radio" name="picker" value="pasien" class="radio radio-sm" checked onchange="this.form.querySelector('[data-family]').hidden = true"> Pasien</label>
                                <label class="flex items-center gap-1"><input type="radio" name="picker" value="keluarga" class="radio radio-sm" onchange="this.form.querySelector('[data-family]').hidden = false"> Keluarga</label></fieldset>
                            <div data-family hidden class="grid grid-cols-2 gap-2"><input name="picker_name" placeholder="Nama pengambil" aria-label="Nama pengambil" class="input input-bordered input-sm"><input name="picker_relation" placeholder="Hubungan, mis. kakak" aria-label="Hubungan dengan pasien" class="input input-bordered input-sm"></div>
                            <button class="btn btn-sm btn-primary">{{ $r->status === 'needs_revision' ? 'Serahkan Revisi' : 'Serahkan & Cetak' }}</button>
                        </form></details>
                @endif
                @if($r->original_printed_at)
                    <form method="POST" action="{{ route('referrals.copy', $r) }}" class="mt-1">@csrf<button class="btn btn-sm btn-ghost">Cetak Salinan</button></form>
                @endif
            </td>
        </tr>
    @empty<tr><td colspan="7" class="text-base-content/65">Tidak ada rujukan.</td></tr>@endforelse</tbody>
</table></div>
@endsection

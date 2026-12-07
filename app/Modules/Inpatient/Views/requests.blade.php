@extends('layouts.app')
@section('title', 'Permintaan Kamar')
@section('content')
@include('inpatient::_nav', ['title' => 'Permintaan Kamar'])
@php $cls = \App\Core\Inpatient\InpatientService::classes(); $rp = fn ($n) => 'Rp'.number_format((float) $n, 0, ',', '.'); @endphp
<h2 class="mb-2 font-semibold">Menunggu ({{ $waiting->count() }})</h2>
<div class="space-y-3">
@forelse($waiting as $r)
    <div class="rounded-xl bg-base-100 p-4 shadow" data-request="{{ $r->id }}">
        <div class="flex flex-wrap items-center gap-2"><strong>{{ $r->patient->name }}</strong><span class="text-sm text-base-content/65">{{ $r->patient->mrn }}</span>
            <span class="badge badge-ghost">{{ \App\Models\RoomRequest::SOURCE[$r->source] }}</span>@if($r->late())<span class="badge badge-error">Terlambat</span>@endif
            <span class="ml-auto text-sm text-base-content/65">{{ $r->created_at->format('d/m H.i') }}</span></div>
        <div class="mt-1 text-sm">Kelas diminta: <strong>{{ $cls[$r->room_class] ?? $r->room_class }}</strong> · Penjamin: {{ config("erp.payers.{$r->payer_type}") }} · Dokter: {{ $r->doctor?->name ?? '—' }}@if($r->planned_at) · Rencana masuk {{ $r->planned_at->format('d/m H.i') }}@endif</div>
        <div class="text-sm">Alasan: {{ $r->reason }}</div>
        @if(in_array(auth()->user()->role, [...\App\Core\Inpatient\InpatientService::NURSES, 'outlet_admin', 'admin', 'owner'], true))
        <div class="mt-3 grid gap-3 md:grid-cols-2">
            <form method="POST" action="{{ route('inpatient.requests.accept', $r) }}" class="flex flex-wrap items-end gap-2">@csrf
                <label class="form-control flex grow flex-col gap-1"><span class="label-text text-xs">Kamar berstatus Siap</span>
                    <select name="room_id" class="select select-bordered select-sm w-full"><option value="">Pilih kamar…</option>
                        @foreach($ready->sortBy(fn ($x) => $x->class === $r->room_class ? 0 : 1) as $room)<option value="{{ $room->id }}">{{ $room->code }} · {{ $cls[$room->class] ?? $room->class }} · {{ $rp($room->rate_per_night) }}/malam{{ $room->class === $r->room_class ? '' : ' (kelas lain)' }}</option>@endforeach
                    </select></label>
                <button class="btn btn-sm btn-primary" @disabled($ready->isEmpty())>Terima</button>
            </form>
            <form method="POST" action="{{ route('inpatient.requests.reject', $r) }}" class="flex flex-wrap items-end gap-2">@csrf
                <label class="form-control flex grow flex-col gap-1"><span class="label-text text-xs">Alasan penolakan</span><input name="reject_reason" class="input input-bordered input-sm w-full" placeholder="{{ $ready->isEmpty() ? 'Tidak ada kamar Siap' : '' }}"></label>
                <button class="btn btn-sm btn-outline">Tolak</button>
            </form>
        </div>
        @endif
    </div>
@empty<p class="text-sm text-base-content/65">Tidak ada permintaan menunggu.</p>@endforelse
</div>

<h2 class="mb-2 mt-6 font-semibold">Diterima, menunggu check-in ({{ $accepted->count() }})</h2>
<div class="space-y-3">
@foreach($accepted as $r)
    @php $room = \App\Models\Entity::for('rooms')->newQuery()->find($r->room_id); $max = $classes[$room?->class]?->max_escorts ?? 1;
        $nominal = \App\Core\Inpatient\InpatientService::depositNominal($r); $paid = \App\Core\Inpatient\InpatientService::depositPaid($r->invoice_id); @endphp
    <div class="rounded-xl bg-base-100 p-4 shadow">
        <div class="flex flex-wrap items-center gap-2"><strong>{{ $r->patient->name }}</strong><span class="badge badge-ghost">{{ \App\Models\RoomRequest::SOURCE[$r->source] }}</span><span>Kamar <strong>{{ $room?->code }}</strong></span></div>
        <div class="mt-1 text-sm">Deposit: {{ $rp($paid) }} dari {{ $rp($nominal) }}
            @if($r->needsDepositBeforeCheckIn() && ! \App\Core\Inpatient\InpatientService::depositSettled($r))<span class="font-semibold text-error">· Belum lunas, wajib sebelum check-in</span>
            @elseif($r->payer_type === 'umum' && $r->source === 'igd' && ! \App\Core\Inpatient\InpatientService::depositSettled($r))<span class="text-warning">· Pasien IGD: paling lambat 24 jam setelah check-in</span>
            @elseif($r->payer_type !== 'umum')<span class="text-base-content/65">· Penjamin {{ config("erp.payers.{$r->payer_type}") }}, tanpa deposit</span>@endif</div>
        @if(in_array(auth()->user()->role, [...\App\Core\Inpatient\InpatientService::NURSES, 'outlet_admin', 'admin', 'owner'], true))
        <form method="POST" action="{{ route('inpatient.requests.checkin', $r) }}" class="mt-3 space-y-2">@csrf
            <div class="text-sm font-medium">Penunggu (maksimal {{ $max }} orang)</div>
            @for($i = 0; $i < max(1, $max); $i++)
                <div class="grid gap-2 md:grid-cols-3"><input name="escorts[{{ $i }}][name]" placeholder="Nama" aria-label="Nama penunggu {{ $i + 1 }}" class="input input-bordered input-sm w-full"><input name="escorts[{{ $i }}][relation]" placeholder="Hubungan" aria-label="Hubungan penunggu {{ $i + 1 }}" class="input input-bordered input-sm w-full"><input name="escorts[{{ $i }}][phone]" placeholder="Nomor HP" aria-label="HP penunggu {{ $i + 1 }}" class="input input-bordered input-sm w-full"></div>
            @endfor
            <div class="flex justify-end"><button class="btn btn-sm btn-primary">Check-in</button></div>
        </form>
        @endif
    </div>
@endforeach
</div>

@if($recent->isNotEmpty())
<h2 class="mb-2 mt-6 font-semibold">Terakhir diproses</h2>
<div class="overflow-x-auto rounded-xl bg-base-100 shadow"><table class="table text-sm"><tbody>@foreach($recent as $r)
    <tr><td>{{ $r->decided_at?->format('d/m H.i') }}</td><td>{{ $r->patient->name }}</td><td>{{ \App\Models\RoomRequest::SOURCE[$r->source] }}</td><td>{{ \App\Models\RoomRequest::STATUS[$r->status] }}</td><td>{{ $r->reject_reason }}</td></tr>
@endforeach</tbody></table></div>
@endif
@endsection

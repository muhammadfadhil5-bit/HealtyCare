@extends('layouts.app')
@section('title', 'Denah Kamar')
@section('content')
@include('inpatient::_nav', ['title' => 'Denah Kamar'])
@php $cls = \App\Core\Inpatient\InpatientService::classes(); $st = config('entities.rooms.fields.status.o'); $rp = fn ($n) => 'Rp'.number_format((float) $n, 0, ',', '.');
    $badge = ['available' => 'badge-success', 'occupied' => 'badge-info', 'cleaning' => 'badge-warning', 'maintenance' => 'badge-error']; @endphp
@if($classes->isEmpty() || $rooms->isEmpty())<div class="alert alert-warning mb-4 text-sm">Isi master kamar, kelas, dan tarif dulu sebelum rawat inap dipakai.</div>@endif
@foreach($cls as $code => $label)
    @continue($rooms->where('class', $code)->isEmpty())
    <h2 class="mb-2 mt-4 font-semibold">{{ $label }} <span class="text-sm font-normal text-base-content/65">· deposit {{ $rp($classes[$code]->deposit ?? 0) }} · maks. {{ $classes[$code]->max_escorts ?? 1 }} penunggu</span></h2>
    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        @foreach($rooms->where('class', $code) as $r)
            <div class="rounded-xl bg-base-100 p-3 shadow" data-room="{{ $r->code }}">
                <div class="flex items-center justify-between"><strong>{{ $r->code }}</strong><span class="badge {{ $badge[$r->status] ?? 'badge-ghost' }}">{{ $st[$r->status] ?? $r->status }}</span></div>
                <div class="text-sm text-base-content/70">{{ $r->name }} · {{ $rp($r->rate_per_night) }}/malam</div>
                @if($o = $occupants[$r->id] ?? null)<a class="link text-sm" href="{{ route('inpatient.show', $o) }}">{{ $o->patient->name }}</a>@endif
            </div>
        @endforeach
    </div>
@endforeach

@if(in_array(auth()->user()->role, ['outlet_admin', 'admin', 'owner'], true))
<form method="POST" action="{{ route('inpatient.classes.save') }}" class="mt-6 rounded-xl bg-base-100 p-4 shadow">@csrf
    <h2 class="mb-2 font-semibold">Master kelas kamar</h2>
    <div class="overflow-x-auto"><table class="table text-sm"><thead><tr><th>Kelas</th><th>Deposit</th><th>Maks. penunggu</th><th>Biaya penunggu / malam</th></tr></thead><tbody>
    @foreach($cls as $code => $label)<tr><td>{{ $label }}</td>
        <td><input name="classes[{{ $code }}][deposit]" value="{{ (float) ($classes[$code]->deposit ?? 0) }}" inputmode="numeric" aria-label="Deposit {{ $label }}" class="input input-bordered input-sm w-36"></td>
        <td><input name="classes[{{ $code }}][max_escorts]" value="{{ $classes[$code]->max_escorts ?? 1 }}" inputmode="numeric" aria-label="Maks. penunggu {{ $label }}" class="input input-bordered input-sm w-20"></td>
        <td><input name="classes[{{ $code }}][escort_fee]" value="{{ (float) ($classes[$code]->escort_fee ?? 0) }}" inputmode="numeric" aria-label="Biaya penunggu {{ $label }}" class="input input-bordered input-sm w-36"></td></tr>@endforeach
    </tbody></table></div>
    <div class="mt-2 flex justify-between"><a class="link text-sm" href="{{ route('entity.index', 'rooms') }}">Kelola daftar kamar & tarif</a><button class="btn btn-sm btn-primary">Simpan</button></div>
</form>
@endif
@endsection

@extends('layouts.app')
@section('title', 'Kalender Okupansi')
@section('content')
@include('inpatient::_nav', ['title' => 'Kalender Okupansi'])
@php $classes = \App\Core\Inpatient\InpatientService::classes(); $today = today()->toDateString(); @endphp
<form class="mb-3 flex flex-wrap items-end gap-2 text-sm">
    <label class="form-control flex flex-col gap-1"><span class="label-text">Mulai</span><input type="date" name="from" value="{{ $from->toDateString() }}" class="input input-bordered input-sm"></label>
    <label class="form-control flex flex-col gap-1"><span class="label-text">Rentang</span><select name="days" class="select select-bordered select-sm">@foreach([7, 14, 30] as $d)<option value="{{ $d }}" @selected($days === $d)>{{ $d }} hari</option>@endforeach</select></label>
    <button class="btn btn-sm">Tampilkan</button>
    <a class="btn btn-sm btn-ghost" href="{{ route('inpatient.calendar', ['from' => $from->copy()->subDays($days)->toDateString(), 'days' => $days]) }}">‹ Sebelumnya</a>
    <a class="btn btn-sm btn-ghost" href="{{ route('inpatient.calendar', ['from' => $from->copy()->addDays($days)->toDateString(), 'days' => $days]) }}">Berikutnya ›</a>
    <span class="ml-auto flex flex-wrap gap-2 text-xs"><span class="rounded bg-primary/20 px-2">Dirawat</span><span class="rounded bg-warning/30 px-2">Izin pulang / siap check-out</span><span class="rounded bg-base-300 px-2">Riwayat (sudah keluar)</span><span class="rounded border border-error/50 px-2">Perawatan</span></span>
</form>
<div class="overflow-x-auto rounded-xl bg-base-100 shadow"><table class="table table-xs text-xs" data-calendar>
    <thead class="bg-base-200"><tr><th class="sticky left-0 bg-base-200">Kamar</th>@foreach($dates as $d)<th class="text-center {{ $d->toDateString() === $today ? 'bg-primary/10' : '' }}">{{ $d->translatedFormat('D') }}<br>{{ $d->format('d/m') }}</th>@endforeach</tr></thead>
    <tbody>
    @foreach($rooms as $room)
        <tr><td class="sticky left-0 whitespace-nowrap bg-base-100 font-mono font-semibold {{ $room->status === 'maintenance' ? 'text-error' : '' }}">{{ $room->code }}<div class="font-sans font-normal text-base-content/60">{{ $classes[$room->class] ?? $room->class }}</div></td>
            @foreach($dates as $d)
                @php $cell = $grid[$room->id][$d->toDateString()] ?? null; @endphp
                @if($cell)
                    <td class="max-w-24 truncate {{ $cell['status'] === 'admitted' ? 'bg-primary/20' : (in_array($cell['status'], ['discharge_ok', 'ready_checkout'], true) ? 'bg-warning/30' : 'bg-base-300') }}" title="{{ $cell['name'] }}"><a href="{{ route('inpatient.show', $cell['admission']) }}">{{ $cell['name'] }}</a></td>
                @else
                    <td class="{{ $room->status === 'maintenance' && $d->toDateString() === $today ? 'border border-error/50' : '' }}"></td>
                @endif
            @endforeach</tr>
    @endforeach
    </tbody>
    <tfoot class="bg-base-200">
        @foreach($classes as $code => $label)
            @if(($capacity[$code] ?? 0) || isset($reserved[$code]))
            <tr><th class="sticky left-0 bg-base-200 font-normal">Rencana masuk {{ $label }}<div class="text-base-content/60">kapasitas {{ $capacity[$code] ?? 0 }}</div></th>
                @foreach($dates as $d)
                    @php
                        $n = $reserved[$code][$d->toDateString()] ?? 0;
                        $used = collect($grid)->filter(fn ($row, $rid) => isset($row[$d->toDateString()]) && $rooms->firstWhere('id', $rid)?->class === $code)->count();
                        $over = $n && ($used + $n) > ($capacity[$code] ?? 0);
                    @endphp
                    <td class="text-center {{ $over ? 'font-semibold text-error' : '' }}">@if($n){{ $n }}@if($over) ⚠@endif @endif</td>
                @endforeach</tr>
            @endif
        @endforeach
    </tfoot>
</table></div>
<p class="mt-2 text-xs text-base-content/65">Baris "Rencana masuk" menghitung permintaan & reservasi yang menunggu/diterima pada tanggal rencana masuk. Tanda ⚠ berarti terisi + rencana masuk melebihi jumlah kamar kelas itu.</p>
@endsection

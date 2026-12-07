@php
    $role = auth()->user()->role;
    $waitingCount = \App\Models\RoomRequest::where('outlet_id', \App\Core\Outlet\CurrentOutlet::id())->where('status', 'waiting')->count();
    $tabs = [['inpatient.index', 'Pasien Rawat Inap'], ['inpatient.requests', 'Permintaan Kamar'.($waitingCount ? " ($waitingCount)" : '')], ['inpatient.rooms', 'Denah Kamar'],
        ['inpatient.meds', 'Jadwal Obat'], ['inpatient.stock', 'Stok Ruangan'], ['inpatient.reservations', 'Reservasi'], ['inpatient.calendar', 'Kalender Okupansi'], ['inpatient.report', 'Laporan BOR/ALOS']];
@endphp
<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <h1 class="text-2xl font-semibold">{{ $title }}</h1>
    <div class="flex flex-wrap gap-1">@foreach($tabs as [$r, $l])<a href="{{ route($r) }}" class="btn btn-sm {{ request()->routeIs($r) ? 'btn-primary' : 'btn-ghost' }}">{{ $l }}</a>@endforeach</div>
</div>
@if($errors->any())<div class="alert alert-error mb-4 text-sm" role="alert"><ul class="list-disc pl-5">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

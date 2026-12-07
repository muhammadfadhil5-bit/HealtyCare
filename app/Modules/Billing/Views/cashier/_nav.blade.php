<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <h1 class="text-2xl font-semibold">{{ $title }}</h1>
    <div class="flex flex-wrap gap-2 text-sm">
        <a href="{{ route('billing.index') }}" class="btn btn-sm {{ request()->routeIs('billing.index', 'billing.show') ? 'btn-primary' : 'btn-ghost' }}">Daftar Tagihan</a>
        <a href="{{ route('billing.history') }}" class="btn btn-sm {{ request()->routeIs('billing.history') ? 'btn-primary' : 'btn-ghost' }}">Riwayat Pembayaran</a>
        @if(\Illuminate\Support\Facades\Route::has('inpatient.index'))<a href="{{ route('billing.inpatient_deposits') }}" class="btn btn-sm {{ request()->routeIs('billing.inpatient_deposits') ? 'btn-primary' : 'btn-ghost' }}">Deposit Rawat Inap</a>@endif
        <a href="{{ route('billing.shift') }}" class="btn btn-sm {{ request()->routeIs('billing.shift') ? 'btn-primary' : 'btn-ghost' }}">Shift</a>
        @can('billing.void')<a href="{{ route('billing.approvals') }}" class="btn btn-sm {{ request()->routeIs('billing.approvals') ? 'btn-primary' : 'btn-ghost' }}">Persetujuan</a>@endcan
    </div>
</div>
@if($errors->any())<div class="alert alert-error mb-4 text-sm" role="alert">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

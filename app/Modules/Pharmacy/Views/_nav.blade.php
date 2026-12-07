<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <h1 class="text-2xl font-semibold">{{ $title }}</h1>
    <div class="flex flex-wrap gap-1">
        @foreach([['pharmacy.index', 'Antrian Farmasi'], ['pharmacy.stock', 'Stok Depo'], ['pharmacy.requests', 'Permintaan & Penerimaan']] as [$r, $l])<a href="{{ route($r) }}" class="btn btn-sm {{ request()->routeIs($r) ? 'btn-primary' : 'btn-ghost' }}">{{ $l }}</a>@endforeach
        @if(\Illuminate\Support\Facades\Route::has('inpatient.refills'))<a class="btn btn-sm btn-ghost" href="{{ route('inpatient.refills') }}">Permintaan Stok Ruangan</a>@endif
    </div>
</div>
@if($errors->any())<div class="alert alert-error mb-4 text-sm" role="alert"><ul class="list-disc pl-5">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

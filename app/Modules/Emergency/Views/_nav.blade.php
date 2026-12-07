<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <h1 class="text-2xl font-semibold">{{ $title }}</h1>
    <div class="flex flex-wrap gap-2">
        <a href="{{ route('igd.index') }}" class="btn btn-sm {{ request()->routeIs('igd.index') ? 'btn-primary' : 'btn-ghost' }}">Papan IGD</a>
        @if(in_array(auth()->user()->role, ['nurse', 'registration', 'outlet_admin', 'admin', 'owner'], true))<a href="{{ route('igd.create') }}" class="btn btn-sm {{ request()->routeIs('igd.create') ? 'btn-primary' : 'btn-outline' }}">Pendaftaran IGD</a>@endif
    </div>
</div>

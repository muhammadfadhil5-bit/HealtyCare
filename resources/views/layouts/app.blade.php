<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Healthcare ERP')</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
@php
    $menu = app(\App\Core\Outlet\MenuBuilder::class)->build(auth()->user());
    $outlet = \App\Models\Outlet::current();
    $user = auth()->user();
    $initials = collect(preg_split('/\s+/', trim((string) $user->name)))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->join('');
    $showBookingBell = \Illuminate\Support\Facades\Route::has('bookingdesk.index') && $user->can('booking.view') && in_array($user->role, ['registration', 'outlet_admin'], true);
@endphp
<div class="drawer min-h-screen bg-base-200 lg:drawer-open">
    <input id="erp-navigation" type="checkbox" class="drawer-toggle">
    <div class="drawer-content flex min-h-screen flex-col">
        <header class="navbar sticky top-0 z-20 min-h-14 border-b border-base-300 bg-base-100 px-3 lg:hidden">
            <label for="erp-navigation" aria-label="Buka menu" class="btn btn-square btn-ghost">☰</label>
            <span class="ml-3 min-w-0 flex-1 truncate text-sm font-semibold">@yield('title', 'Healthcare ERP')</span>
            <div class="ml-auto">
                @if($connectionStatus['syncing'])
                    <span class="badge badge-info gap-2"><span class="loading loading-spinner loading-xs"></span>Menyinkronkan</span>
                @elseif($connectionStatus['online'])
                    <span class="badge badge-success">{{ $connectionStatus['label'] ?? 'Online' }}</span>
                @else
                    <span class="badge badge-warning">Offline{{ $connectionStatus['pending'] ? ' · '.$connectionStatus['pending'].' menunggu' : '' }}</span>
                @endif
            </div>
        </header>
        <main class="erp-main min-w-0 flex-1">
            @if(session('status'))
                <div class="toast toast-top toast-center sm:toast-end z-50" data-autohide="true" role="status" aria-live="polite">
                    <div class="alert alert-success erp-toast"><div><span>{{ session('status') }}</span>@if(config('erp.mode') === 'local' && ! $connectionStatus['online'] && ! str_contains((string) session('status'), 'akan dikirim saat tersambung'))<div class="text-sm">Data tersimpan dan akan dikirim saat tersambung.</div>@endif</div><button type="button" class="btn btn-ghost btn-xs" aria-label="Tutup" onclick="this.closest('.toast').remove()">×</button></div>
                </div>
            @endif
            @yield('content')
        </main>
    </div>
    <div class="drawer-side z-30">
        <label for="erp-navigation" aria-label="Tutup menu" class="drawer-overlay"></label>
        <aside class="erp-sidebar flex h-dvh flex-col">
            {{-- Brand + outlet --}}
            <div class="shrink-0 px-5 pt-6 pb-5">
                <div class="flex items-center gap-3">
                    <div class="grid size-10 shrink-0 place-items-center rounded-xl bg-primary text-primary-content">
                        <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" class="size-5"><path d="M12 5v14M5 12h14"/></svg>
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="text-[0.95rem] font-bold leading-tight tracking-tight text-white">Healthcare ERP</div>
                        <div class="mt-0.5 truncate text-xs text-neutral-content/60" title="{{ config('erp.mode') === 'cloud' ? 'Manajemen Cloud' : ($outlet->name ?? 'Belum diaktivasi') }}">{{ config('erp.mode') === 'cloud' ? 'Manajemen Cloud' : ($outlet->name ?? 'Belum diaktivasi') }}</div>
                    </div>
                    @if($showBookingBell)
                        <div class="erp-sidebar-bell shrink-0">@include('components.booking-notifications')</div>
                    @endif
                </div>
                <div class="mt-4 hidden lg:block" aria-label="Status koneksi">
                    @if($connectionStatus['syncing'])
                        <span class="erp-status erp-status-info"><span class="loading loading-spinner loading-xs"></span>Menyinkronkan</span>
                    @elseif($connectionStatus['online'])
                        <span class="erp-status erp-status-ok" @if(($connectionStatus['mode'] ?? '') === 'periodic') title="Koneksi realtime terputus. Sinkron berjalan setiap 1 menit." @endif><span class="erp-status-dot"></span>{{ $connectionStatus['label'] ?? 'Online' }}</span>
                        @if($connectionStatus['pending'])<span class="erp-status erp-status-warn ml-1">{{ $connectionStatus['pending'] }} menunggu</span>@endif
                    @else
                        <span class="erp-status erp-status-warn"><span class="erp-status-dot"></span>Offline{{ $connectionStatus['pending'] ? ' · '.$connectionStatus['pending'].' menunggu' : '' }}</span>
                    @endif
                </div>
            </div>

            {{-- Navigation --}}
            <nav class="erp-sidebar-scroll min-h-0 flex-1 overflow-y-auto px-3 pb-4" aria-label="Menu utama">
                <div class="erp-nav-label">Menu</div>
                <ul class="erp-nav">
                    @foreach($menu as $m)
                        <li><a href="{{ $m['url'] }}" @if($m['module'] === 'QueueScreen') target="_blank" rel="noopener" @endif @if($m['active']) aria-current="page" @endif class="erp-nav-link {{ $m['active'] ? 'is-active' : '' }}">
                            <x-menu-icon :name="$m['icon']" />
                            <span class="flex-1 truncate">{{ $m['label'] }}</span>
                            @if($m['module'] === 'BookingDesk')<span data-booking-sidebar-badge class="badge badge-error badge-sm hidden">0</span>@endif
                            @unless($m['built'])<span class="erp-nav-soon">Segera</span>@endunless
                            @if($m['module'] === 'QueueScreen')<svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="size-3.5 opacity-50"><path d="M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/></svg>@endif
                        </a></li>
                    @endforeach
                </ul>
            </nav>

            {{-- User --}}
            <div class="shrink-0 border-t border-white/10 p-3">
                <div class="flex items-center gap-3 rounded-xl px-2 py-2">
                    <div class="grid size-9 shrink-0 place-items-center rounded-full bg-white/10 text-xs font-bold text-white">{{ $initials ?: '?' }}</div>
                    <div class="min-w-0 flex-1">
                        <div class="truncate text-sm font-semibold text-white" title="{{ $user->name }}">{{ $user->name }}</div>
                        <div class="truncate text-xs text-neutral-content/55">{{ config('rbac.labels.'.$user->role, $user->role) }}</div>
                    </div>
                    <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit" class="btn btn-ghost btn-square btn-sm text-neutral-content/70 hover:bg-white/10 hover:text-white" aria-label="Keluar" title="Keluar">
                        <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" class="size-5 shrink-0">
                            <path d="M10 17l5-5-5-5M15 12H3" />
                            <path d="M12 3h7a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-7" />
                        </svg>
                    </button></form>
                </div>
            </div>
        </aside>
    </div>
</div>
<script>
    document.querySelectorAll('[data-autohide="true"]').forEach((toast) => setTimeout(() => toast.remove(), 4000));
</script>
</body>
</html>

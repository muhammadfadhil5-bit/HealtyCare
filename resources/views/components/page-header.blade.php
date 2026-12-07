@props(['title', 'subtitle' => null])
{{-- Judul halaman seragam (gaya halaman admin outlet): judul + keterangan di kiri, tombol aksi di kanan. --}}
<div class="mb-4 flex flex-wrap items-start justify-between gap-3">
    <div class="min-w-0"><h1 class="text-2xl font-semibold">{{ $title }}</h1>@if($subtitle)<p class="mt-1 text-sm text-base-content/70">{{ $subtitle }}</p>@endif</div>
    @if(trim($slot))<div class="flex flex-wrap items-center gap-2">{{ $slot }}</div>@endif
</div>

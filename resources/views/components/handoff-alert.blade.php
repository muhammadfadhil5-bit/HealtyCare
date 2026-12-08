{{-- Spec Integrasi §7: notifikasi hanya di dashboard; serah terima lewat batas tampil merah. --}}
@php
    $tasks = collect();
    if (config('erp.mode') === 'cloud' && auth()->check() && \Illuminate\Support\Facades\Route::has('tasks.index')) {
        \App\Core\Integration\Handoffs::refresh();
        $tasks = \App\Core\Integration\Handoffs::forUser(auth()->user());
    }
    $late = $tasks->where('overdue', true)->count();
@endphp
@if($tasks->isNotEmpty())
<a href="{{ route('tasks.index') }}" class="alert {{ $late ? 'alert-error' : 'alert-info' }} mb-4 text-sm" data-handoff-alert>
    <span><b>Tugas Saya:</b> {{ $tasks->count() }} serah terima menunggu Anda{{ $late ? " · $late lewat batas waktu" : '' }}.</span></a>
@endif

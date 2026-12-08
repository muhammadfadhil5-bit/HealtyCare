{{-- Spec Integrasi §8.6: "Data lengkap sampai" per outlet (outlet bisa offline). --}}
@php $rows = \Illuminate\Support\Facades\Schema::hasColumn('outlets', 'complete_until') ? \App\Core\Integration\IntegrationService::completeness() : collect(); @endphp
@if($rows->isNotEmpty())
<div class="mb-4 flex flex-wrap gap-2 text-xs" data-completeness>
    @foreach($rows as $r)<span class="badge {{ $r['stale'] ? 'badge-warning' : 'badge-ghost' }} whitespace-nowrap">{{ $r['name'] }} · Data lengkap sampai: {{ $r['until'] ? $r['until']->translatedFormat('j M Y H:i') : 'belum ada' }}</span>@endforeach
</div>
@endif

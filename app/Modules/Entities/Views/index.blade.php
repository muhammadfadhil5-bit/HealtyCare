@extends('layouts.app')
@section('title', $spec['label'])
@section('content')
@php $mod = config("erp.module_catalog.{$spec['module']}.label"); @endphp
<x-page-header :title="$spec['label']" :subtitle="($mod ? $mod.' · ' : '').$rows->total().' data'">
    <a class="btn btn-outline btn-sm" href="{{ route('entity.export', $key) }}">Ekspor CSV</a>
    @unless($spec['readonly'] ?? false)<a href="{{ route('entity.create', $key) }}" class="btn btn-primary btn-sm">Tambah</a>@endunless
</x-page-header>
<x-module-tabs :module="$spec['module']" :home-label="['HrPayroll' => 'Penggajian', 'Insurance' => 'Klaim'][$spec['module']] ?? 'Ringkasan'" />
<form method="GET" class="mb-4 erp-search"><input name="q" value="{{ $term }}" placeholder="Cari..." class="input input-bordered w-full max-w-md"><button class="btn btn-primary">Cari</button></form>
<div class="table-wrap rounded-xl bg-base-100 shadow"><table class="table table-zebra text-sm">
    <thead class="bg-base-200 text-left text-base-content/65"><tr>@foreach($spec['list'] as $c)<th class="p-3">{{ $spec['fields'][$c]['l'] }}</th>@endforeach<th>Status</th><th></th></tr></thead>
    @forelse($rows as $r)
        <tr class="border-t">
            @foreach($spec['list'] as $c)
                @php $f = $spec['fields'][$c]; @endphp
                <td>
                    @if(in_array($f['t'], ['ref', 'select'])){{ $maps[$c][$r->$c] ?? $r->$c }}
                    @elseif($f['t'] === 'decimal'){{ number_format((float) $r->$c, 2, ',', '.') }}
                    @elseif($f['t'] === 'bool'){{ $r->$c ? 'Ya' : 'Tidak' }}
                    @elseif($f['t'] === 'file')@if($r->$c)<a class="text-primary" target="_blank" href="{{ asset('storage/'.$r->$c) }}">lihat</a>@endif
                    @else{{ $r->$c }}@endif
                </td>
            @endforeach
            <td>@if($r->is_active)<span class="badge badge-sm badge-success badge-soft">Aktif</span>@else<span class="badge badge-sm badge-ghost">Nonaktif</span>@endif</td>
            <td class="whitespace-nowrap">@unless($spec['readonly'] ?? false)<a class="btn btn-outline btn-sm" href="{{ route('entity.edit', [$key, $r->id]) }}">Ubah</a>
                <form method="POST" action="{{ route('entity.toggle', [$key, $r->id]) }}" class="inline">@csrf<button class="btn btn-outline btn-sm {{ $r->is_active ? 'btn-error' : 'btn-success' }}">{{ $r->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button></form>@endunless</td>
        </tr>
    @empty
        <tr><td class="p-4 text-base-content/65" colspan="{{ count($spec['list']) + 2 }}">Belum ada data.</td></tr>
    @endforelse
</table></div>
<x-pagination :items="$rows" label="data" />
@endsection

@extends('layouts.app')
@section('title', 'Pasien')
@section('content')
<div class="flex items-center justify-between mb-4">
    <h1 class="text-2xl font-semibold">Pasien</h1>
    <div class="flex gap-2"><a href="{{ route('patients.duplicates') }}" class="btn">Calon pasien ganda</a>
    <a href="{{ route('patients.create') }}" class="bg-primary text-base-100 rounded-lg px-4 py-2 text-sm btn btn-primary">+ Pasien baru</a></div>
</div>
<form method="GET" class="mb-4 erp-search"><input name="q" value="{{ $q }}" placeholder="Cari nama, No. RM, NIK, atau telepon" class="input input-bordered w-full max-w-md"><button class="btn btn-primary">Cari</button></form>
<div class="bg-base-100 rounded-xl shadow overflow-x-auto"><table class="w-full text-sm table">
    <thead class="bg-base-200 text-left text-base-content/65"><tr><th class="p-3">No. RM</th><th>Nama</th><th>Umur</th><th>L/P</th><th>Telepon</th><th>Status</th></tr></thead>
    @forelse($patients as $p)
        <tr class="border-t"><td class="p-3">{{ $p->mrn }}</td><td><a class="text-primary hover:underline" href="{{ route('patients.show', $p) }}">{{ $p->name }}</a></td><td>{{ $p->age }} th</td><td>{{ $p->sex }}</td><td>{{ $p->phone }}</td><td>{{ $p->is_active ? 'aktif' : 'nonaktif' }}</td></tr>
    @empty
        <tr><td class="p-4 text-base-content/65" colspan="6">Tidak ada pasien.</td></tr>
    @endforelse
</table></div>
<x-pagination :items="$patients" label="pasien" />
@endsection

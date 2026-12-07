@extends('layouts.app')
@section('title', 'Paket Layanan')
@section('content')
<h1 class="text-2xl font-semibold mb-4">Paket layanan</h1>
@if($errors->any())<div class="alert alert-error mb-4">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
<form method="POST" action="{{ route('packages.sell') }}" class="bg-base-100 rounded-xl shadow p-4 mb-4 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-2 text-sm max-w-3xl">@csrf
    <select name="patient_id" class="border rounded-lg px-2 py-1.5">@foreach($patients as $p)<option value="{{ $p->id }}">{{ $p->name }} ({{ $p->mrn }})</option>@endforeach</select>
    <select name="package_id" class="border rounded-lg px-2 py-1.5">@foreach($packages as $p)<option value="{{ $p->id }}">{{ $p->name }} · {{ $p->sessions }} sesi</option>@endforeach</select><label class="flex items-center gap-2"><input type="checkbox" name="charge" value="1" checked> tagih sekarang</label><button class="bg-primary text-base-100 rounded-lg col-span-1 md:col-span-2 lg:col-span-3 py-1.5 btn">Jual paket</button></form>
<div class="bg-base-100 rounded-xl shadow overflow-x-auto"><table class="w-full text-sm table"><thead class="bg-base-200 text-left text-base-content/65"><tr><th class="p-3">Tanggal</th><th>Sesi</th><th>Kedaluwarsa</th><th>Status</th><th></th></tr></thead>
    @foreach($sales as $s)<tr class="border-t"><td class="p-3">{{ $s->sold_at }}</td><td>{{ $s->sessions_used }} / {{ $s->sessions_total }}</td><td>{{ $s->expires_on }}</td><td>{{ $s->status }}</td><td>@if($s->status === 'aktif')<form method="POST" action="{{ route('packages.use', $s->id) }}">@csrf<button class="text-primary btn">Pakai 1 sesi</button></form>@endif</td></tr>@endforeach</table></div>
@endsection

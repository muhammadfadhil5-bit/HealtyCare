@extends('layouts.app')
@section('title', 'Kredensial SATUSEHAT')
@section('content')
<h1 class="text-2xl font-semibold mb-4">Kredensial SATUSEHAT</h1>
@if($errors->any())<div class="alert alert-error mb-4">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
<form method="POST" action="{{ route('satusehat.credentials.save') }}" class="bg-base-100 rounded-xl shadow p-4 max-w-xl text-sm space-y-2">@csrf
    <select name="organization_id" class="w-full border rounded-lg px-3 py-2">@foreach($orgs as $o)<option value="{{ $o->id }}">{{ $o->name }}@if(isset($has[$o->id])) (sudah diisi: {{ $has[$o->id] }})@endif</option>@endforeach</select>
    <select name="environment" class="w-full border rounded-lg px-3 py-2"><option value="sandbox">Sandbox</option><option value="production">Produksi</option></select>
    <input name="client_id" placeholder="Client ID" class="w-full border rounded-lg px-3 py-2" required><input name="client_secret" type="password" placeholder="Client secret (kosong = tetap)" autocomplete="off" class="w-full border rounded-lg px-3 py-2">
    <input name="organization_ihs_id" placeholder="Organization ID (IHS)" class="w-full border rounded-lg px-3 py-2" required><button class="bg-primary text-base-100 rounded-lg px-4 py-2 btn">Simpan</button>
    <p class="text-xs text-base-content/65">Disimpan terenkripsi dan tidak ditampilkan kembali.</p></form>
@endsection

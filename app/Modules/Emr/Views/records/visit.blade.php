@extends('layouts.app')
@section('title', 'Kunjungan '.$e['ticket'])
@section('content')
<a href="{{ route('emr.records.patient', $p) }}" class="text-sm text-base-content/65">← Riwayat {{ $p->name }}</a>
@include('emr::records._header')
@if($errors->any())<div class="alert alert-error mb-4 text-sm">@foreach($errors->all() as $er)<div>{{ $er }}</div>@endforeach</div>@endif
<div class="bg-base-100 rounded-xl shadow p-4 mb-4">@include('emr::records._detail')</div>
<div class="grid gap-4 lg:grid-cols-2 text-sm">
    @if($canAddendum)
    <form method="POST" action="{{ route('emr.addendum', $e['visit']) }}" class="bg-base-100 rounded-xl shadow p-4 space-y-2">@csrf
        <label class="block font-medium" for="add-text">Catatan tambahan</label><textarea id="add-text" name="text" rows="3" class="textarea textarea-bordered w-full">{{ old('text') }}</textarea>
        <button class="btn btn-outline">Tambah Catatan</button>
    </form>
    @endif
    <form method="GET" action="{{ route('emr.records.resume', $e['visit']) }}" target="_blank" class="bg-base-100 rounded-xl shadow p-4"><button class="btn btn-outline">Cetak Resume</button></form>
</div>
@endsection

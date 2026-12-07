@extends('layouts.app')
@section('title', 'Odontogram')
@section('content')
<h1 class="text-2xl font-semibold mb-4">Odontogram</h1>
<form method="GET" class="mb-4 erp-search"><select name="patient" onchange="this.form.submit()" class="border rounded-lg px-3 py-2"><option value="">- pilih pasien -</option>@foreach($patients as $p)<option value="{{ $p->id }}" @selected($patient?->id === $p->id)>{{ $p->name }} ({{ $p->mrn }})</option>@endforeach</select></form>
@if($patient)
@php $color = ['sehat' => 'bg-base-100', 'karies' => 'bg-error/30', 'tambalan' => 'bg-info/25', 'mahkota' => 'bg-warning/25', 'akar' => 'bg-warning/40', 'hilang' => 'bg-base-300']; @endphp
<div class="bg-base-100 rounded-xl shadow p-4 mb-4 overflow-x-auto">
    @foreach([$upper, $lower] as $row)
        <div class="flex gap-1 mb-2">@foreach($row as $t)<div class="w-10 h-12 border rounded text-center text-xs flex flex-col justify-between py-1 {{ $color[$latest[$t] ?? 'sehat'] }}" title="{{ $conditions[$latest[$t] ?? 'sehat'] }}"><span>{{ $t }}</span><span class="text-[9px]">{{ $latest[$t] ?? '' }}</span></div>@endforeach</div>
    @endforeach
    <div class="text-xs text-base-content/65 mt-2">@foreach($conditions as $k => $l)<span class="inline-block mr-3"><span class="inline-block w-3 h-3 border align-middle {{ $color[$k] }}"></span> {{ $l }}</span>@endforeach</div>
</div>
@if($errors->any())<div class="alert alert-error mb-4">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
<form method="POST" action="{{ route('dental.record', $patient) }}" class="bg-base-100 rounded-xl shadow p-4 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-2 text-sm max-w-3xl mb-4">@csrf
    <input type="number" name="tooth_no" placeholder="No. gigi (FDI)" class="border rounded-lg px-2 py-1.5" required>
    <select name="condition" class="border rounded-lg px-2 py-1.5">@foreach($conditions as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
    <input name="notes" placeholder="Catatan tindakan" class="border rounded-lg px-2 py-1.5 col-span-1 md:col-span-2"><button class="bg-primary text-base-100 rounded-lg py-1.5 col-span-1 md:col-span-2 lg:col-span-4 btn">Catat kondisi gigi</button></form>
<div class="bg-base-100 rounded-xl shadow p-4 text-sm max-w-3xl"><div class="font-semibold mb-2">Riwayat</div>@foreach($history as $h)<div class="border-t py-1">{{ $h->recorded_on }} · gigi {{ $h->tooth_no }} · {{ $h->condition }} {{ $h->notes }}</div>@endforeach</div>
@endif
@endsection

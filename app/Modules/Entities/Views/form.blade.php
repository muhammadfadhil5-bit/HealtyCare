@extends('layouts.app')
@section('title', $spec['label'])
@section('content')
<x-page-header :title="($row->exists ? 'Ubah ' : 'Tambah ').$spec['label']" :subtitle="config('erp.module_catalog.'.$spec['module'].'.label')" />
<form method="POST" enctype="multipart/form-data" action="{{ $row->exists ? route('entity.update', [$key, $row->id]) : route('entity.store', $key) }}" class="bg-base-100 rounded-xl shadow p-6 grid grid-cols-1 md:grid-cols-2 gap-4 max-w-3xl text-sm">
    @csrf @if($row->exists) @method('PUT') @endif
    @if($errors->any())<div class="alert alert-error mb-4">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
    @foreach(array_filter($spec['fields'], fn ($f) => ! ($f['system'] ?? false)) as $name => $f)
        @continue($f['auto'] ?? false)
        <div class="{{ in_array($f['t'], ['text']) ? 'col-span-1 md:col-span-2' : '' }}">
            <label class="mb-1 block font-medium">{{ $f['l'] }}@if($f['r'] ?? false) <span class="text-error">*</span>@endif</label>
            @php $val = old($name, $row->$name); @endphp
            @if($f['t'] === 'text')<textarea name="{{ $name }}" rows="3" class="textarea textarea-bordered w-full">{{ $val }}</textarea>
            @elseif($f['t'] === 'select' || $f['t'] === 'ref')
                <select name="{{ $name }}" class="select select-bordered w-full"><option value="">-</option>@foreach($maps[$name] as $k => $l)<option value="{{ $k }}" @selected((string) $val === (string) $k)>{{ $l }}</option>@endforeach</select>
            @elseif($f['t'] === 'bool')<input type="checkbox" name="{{ $name }}" value="1" class="checkbox checkbox-sm" @checked($val)>
            @elseif($f['t'] === 'file')<input type="file" name="{{ $name }}" class="file-input file-input-bordered w-full">@if($val)<a class="text-primary" target="_blank" href="{{ asset('storage/'.$val) }}">file saat ini</a>@endif
            @else<input name="{{ $name }}" type="{{ ['int' => 'number', 'decimal' => 'number', 'date' => 'date'][$f['t']] ?? 'text' }}" @if($f['t'] === 'decimal') step="0.01" @endif value="{{ $f['t'] === 'date' && $val ? \Illuminate\Support\Carbon::parse($val)->toDateString() : $val }}" class="input input-bordered w-full">@endif
        </div>
    @endforeach
    <div class="col-span-1 md:col-span-2 flex gap-2"><button class="btn btn-primary">Simpan</button><a href="{{ route('entity.index', $key) }}" class="btn btn-outline">Kembali</a></div>
</form>
@endsection

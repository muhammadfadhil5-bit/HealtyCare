@extends('layouts.app')
@section('title', 'Evaluasi Supplier')
@section('content')
@php $f = fn ($v) => $v === null ? '—' : number_format($v, 1, ',', '.').'%'; @endphp
<x-page-header title="Evaluasi Supplier" subtitle="Skor otomatis: bobot sama untuk ketepatan waktu, penerimaan ditolak, retur, dan selisih harga. Skor di bawah {{ $min }} ditandai." />
@include('procurement::_back')
<form method="GET" class="mb-3 flex items-end gap-2 text-sm"><input type="date" name="dari" value="{{ $from }}" class="input input-bordered input-sm"><input type="date" name="sampai" value="{{ $to }}" class="input input-bordered input-sm"><button class="btn btn-sm">Tampilkan</button></form>
<div class="overflow-x-auto rounded-xl bg-base-100 shadow"><table class="table table-sm"><thead><tr><th>Supplier</th><th class="text-right">PO</th><th class="text-right">Tepat waktu</th><th class="text-right">Ditolak</th><th class="text-right">Retur</th><th class="text-right">Selisih harga</th><th class="text-right">Skor</th></tr></thead>
@foreach($rows as $r)<tr class="{{ $r->score !== null && $r->score < $min ? 'text-error' : '' }}"><td>{{ $r->supplier->name }}</td><td class="text-right">{{ $r->pos }}</td><td class="text-right">{{ $f($r->ontime) }}</td><td class="text-right">{{ $f($r->rejected) }}</td><td class="text-right">{{ $f($r->returns) }}</td><td class="text-right">{{ $f($r->price) }}</td>
    <td class="text-right font-semibold">{{ $r->score === null ? '—' : number_format($r->score, 1, ',', '.') }}</td></tr>@endforeach</table></div>
@endsection

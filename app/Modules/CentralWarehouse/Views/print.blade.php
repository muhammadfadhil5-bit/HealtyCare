@extends('layouts.app')
@section('title', 'Dokumen '.$no)
@section('content')
<div class="bg-base-100 rounded-xl shadow p-6 text-sm max-w-3xl">
<div class="flex justify-between mb-4"><div class="text-lg font-semibold">{{ $transfer ? 'Dokumen Mutasi' : 'Surat Jalan' }} {{ $no }}</div><button onclick="window.print()" class="btn btn-sm print:hidden">Cetak</button></div>
@if($transfer)<div>Dari {{ $outletNames[$transfer->outlet_id] ?? '' }} → Gudang Pusat → {{ $outletNames[$transfer->to_outlet_id] ?? '' }}</div>@endif
<div>Tujuan: {{ $outletNames[$rows->first()->outlet_id] ?? '' }} · Kurir: {{ $rows->first()->courier ?? '—' }} · Resi: {{ $rows->first()->tracking_no ?? '—' }}</div>
<table class="table table-sm mt-4"><thead><tr><th>Barang</th><th>Batch</th><th>ED</th><th>Jumlah</th></tr></thead>@foreach($rows as $r)<tr><td>{{ $itemNames[$r->item_id] ?? '' }}</td><td>{{ $r->batch_no }}</td><td>{{ $r->expiry }}</td><td>{{ $r->qty }}</td></tr>@endforeach</table>
<div class="grid grid-cols-2 gap-8 mt-12 text-center"><div>Pengirim<br><br><br>(..................)</div><div>Penerima<br><br><br>(..................)</div></div></div>
@endsection

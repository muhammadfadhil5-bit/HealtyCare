@extends('layouts.app')
@section('title', 'Isi Ulang Stok Ruangan')
@section('content')
<h1 class="mb-4 text-2xl font-semibold">Isi Ulang Stok Ruangan Rawat Inap</h1>
@if($errors->any())<div class="alert alert-error mb-4 text-sm">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
<div class="overflow-x-auto rounded-xl bg-base-100 shadow"><table class="table text-sm">
    <thead class="bg-base-200 text-base-content/65"><tr><th>Waktu</th><th>Barang</th><th>Jumlah</th><th>Status</th><th></th></tr></thead>
    <tbody>@forelse($requests as $r)<tr><td>{{ $r->created_at->format('d/m H.i') }}</td><td>{{ $r->item_name }}</td><td>{{ (float) $r->qty }}</td><td>{{ \App\Models\WardStockRequest::STATUS[$r->status] }}</td>
        <td>@if($r->status === 'requested')<form method="POST" action="{{ route('inpatient.stock.send', $r) }}">@csrf<button class="btn btn-xs btn-primary">Kirim</button></form>@endif</td></tr>
    @empty<tr><td colspan="5" class="text-base-content/65">Belum ada permintaan.</td></tr>@endforelse</tbody>
</table></div>
@endsection

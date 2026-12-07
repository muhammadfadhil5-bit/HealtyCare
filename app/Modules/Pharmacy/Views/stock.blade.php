@extends('layouts.app')
@section('title', 'Stok Depo Farmasi')
@section('content')
@include('pharmacy::_nav', ['title' => 'Stok Depo Farmasi'])
<form method="POST" action="{{ route('pharmacy.ward') }}" class="mb-4 flex flex-wrap items-end gap-2 rounded-xl bg-base-100 p-3 text-sm shadow">@csrf
    <strong class="mr-2">Isi Stok Ruangan rawat inap</strong>
    <select name="item_id" aria-label="Obat" class="select select-bordered select-sm"><option value="">Pilih obat</option>@foreach($rows as $r)<option value="{{ $r['item']->id }}">{{ $r['item']->name }} (depo {{ $r['available'] }})</option>@endforeach</select>
    <input type="number" name="qty" min="1" placeholder="Jumlah" aria-label="Jumlah" class="input input-bordered input-sm w-28"><button class="btn btn-sm">Isi Stok Ruangan</button>
</form>
<div class="bg-base-100 rounded-xl shadow overflow-x-auto"><table class="table table-sm text-sm">
    <thead class="bg-base-200 text-base-content/65"><tr><th>Obat</th><th class="text-right">Stok tersedia</th><th class="text-right">Minimum</th><th>Batch · kedaluwarsa</th><th class="text-right">Stok ruangan</th><th>Penanda</th><th></th></tr></thead>
    <tbody>@foreach($rows as $r)
        @php $low = (float) $r['item']->min_stock > 0 && $r['available'] <= (float) $r['item']->min_stock; $nearExp = collect($r['batches'])->first(fn ($b) => $b['expiry'] && $b['expiry'] >= $today && $b['expiry'] <= $soon); $expired = collect($r['batches'])->first(fn ($b) => $b['expiry'] && $b['expiry'] < $today); @endphp
        <tr><td>{{ $r['item']->name }}</td><td class="text-right tabular-nums">{{ $r['available'] }}</td><td class="text-right">{{ $r['item']->min_stock ?? 0 }}</td>
            <td class="text-xs">@foreach($r['batches'] as $b){{ $b['batch_no'] ?? '—' }} · {{ $b['expiry'] ?? '—' }} · {{ $b['qty'] }}@if($b['expiry'] && $b['expiry'] < $today) <span class="text-error">(kedaluwarsa)</span>@endif<br>@endforeach</td>
            <td class="text-right">{{ $r['ward'] }}</td>
            <td class="text-xs">@if($low)<div class="text-error font-medium">Di bawah minimum</div>@endif @if($nearExp)<div class="text-warning">Kedaluwarsa ≤ {{ \App\Core\Pharmacy\DepotService::EXPIRY_WARN_DAYS }} hari</div>@endif @if($expired)<div class="text-error">Ada batch kedaluwarsa (retur lewat pusat)</div>@endif</td>
            <td><a class="link text-xs" href="{{ route('pharmacy.card', $r['item']->id) }}">Kartu stok</a></td></tr>
    @endforeach</tbody></table></div>
@endsection

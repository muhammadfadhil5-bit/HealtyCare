@extends('layouts.app')
@section('title', 'Permintaan Barang')
@section('content')
@include('pharmacy::_nav', ['title' => 'Permintaan & Penerimaan Barang'])
@php $DS = \App\Core\Pharmacy\DepotService::class; $sent = $list->where('status', 'sent'); @endphp
@foreach($list as $r)
    <div class="mb-3 rounded-xl bg-base-100 p-4 text-sm shadow" data-request="{{ $r->id }}">
        <div class="mb-2 flex flex-wrap items-center gap-2"><strong>{{ $r->number }}</strong><span class="badge">{{ $DS::REQ_STATUS[$r->status] }}@if($DS::awaitingConnection($r)) (menunggu koneksi)@endif</span><span class="text-xs text-base-content/65">{{ $r->created_at->format('d/m H.i') }}</span></div>
        @if($r->status === 'draft')
            <form method="POST" action="{{ route('pharmacy.requests.send', $r) }}">@csrf
                <table class="table table-sm"><thead><tr><th>Obat</th><th class="text-right">Stok</th><th class="text-right">Minimum</th><th class="text-right">Usulan</th><th>Jumlah diminta</th></tr></thead><tbody>
                @foreach($r->lines as $l)<tr><td>{{ $l['name'] }}</td><td class="text-right">{{ $l['balance'] }}</td><td class="text-right">{{ $l['min'] }}</td><td class="text-right">{{ $l['suggested'] }}</td>
                    <td><input type="number" min="0" name="qty[{{ $l['item_id'] }}]" value="{{ $l['qty'] }}" aria-label="Jumlah diminta {{ $l['name'] }}" class="input input-bordered input-xs w-24"></td></tr>@endforeach
                </tbody></table><button class="btn btn-sm btn-primary mt-2">Kirim Permintaan</button></form>
        @else
            <div class="text-xs">@foreach($r->lines as $l){{ $l['name'] }} × {{ $l['qty'] }}@if(! $loop->last), @endif @endforeach</div>
        @endif
    </div>
@endforeach
@if($list->isEmpty())<p class="mb-4 text-sm text-base-content/65">Belum ada permintaan. Draf dibuat otomatis saat stok obat mencapai stok minimum.</p>@endif

<h2 class="mt-6 mb-2 font-semibold">Penerimaan kiriman</h2>
@if($incoming->isEmpty())<p class="text-sm text-base-content/65">Tidak ada kiriman dari gudang pusat.</p>@else
<form method="POST" action="{{ route('pharmacy.receive') }}" class="rounded-xl bg-base-100 p-4 text-sm shadow">@csrf
    @if($sent->isNotEmpty())<label class="mb-2 flex items-center gap-2">Untuk permintaan <select name="request_id" class="select select-bordered select-sm"><option value="">—</option>@foreach($sent as $r)<option value="{{ $r->id }}">{{ $r->number }}</option>@endforeach</select></label>@endif
    <table class="table table-sm"><thead><tr><th>Surat jalan</th><th>Obat</th><th>Batch · ED</th><th class="text-right">Jumlah surat jalan</th><th>Jumlah fisik *</th><th>Keterangan selisih</th></tr></thead><tbody>
    @foreach($incoming as $d)<tr><td>{{ $d->dist_no }}</td><td>{{ $items[$d->item_id] ?? $d->item_id }}</td><td>{{ $d->batch_no }} · {{ $d->expiry }}</td><td class="text-right">{{ $d->qty }}</td>
        <td><input type="number" min="0" step="1" name="rows[{{ $d->id }}][received]" value="{{ old("rows.{$d->id}.received") }}" aria-label="Jumlah fisik {{ $d->dist_no }}" class="input input-bordered input-xs w-24">@error("rows.{$d->id}.received")<div class="text-xs text-error">{{ $message }}</div>@enderror</td>
        <td><input name="rows[{{ $d->id }}][note]" value="{{ old("rows.{$d->id}.note") }}" aria-label="Keterangan selisih {{ $d->dist_no }}" class="input input-bordered input-xs w-48">@error("rows.{$d->id}.note")<div class="text-xs text-error">{{ $message }}</div>@enderror</td></tr>@endforeach
    </tbody></table><button class="btn btn-sm btn-primary mt-2">Terima</button></form>
@endif
@endsection

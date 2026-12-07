@extends('layouts.app')
@section('title', 'Resep '.$d->visit->queue_code)
@section('content')
@include('pharmacy::_nav', ['title' => 'Resep '.$d->visit->queue_code.' · '.$d->visit->patient->name])
@php $PS = \App\Core\Pharmacy\PharmacyService::class; $fmt = fn ($n) => rtrim(rtrim(number_format((float) $n, 2, ',', ''), '0'), ','); @endphp
<div class="mb-3 flex flex-wrap gap-2 text-sm"><span class="badge">{{ $PS::STATUS[$d->status] }}</span>@if($d->preparer)<span>Disiapkan oleh {{ $d->preparer->name }}</span>@endif</div>
<div class="bg-base-100 rounded-xl shadow p-4 text-sm">
    <h2 class="mb-2 font-semibold">Daftar obat final</h2>
    <table class="table table-sm"><thead><tr><th>Obat</th><th>Jumlah</th><th>Aturan pakai</th><th>Batch keluar (FEFO)</th></tr></thead><tbody>
    @foreach($d->lines as $i => $l)
        @php $orig = $d->original_lines[$i] ?? $l; @endphp
        <tr class="{{ $l['status'] === 'stopped' ? 'opacity-50' : '' }}">
            <td>@if(! empty($l['substituted']))<s>{{ $orig['item_name'] }}</s> <span class="badge badge-sm badge-warning">Diganti</span><br>@endif<strong>{{ $l['item_name'] }}</strong>@if($l['status'] === 'stopped') <span class="text-error">(dihentikan dokter)</span>@endif
                @if($l['type'] === 'compound')<div class="text-xs">@foreach($l['components'] as $cp){{ $cp['item_name'] }} {{ $fmt($cp['qty_per']) }} × {{ $l['qty'] }} = {{ $fmt($cp['total']) }}<br>@endforeach Bentuk: {{ $l['unit'] }}@if(! empty($l['compounder'])) · Peracik: {{ $l['compounder'] }}@endif</div>@endif</td>
            <td>{{ $fmt($l['qty']) }} {{ $l['unit'] ?? '' }}</td><td>{{ $l['instruction'] }}</td>
            <td class="text-xs">
                @if($l['status'] === 'active')
                    @foreach($l['type'] === 'drug' ? [$l] : $l['components'] as $x)
                        @php $bs = $x['batches'] ?? null; $preview = $bs ? null : collect(\App\Core\Inventory\StockService::batches($d->outlet_id, $x['item_id'] ?? ''))->filter(fn ($b) => ! $b['expiry'] || $b['expiry'] >= today()->toDateString())->take(2); @endphp
                        @if($bs)@foreach($bs as $b){{ $b['batch_no'] ?? '—' }} ({{ $b['expiry'] ?? '—' }}) × {{ $fmt($b['qty']) }}<br>@endforeach
                        @else @foreach($preview ?? [] as $b){{ $b['batch_no'] ?? '—' }} · ED {{ $b['expiry'] ?? '—' }} · stok {{ $fmt($b['qty']) }}<br>@endforeach @endif
                    @endforeach
                @endif</td></tr>
    @endforeach
    </tbody></table>
    <div class="mt-3 flex flex-wrap gap-2">
        @if($d->status === 'queued')<form method="POST" action="{{ route('pharmacy.start', $d) }}">@csrf<button class="btn btn-primary btn-sm">Siapkan</button></form>@endif
        @if(in_array($d->status, ['preparing', 'ready'], true))<a class="btn btn-sm" target="_blank" href="{{ route('pharmacy.labels', $d) }}">Cetak Etiket</a>@endif
        @if($d->status === 'preparing')<form method="POST" action="{{ route('pharmacy.finish', $d) }}">@csrf<button class="btn btn-primary btn-sm">Selesai Disiapkan</button></form>@endif
    </div>
</div>
@if($d->status === 'ready')
<form method="POST" action="{{ route('pharmacy.handover', $d) }}" class="mt-4 bg-base-100 rounded-xl shadow p-4 text-sm grid gap-3 md:grid-cols-2">@csrf
    <h2 class="font-semibold md:col-span-2">Penyerahan</h2>
    <label class="form-control flex flex-col gap-1"><span class="label-text">Nomor tiket *</span><input name="ticket" autocomplete="off" class="input input-bordered input-sm w-full">@error('ticket')<span class="text-xs text-error">{{ $message }}</span>@enderror</label>
    <label class="form-control flex flex-col gap-1"><span class="label-text">Tanggal lahir pasien *</span><input type="date" name="birth_date" class="input input-bordered input-sm w-full">@error('birth_date')<span class="text-xs text-error">{{ $message }}</span>@enderror</label>
    <fieldset class="flex gap-4 md:col-span-2"><legend class="label-text">Pengambil *</legend>
        <label class="flex items-center gap-1"><input type="radio" name="picker" value="pasien" class="radio radio-sm" checked onchange="document.getElementById('fam').hidden = true"> Pasien</label>
        <label class="flex items-center gap-1"><input type="radio" name="picker" value="keluarga" class="radio radio-sm" onchange="document.getElementById('fam').hidden = false"> Keluarga</label></fieldset>
    <div id="fam" hidden class="grid grid-cols-2 gap-2 md:col-span-2"><input name="picker_name" placeholder="Nama pengambil" aria-label="Nama pengambil" class="input input-bordered input-sm"><input name="picker_relation" placeholder="Hubungan dengan pasien" aria-label="Hubungan" class="input input-bordered input-sm">@error('picker_name')<span class="text-xs text-error col-span-2">{{ $message }}</span>@enderror</div>
    <label class="form-control flex flex-col gap-1 md:col-span-2"><span class="label-text">Catatan konseling (opsional)</span><textarea name="counseling" rows="2" class="textarea textarea-bordered w-full"></textarea></label>
    <div class="md:col-span-2"><button class="btn btn-primary btn-sm">Serahkan</button></div>
</form>
@endif
@if(in_array($d->status, ['dispensed', 'partially_returned'], true))<div class="mt-4 bg-base-100 rounded-xl shadow p-4 text-sm">Diserahkan {{ $d->dispensed_at->format('d/m H.i') }} kepada {{ $d->picker_name }} ({{ $d->picker_relation }})@if($d->counseling)<div>Konseling: {{ $d->counseling }}</div>@endif</div>@endif
@endsection

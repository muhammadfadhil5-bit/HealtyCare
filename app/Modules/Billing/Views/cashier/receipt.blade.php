<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><title>Kwitansi {{ $no }}</title>
<style>body{font-family:Arial,sans-serif;font-size:10pt;margin:8mm;max-width:90mm}table{width:100%;border-collapse:collapse}td{padding:1px 0;vertical-align:top}.r{text-align:right}.b{font-weight:bold}hr{border:0;border-top:1px dashed #000}.mark{border:2px solid #000;text-align:center;font-weight:bold;padding:2px;margin:4px 0}</style></head>
@php $rp = fn ($n) => 'Rp'.number_format((float) $n, 0, ',', '.'); $v = $invoice->visit; $pays = $pays ?? collect(); @endphp
<body onload="window.print()">
<div class="b">{{ $outlet?->name }}</div><div>{{ $outlet?->address }}</div><hr>
@if($copy)<div class="mark">SALINAN ke-{{ $copy }}</div>@endif
@if($pays->contains('status', 'voided'))<div class="mark">DI-VOID</div>@endif
@if($invoice->status === 'open' && $pays->isNotEmpty())<div class="mark">SEBAGIAN – sisa {{ $rp($invoice->remaining) }}</div>@endif
<div>Kwitansi {{ $no ?? '—' }} · Tagihan {{ $invoice->number }} · Tiket {{ $v?->queue_code }}</div>
<div>{{ $v?->patient?->name }} · No. RM {{ $v?->patient?->mrn }} · {{ $v ? config("erp.payers.{$v->payer_type}") : '' }}</div><hr>
<table>@foreach($invoice->items as $it)@php $cov = collect($coverageByItem[$it->description] ?? []); @endphp
<tr><td>{{ $it->description }}<br><small>{{ $it->qty }} × {{ $rp($it->unit_price) }} · {{ $cov->isNotEmpty() ? $cov->pluck('label')->join(', ') : 'Pasien' }}@if($it->note) · {{ $it->note }}@endif</small></td><td class="r">{{ $rp($it->amount - $cov->sum('amount')) }}</td></tr>@endforeach</table><hr>
<table><tr><td>Total</td><td class="r">{{ $rp($invoice->total) }}</td></tr>
@foreach($invoice->coverage ?? [] as $c)<tr><td>Ditanggung {{ $c['label'] }}</td><td class="r">−{{ $rp($c['amount']) }}</td></tr>@endforeach
@if((float) $invoice->discount_total > 0)<tr><td>Diskon</td><td class="r">−{{ $rp($invoice->discount_total) }}</td></tr>@endif
<tr class="b"><td>Sisa dibayar pasien</td><td class="r">{{ $rp($invoice->total - (float) $invoice->coverage_total - (float) $invoice->discount_total) }}</td></tr></table><hr>
<table>@foreach($pays as $pp)<tr><td>{{ $pp->payer_note ?: 'Pasien' }} · {{ config("erp.cashier_methods.{$pp->method}", $pp->method) }}@if($pp->reference) · Ref {{ $pp->reference }}@endif</td><td class="r">{{ $rp($pp->cash_received ?? $pp->amount) }}</td></tr>
@if((float) $pp->card_fee > 0)<tr><td>Biaya admin kartu kredit</td><td class="r">{{ $rp($pp->card_fee) }}</td></tr>@endif @endforeach
<tr class="b"><td>Total dibayar</td><td class="r">{{ $rp($pays->sum(fn ($x) => (float) ($x->cash_received ?? $x->amount))) }}</td></tr>
<tr><td>Kembalian</td><td class="r">{{ $rp($pays->sum('change_amount')) }}</td></tr></table><hr>
<div>Kasir {{ $pays->first()?->cashier?->name ?? auth()->user()->name }} · {{ ($pays->first()?->paid_at ?? now())->format('d/m/Y H.i') }}</div>
</body></html>

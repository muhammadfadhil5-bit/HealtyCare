<!doctype html><html lang="id"><head><meta charset="utf-8"><title>PO {{ $po->po_no }}</title>
<style>body{font-family:sans-serif;max-width:760px;margin:2rem auto;font-size:13px}table{width:100%;border-collapse:collapse}th,td{border:1px solid #ccc;padding:6px}.r{text-align:right}@media print{button{display:none}}</style></head><body>
<button onclick="window.print()">Cetak / Simpan PDF</button>
<h2>Purchase Order {{ $po->po_no }}</h2>
<p>Kepada: <b>{{ $supplier->name ?? '' }}</b><br>{{ $supplier->address ?? '' }}<br>Tanggal: {{ $po->order_date }} · Termin: {{ $supplier->payment_terms ?? '-' }}</p>
<table><thead><tr><th>Barang</th><th class="r">Jumlah</th><th class="r">Harga</th><th class="r">Subtotal</th></tr></thead>
@foreach($lines as $l)<tr><td>{{ $items[$l->item_id] ?? $l->description }}</td><td class="r">{{ $l->qty + 0 }}</td><td class="r">{{ number_format($l->unit_price, 0, ',', '.') }}</td><td class="r">{{ number_format($l->qty * $l->unit_price, 0, ',', '.') }}</td></tr>@endforeach
<tr><td colspan="3"><b>Total</b></td><td class="r"><b>Rp {{ number_format($po->total, 0, ',', '.') }}</b></td></tr></table>
<p>{{ $po->notes }}</p></body></html>

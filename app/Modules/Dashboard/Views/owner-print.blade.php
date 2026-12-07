<!DOCTYPE html>
<html lang="id"><head><meta charset="utf-8"><title>Dashboard Owner {{ $from->format('d-m-Y') }} sd {{ $to->format('d-m-Y') }}</title>
<style>
    @page { size: A4; margin: 14mm; }
    body { font-family: Arial, sans-serif; font-size: 11px; color: #1f2937; }
    h1 { font-size: 18px; margin: 0 0 2px; color: #0f4c45; } h2 { font-size: 13px; margin: 14px 0 6px; color: #0f4c45; }
    .muted { color: #6b7280; } table { width: 100%; border-collapse: collapse; } th, td { padding: 4px 6px; border-bottom: 1px solid #e5e7eb; text-align: left; }
    th { background: #e6f4f1; } .r { text-align: right; } .grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; }
    .box { border: 1px solid #e5e7eb; border-radius: 6px; padding: 8px; } .big { font-size: 15px; font-weight: bold; }
    .no-print { margin-bottom: 10px; } @media print { .no-print { display: none; } }
</style></head>
<body onload="window.print()">
@php $rp = fn ($n) => 'Rp'.number_format((float) $n, 0, ',', '.'); @endphp
<div class="no-print"><button onclick="window.print()">Cetak / Simpan sebagai PDF</button></div>
<h1>Dashboard Owner</h1>
<div class="muted">Periode {{ $from->translatedFormat('d M Y') }} – {{ $to->translatedFormat('d M Y') }} · {{ $outletId ? $allOutlets->firstWhere('id', $outletId)?->name : 'Semua outlet' }} · dicetak {{ now()->translatedFormat('d M Y H.i') }} oleh {{ $printedBy }}</div>

<h2>Perlu perhatian</h2>
@forelse($alerts as $a)<div>• {{ $a['text'] }}</div>@empty<div class="muted">Tidak ada yang perlu perhatian.</div>@endforelse
@foreach($stale as $n)<div>Angka {{ $n }} mungkin belum lengkap.</div>@endforeach

<h2>Angka utama</h2>
<div class="grid">
    <div class="box">Omzet (total tagihan)<div class="big">{{ $rp($c['revenue']['value']) }}</div><div class="muted">{{ $c['revenue']['cmp']['text'] }}</div></div>
    @if($finance)
        <div class="box">Laba (dari laporan keuangan)<div class="big">{{ $c['profit']['value'] === null ? 'Laba per outlet belum tersedia' : $rp($c['profit']['value']) }}</div><div class="muted">{{ $c['profit']['cmp']['text'] }}</div></div>
        <div class="box">Uang masuk<div class="big">{{ $rp($c['collected']['value']) }}</div><div class="muted">{{ $c['collected']['cmp']['text'] }} · Belum dibayar penjamin {{ $rp($c['unpaid']['value']) }}</div></div>
    @endif
    <div class="box">Kunjungan (klinik)<div class="big">{{ number_format($c['visits']['value'], 0, ',', '.') }}</div><div class="muted">baru {{ $c['visits']['new'] }} · lama {{ $c['visits']['old'] }} · {{ $c['visits']['cmp']['text'] }}</div></div>
    <div class="box">Rata-rata per kunjungan<div class="big">{{ $rp($c['avg']['value']) }}</div><div class="muted">{{ $c['avg']['cmp']['text'] }}</div></div>
</div>

<h2>Per outlet</h2>
<table><thead><tr><th>Outlet</th><th class="r">Omzet</th><th class="r">Kunjungan / transaksi</th><th>Dibanding periode lalu</th><th>Data terakhir</th></tr></thead><tbody>
@foreach($rows as $r)<tr><td>{{ $r['name'] }}</td><td class="r">{{ $rp($r['revenue']) }}</td><td class="r">{{ $r['count'] }}</td><td>{{ $r['cmp']['text'] }}</td><td>{{ $r['last']['text'] }}</td></tr>@endforeach
<tr><th>Total</th><th class="r">{{ $rp(collect($rows)->sum('revenue')) }}</th><th class="r">{{ collect($rows)->where('apotek', false)->sum('count') }}</th><th></th><th></th></tr>
</tbody></table>

<h2>Sekilas rincian</h2>
<div class="grid">
    <div class="box"><b>Penjamin</b>@foreach($payers as $p)<div>{{ $p['label'] }}: {{ $p['count'] }} ({{ $p['pct'] }}%)</div>@endforeach</div>
    <div class="box"><b>Layanan teratas</b>@forelse($services as $s)<div>{{ $s['label'] }} · {{ $rp($s['value']) }}</div>@empty<div class="muted">Belum ada data.</div>@endforelse</div>
    <div class="box"><b>Obat terlaris</b>@forelse($drugs as $d)<div>{{ $d['label'] }} · {{ number_format($d['value'], 0, ',', '.') }}</div>@empty<div class="muted">Belum ada data.</div>@endforelse</div>
    @if($finance && $fees)<div class="box"><b>Fee dokter</b><div>{{ $rp($fees['total']) }} ({{ $fees['pct'] }}% dari omzet klinik)</div></div>@endif
</div>
</body></html>

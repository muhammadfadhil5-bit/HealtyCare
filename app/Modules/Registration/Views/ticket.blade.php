<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Tiket {{ $visit->queue_code }}</title>
    <style>
        @page { size: 58mm auto; margin: 3mm; }
        body { font-family: ui-sans-serif, system-ui, sans-serif; color: #000; margin: 0; padding: 8px; width: 52mm; }
        .c { text-align: center; } .outlet { font-weight: 700; font-size: 13px; }
        .no { font-size: 46px; font-weight: 800; letter-spacing: 1px; margin: 6px 0; line-height: 1; }
        .poli { font-size: 15px; font-weight: 700; }
        hr { border: 0; border-top: 1px dashed #000; margin: 8px 0; }
        table { width: 100%; font-size: 11px; border-collapse: collapse; } td { padding: 1px 0; vertical-align: top; } td:first-child { width: 42%; color: #333; }
        .reprint { margin-top: 6px; font-size: 11px; font-weight: 700; border: 1px solid #000; padding: 2px; }
        .foot { font-size: 10px; margin-top: 8px; }
        @media screen { body { margin: 16px auto; box-shadow: 0 0 0 1px #ddd; } .actions { margin-top: 12px; text-align: center; } }
        @media print { .actions { display: none; } }
    </style>
</head>
<body>
@php
    // [asumsi spec] Nama disingkat untuk privasi: "Budi Santoso" → "Budi S."
    $parts = preg_split('/\s+/', trim($visit->patient->name));
    $shortName = $parts[0].(count($parts) > 1 ? ' '.mb_strtoupper(mb_substr(end($parts), 0, 1)).'.' : '');
@endphp
    <div class="c outlet">{{ $outlet->name }}</div>
    <hr>
    <div class="c">Nomor antrian</div>
    <div class="c no">{{ $visit->queue_code }}</div>
    <div class="c poli">{{ $polis[$visit->poli] ?? $visit->poli }}</div>
    <hr>
    <table>
        <tr><td>Dokter</td><td>{{ $doctorName ?? '—' }}</td></tr>
        <tr><td>No. RM</td><td>{{ $visit->patient->mrn }}</td></tr>
        <tr><td>Pasien</td><td>{{ $shortName }}</td></tr>
        <tr><td>Kunjungan</td><td>{{ $visit->created_at->format('d/m/Y H:i') }}</td></tr>
        <tr><td>Penjamin</td><td>{{ config("erp.payers.{$visit->payer_type}", $visit->payer_type) }}</td></tr>
    </table>
    @if($visit->ticket_print_count > 1)<div class="c reprint">Cetak ulang ke-{{ $visit->ticket_print_count }}</div>@endif
    <div class="c foot">Silakan menunggu panggilan ke ruang triase.<br>Nomor ini dipakai sampai selesai.</div>
    <div class="actions"><button onclick="window.print()">Cetak</button></div>
    @if(request()->boolean('auto'))<script>window.addEventListener('load', () => { window.print(); });</script>@endif
</body>
</html>

<!DOCTYPE html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Verifikasi Surat Rujukan</title>
<style>body{font-family:sans-serif;max-width:480px;margin:24px auto;padding:0 16px;font-size:15px;line-height:1.5}td{padding:3px 8px 3px 0}.ok{color:#15803d;font-weight:bold}.bad{color:#b91c1c;font-weight:bold}</style></head>
<body>
<h1 style="font-size:18px">Verifikasi Surat Rujukan</h1>
<p class="ok">Surat ini tercatat di {{ $outlet?->name }}.</p>
<table>
    <tr><td>Nomor surat</td><td>{{ $r->number }}</td></tr>
    <tr><td>Pasien</td><td>{{ $mask }}</td></tr>
    <tr><td>Tanggal</td><td>{{ $r->created_at->format('d/m/Y') }}</td></tr>
    <tr><td>Tujuan</td><td>{{ $r->facility_name }}</td></tr>
    <tr><td>Dokter</td><td>{{ $r->doctor?->name }}</td></tr>
    <tr><td>Versi berlaku</td><td>{{ $r->revision ? 'Revisi ke-'.$r->revision : 'Asli' }}</td></tr>
</table>
@if($r->revision)<p class="bad">Surat versi sebelum revisi ke-{{ $r->revision }} tidak berlaku.</p>@endif
</body></html>

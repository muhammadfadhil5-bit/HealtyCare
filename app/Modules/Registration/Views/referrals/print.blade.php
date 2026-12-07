<!DOCTYPE html>
<html lang="id"><head><meta charset="utf-8"><title>Surat Rujukan {{ $r->number }}</title>
<style>body{font-family:sans-serif;max-width:720px;margin:24px auto;font-size:14px;line-height:1.5}h1{font-size:18px;text-align:center;margin:16px 0 4px}table td{padding:2px 8px 2px 0;vertical-align:top}.mark{text-align:center;font-weight:bold;letter-spacing:2px;color:#b91c1c}.foot{display:flex;justify-content:space-between;align-items:flex-end;margin-top:32px}.qr{border:1px solid #333;padding:6px;font-size:11px;text-align:center;width:180px;word-break:break-all}@media print{button,.no-print{display:none}}</style></head>
<body onload="window.print()">
@php $p = $r->patient; @endphp
<div><strong>{{ $outlet->name }}</strong><br>{{ $outlet->address ?? '' }}@if($outlet->license_no ?? null)<br>No. izin {{ $outlet->license_no }}@endif</div>
<h1>SURAT RUJUKAN</h1>
@if($copy)<div class="mark" data-mark>SALINAN ke-{{ $copy }}</div>@endif
@if($r->revision)<div class="mark" data-mark>REVISI ke-{{ $r->revision }}</div>@endif
<p style="text-align:center">No. {{ $r->number }}@if($r->bpjs_no) · No. rujukan BPJS {{ $r->bpjs_no }}@endif</p>
<table>
    <tr><td>Kepada</td><td>: {{ $r->facility_name }}, {{ config('erp.referral_specialties')[$r->specialty] ?? $r->specialty }}</td></tr>
    <tr><td>Nama pasien</td><td>: {{ $p->name }}</td></tr>
    <tr><td>Tanggal lahir / JK</td><td>: {{ optional($p->birth_date)->format('d/m/Y') }} / {{ $p->sex }}</td></tr>
    <tr><td>No. RM / NIK</td><td>: {{ $p->mrn }} / {{ $p->nik ?? '—' }}</td></tr>
    <tr><td>Penjamin</td><td>: {{ config('erp.payers.'.$r->payer_type) }}</td></tr>
    <tr><td>Diagnosa</td><td>: {{ $r->dx['icd10'] ?? '' }} {{ $r->dx['name'] ?? '' }}</td></tr>
    <tr><td>Alasan rujuk</td><td>: {{ $r->reason }}</td></tr>
    <tr><td>Hasil pemeriksaan</td><td style="white-space:pre-line">: {{ $r->findings }}</td></tr>
    <tr><td>Terapi diberikan</td><td style="white-space:pre-line">: {{ $r->therapy }}</td></tr>
    <tr><td>Tingkat kegawatan</td><td>: {{ \App\Models\Referral::URGENCY[$r->urgency] ?? '' }}</td></tr>
</table>
<div class="foot">
    {{-- QR verifikasi: tautan ke halaman publik minimal (PT-3). --}}
    <div class="qr" data-qr="{{ route('referrals.verify', $r->verify_token) }}">Verifikasi keaslian:<br>{{ route('referrals.verify', $r->verify_token) }}</div>
    <div>{{ $r->created_at->format('d/m/Y') }}<br>Dokter pemeriksa<br><br><br>( {{ $r->doctor?->name }} )</div>
</div>
<button onclick="window.print()">Cetak</button> @auth<a href="{{ route('referrals.index') }}" class="no-print" style="margin-left:8px">Kembali ke daftar Rujukan</a>@endauth
</body></html>

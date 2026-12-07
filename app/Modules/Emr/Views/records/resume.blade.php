<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><title>Resume Medis {{ $p->name }}</title>
<style>body{font-family:Arial,sans-serif;font-size:11pt;margin:18mm}h2,h3{margin:0 0 4px}td{vertical-align:top;padding:2px 6px}</style></head>
<body onload="window.print()">
<h2>{{ $outlet?->name }}</h2><div>{{ $outlet?->address }}@if($outlet?->license_no) · Izin {{ $outlet->license_no }}@endif</div><hr>
<h3>Resume Medis</h3>
<table>
<tr><td>Pasien</td><td>{{ $p->name }} · Lahir {{ $p->birth_date?->format('d/m/Y') }} · No. RM {{ $p->mrn }}@if($p->nik) · NIK {{ $p->nik }}@endif</td></tr>
<tr><td>Kunjungan</td><td>{{ $e['date']->format('d/m/Y') }} · {{ $e['poli'] }} · {{ $e['doctor'] }}</td></tr>
<tr><td>Keluhan</td><td>{{ $e['complaint'] }}</td></tr>
<tr><td>Diagnosa</td><td>{{ $e['dx_primary'] }}@if($e['dx_extra']->isNotEmpty()); {{ $e['dx_extra']->join('; ') }}@endif</td></tr>
<tr><td>Tindakan</td><td>{{ $e['procedures']->pluck('name')->join(', ') ?: '—' }}</td></tr>
<tr><td>Obat</td><td>{{ $e['drugs']->map(fn ($d) => ($d['given'] ?: $d['name']).' '.$d['qty'].' ('.$d['instruction'].')')->join('; ') ?: '—' }}</td></tr>
<tr><td>Penunjang</td><td>{{ $e['results']->where('final', true)->map(fn ($r) => $r['name'].': '.$r['text'].($r['flag'] === 'kritis' ? ' (Kritis)' : '').($r['corrected'] ? ' (Dikoreksi)' : ''))->join('; ') ?: '—' }}</td></tr>
<tr><td>Rujukan</td><td>{{ $e['referral'] ? trim(($e['referral']['to'] ?? '').' '.($e['referral']['poli'] ?? '')) : '—' }}</td></tr>
</table>
<p style="margin-top:24px">Dokter pemeriksa: {{ $e['doctor'] }}<br>Dicetak {{ now()->format('d/m/Y H.i') }} oleh {{ auth()->user()->name }} · Keperluan: {{ $purpose }}</p>
</body></html>

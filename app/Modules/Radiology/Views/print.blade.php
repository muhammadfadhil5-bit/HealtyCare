<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><title>Hasil Radiologi {{ $o->visit->queue_code }}</title>
<style>body{font-family:Arial,sans-serif;font-size:11pt;margin:20mm}</style></head>
<body onload="window.print()">
<h2 style="margin:0">{{ $outlet?->name }}</h2>
<h3>Hasil Pemeriksaan Radiologi</h3>
<p>{{ $o->visit->patient->name }} · Lahir {{ $o->visit->patient->birth_date?->format('d/m/Y') }} · No. RM {{ $o->visit->patient->mrn }} · Tiket {{ $o->visit->queue_code }}</p>
<p><b>Pemeriksaan:</b> {{ $o->exam_name }}</p>
<p><b>Temuan:</b><br>{!! nl2br(e($o->findings)) !!}</p>
<p><b>Kesan:</b><br>{!! nl2br(e($o->impression)) !!}</p>
<p>Dokter pembaca: {{ $o->read_by_name }} · {{ $o->read_at?->format('d/m/Y H.i') }}@if($o->corrected) (Dikoreksi)@endif</p>
</body></html>

<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><title>Label sampel {{ $orders->first()->sample_code }}</title>
<style>body{font-family:Arial,sans-serif;margin:0}.label{width:60mm;border:1px dashed #999;padding:3mm;font-size:9pt;line-height:1.3}.code{font-family:monospace;font-size:11pt;font-weight:bold}@media print{.label{border:0}}</style></head>
<body onload="window.print()">
@php $o = $orders->first(); @endphp
<div class="label">
    <div><b>{{ $visit->patient->name }}</b></div>
    <div>Lahir {{ $visit->patient->birth_date?->format('d/m/Y') }} · RM {{ $visit->patient->mrn }}</div>
    <div>Tiket {{ $visit->queue_code }}</div>
    <div class="code">{{ $o->sample_code }}</div>
    <div>{{ $orders->pluck('sample_type')->filter()->unique()->join(', ') ?: 'Sampel' }}</div>
    <div>{{ $orders->pluck('test_name')->join(', ') }}</div>
    <div>Diambil {{ $o->sampled_at?->format('d/m/Y H.i') }}</div>
</div>
</body></html>

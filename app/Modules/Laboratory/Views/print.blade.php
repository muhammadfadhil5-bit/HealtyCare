<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><title>Hasil Lab {{ $visit->queue_code }}</title>
<style>body{font-family:Arial,sans-serif;font-size:11pt;margin:20mm}table{width:100%;border-collapse:collapse}th,td{border-bottom:1px solid #ccc;padding:4px;text-align:left}.k{font-weight:bold}</style></head>
<body onload="window.print()">
@php $o = $orders->first(); $prev = $orders->flatMap(fn ($x) => $x->versions ?? []); @endphp
<h2 style="margin:0">{{ $outlet?->name }}</h2>
<h3>Hasil Pemeriksaan Laboratorium</h3>
<p>{{ $visit->patient->name }} · Lahir {{ $visit->patient->birth_date?->format('d/m/Y') }} · No. RM {{ $visit->patient->mrn }} · Tiket {{ $visit->queue_code }}<br>
Dokter pengirim: {{ $o->doctor_name }} · Sampel diambil: {{ $o->sampled_at?->format('d/m/Y H.i') }} · Divalidasi: {{ $orders->max('validated_at')?->format('d/m/Y H.i') }} oleh {{ $orders->sortByDesc('validated_at')->first()->validated_by_name }}@if($orders->pluck('result_by_name')->filter()->isNotEmpty()) · Diisi oleh {{ $orders->pluck('result_by_name')->filter()->unique()->join(', ') }}@endif @if($orders->contains('self_validated', true)) (validasi sendiri)@endif</p>
@if($prev->isNotEmpty())<p><b>Hasil koreksi, menggantikan hasil tanggal {{ \Illuminate\Support\Carbon::parse($prev->first()['validated_at'])->format('d/m/Y H.i') }}</b></p>@endif
<table><thead><tr><th>Pemeriksaan</th><th>Nilai</th><th>Satuan</th><th>Nilai rujukan</th><th>Penanda</th></tr></thead><tbody>
@foreach($orders as $r)@if($r->result_components)<tr><td colspan="5"><b>{{ $r->test_name }}</b>@if($r->corrected) (Dikoreksi)@endif</td></tr>@foreach($r->result_components as $c)<tr><td style="padding-left:16px">{{ $c['name'] }}</td><td class="{{ $c['flag'] === 'kritis' ? 'k' : '' }}">{{ $c['value'] }}</td><td>{{ $c['unit'] }}</td><td>{{ $c['ref'] }}</td><td>{{ \App\Core\Support\LabStatus::FLAGS[$c['flag']] ?? '' }}</td></tr>@endforeach @continue @endif<tr><td>{{ $r->test_name }}</td><td class="{{ $r->result_flag === 'kritis' ? 'k' : '' }}">{{ $r->result_value }}</td><td>{{ $r->unit }}</td><td>{{ $r->ref_range }}</td><td>{{ \App\Core\Support\LabStatus::FLAGS[$r->result_flag] ?? '' }}@if($r->corrected) (Dikoreksi)@endif</td></tr>@endforeach
</tbody></table>
@if($o->result_notes)<p>Catatan analis: {{ $o->result_notes }}</p>@endif
</body></html>

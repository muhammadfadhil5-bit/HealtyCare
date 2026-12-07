@extends('layouts.app')
@section('title', 'Laporan BOR/ALOS')
@section('content')
@include('inpatient::_nav', ['title' => 'Laporan Indikator Rawat Inap'])
@php $classes = \App\Core\Inpatient\InpatientService::classes(); $rp = fn ($n) => 'Rp'.number_format((float) $n, 0, ',', '.'); @endphp
<form class="mb-4 flex flex-wrap items-end gap-2 text-sm">
    <label class="form-control flex flex-col gap-1"><span class="label-text">Dari</span><input type="date" name="from" value="{{ $from->toDateString() }}" class="input input-bordered input-sm"></label>
    <label class="form-control flex flex-col gap-1"><span class="label-text">Sampai</span><input type="date" name="to" value="{{ $to->toDateString() }}" class="input input-bordered input-sm"></label>
    <button class="btn btn-sm">Tampilkan</button>
    <button type="button" class="btn btn-sm btn-ghost" onclick="window.print()">Cetak</button>
</form>
<div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4" data-indicators>
    @foreach([
        ['BOR', $r['bor'].'%', 'Pemakaian tempat tidur. Ideal 60–85%.', $r['bor'] >= 60 && $r['bor'] <= 85],
        ['ALOS', $r['alos'].' hari', 'Rata-rata lama rawat. Ideal 6–9 hari.', $r['discharged'] && $r['alos'] >= 6 && $r['alos'] <= 9],
        ['BTO', $r['bto'].' kali', 'Pemakaian 1 tempat tidur dalam periode. Ideal 40–50 kali/tahun.', null],
        ['TOI', $r['toi'].' hari', 'Rata-rata tempat tidur kosong antar pasien. Ideal 1–3 hari.', $r['discharged'] && $r['toi'] >= 1 && $r['toi'] <= 3],
    ] as [$k, $v, $hint, $ok])
        <div class="rounded-xl bg-base-100 p-4 shadow"><div class="text-sm text-base-content/65">{{ $k }}</div><div class="text-2xl font-semibold">{{ $v }}</div>
            <div class="text-xs text-base-content/65">{{ $hint }}</div>@if($ok !== null)<div class="mt-1 text-xs {{ $ok ? 'text-success' : 'text-warning' }}">{{ $ok ? 'Dalam rentang ideal' : 'Di luar rentang ideal' }}</div>@endif</div>
    @endforeach
</div>
<div class="mt-4 grid gap-4 lg:grid-cols-2">
    <div class="rounded-xl bg-base-100 p-4 text-sm shadow"><h2 class="mb-2 font-semibold">Ringkasan periode ({{ $r['days'] }} hari)</h2>
        <table class="table table-sm"><tbody>
            <tr><td>Tempat tidur (kamar aktif)</td><td class="text-right">{{ $r['beds'] }}</td></tr>
            <tr><td>Hari perawatan (sensus harian)</td><td class="text-right">{{ $r['patient_days'] }}</td></tr>
            <tr><td>Pasien masuk</td><td class="text-right">{{ $r['admitted'] }}</td></tr>
            <tr><td>Pasien keluar (check-out)</td><td class="text-right">{{ $r['discharged'] }}</td></tr>
            @foreach(['pulang' => 'Pulang', 'aps' => 'Pulang paksa (APS)', 'meninggal' => 'Meninggal'] as $k => $l)<tr><td class="pl-6">{{ $l }}</td><td class="text-right">{{ $r['by_type'][$k] ?? 0 }}</td></tr>@endforeach
            <tr><td>Pendapatan tarif kamar</td><td class="text-right">{{ $rp($r['room_revenue']) }}</td></tr>
        </tbody></table></div>
    <div class="rounded-xl bg-base-100 p-4 text-sm shadow"><h2 class="mb-2 font-semibold">BOR per kelas</h2>
        <table class="table table-sm"><thead><tr><th>Kelas</th><th class="text-right">Tempat tidur</th><th class="text-right">Hari perawatan</th><th class="text-right">BOR</th></tr></thead><tbody>
            @forelse($r['by_class'] as $code => $c)<tr><td>{{ $classes[$code] ?? $code }}</td><td class="text-right">{{ $c['beds'] }}</td><td class="text-right">{{ $c['patient_days'] }}</td><td class="text-right">{{ $c['bor'] }}%</td></tr>
            @empty<tr><td colspan="4" class="text-base-content/65">Belum ada kamar.</td></tr>@endforelse
        </tbody></table></div>
</div>
<div class="mt-4 rounded-xl bg-base-100 p-4 text-sm shadow"><h2 class="mb-2 font-semibold">Sensus harian</h2>
    @php $max = max(1, $r['beds'], ...array_values($r['census'] ?: [0])); @endphp
    <div class="flex h-32 items-end gap-px" role="img" aria-label="Grafik jumlah pasien dirawat per hari">
        @foreach($r['census'] as $d => $n)<div class="flex-1 bg-primary/60" style="height: {{ $n / $max * 100 }}%" title="{{ \Carbon\Carbon::parse($d)->format('d/m') }}: {{ $n }} pasien"></div>@endforeach
    </div>
    <div class="mt-1 flex justify-between text-xs text-base-content/65"><span>{{ $from->format('d/m') }}</span><span>{{ $to->format('d/m') }}</span></div>
</div>
<p class="mt-3 text-xs text-base-content/65">Rumus Depkes: BOR = hari perawatan ÷ (tempat tidur × hari periode) × 100%. ALOS = total lama rawat pasien keluar ÷ pasien keluar. BTO = pasien keluar ÷ tempat tidur. TOI = (tempat tidur × hari periode − hari perawatan) ÷ pasien keluar. Asumsi: 1 kamar = 1 tempat tidur; masuk dan keluar di hari yang sama dihitung 1 hari.</p>
@endsection

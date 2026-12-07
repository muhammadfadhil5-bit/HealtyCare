@extends('layouts.app')
@section('title', 'Piutang')
@section('content')
@php $rp = fn ($v) => ((float) $v < 0 ? '−' : '').'Rp'.number_format(abs((float) $v), 0, ',', '.'); $isFinance = auth()->user()->role !== 'owner' && auth()->user()->can('finance.manage'); $isOwner = auth()->user()->role === 'owner'; @endphp
@php $badge = ['Lunas' => 'badge-success', 'Dihapusbukukan' => 'badge-ghost', 'Lunas sebagian' => 'badge-info', 'Ditagih' => 'badge-warning', 'Belum ditagih' => 'badge-outline']; @endphp
<x-page-header title="Piutang" subtitle="Uang yang belum dibayar BPJS, asuransi, dan perusahaan. Jatuh tempo mengikuti termin di data penjamin (bawaan 30 hari)." />
@include('finance::_tabs')
<div class="card bg-base-100 shadow-sm overflow-x-auto"><table class="table table-sm">
    <thead><tr><th>Penjamin</th><th>Tagihan</th><th class="text-right">Nilai</th><th class="text-right">Sisa</th><th>Jatuh tempo</th><th>Umur</th><th>Status</th><th></th></tr></thead>
    <tbody>@forelse($rows as $r)<tr>
        <td>{{ $r->payer_label }}</td><td class="font-mono text-xs">{{ $invoices[$r->invoice_id] ?? '—' }}</td>
        <td class="text-right">{{ $rp($r->amount) }}</td><td class="text-right">{{ $rp(max(0, $r->rest)) }}</td>
        <td>{{ \Illuminate\Support\Carbon::parse($r->due)->format('d/m/Y') }}</td><td>{{ $r->age }}</td>
        <td><span class="badge badge-sm {{ $badge[$r->label] }}">{{ $r->label }}</span>@if($r->pending)<div class="text-xs text-info">Hapus buku menunggu Owner</div>@endif</td>
        <td>@if($isFinance && $r->rest > 0)<div class="flex flex-wrap gap-1">
            @unless($r->billed)<form method="POST" action="{{ route('finance.receivables.billed', $r->id) }}">@csrf<button class="btn btn-ghost btn-xs">Tandai ditagih</button></form>@endunless
            <button class="btn btn-xs btn-primary" onclick="document.getElementById('pay-{{ $r->id }}').showModal()">Catat Pelunasan</button>
            @unless($r->pending)<button class="btn btn-xs" onclick="document.getElementById('wo-{{ $r->id }}').showModal()">Ajukan Hapus Buku</button>@endunless</div>
            <dialog id="pay-{{ $r->id }}" class="modal"><form method="POST" action="{{ route('finance.receivables.pay', $r->id) }}" class="modal-box space-y-3">@csrf
                <h3 class="font-semibold">Catat Pelunasan · {{ $r->payer_label }}</h3><p class="text-sm">Sisa piutang {{ $rp($r->rest) }}. Uang masuk ke Bank.</p>
                <input type="number" name="amount" value="{{ $r->rest }}" class="input input-bordered w-full" aria-label="Nominal"><input type="date" name="date" value="{{ today()->toDateString() }}" class="input input-bordered w-full" aria-label="Tanggal">
                <div class="modal-action"><button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">Batal</button><button class="btn btn-primary">Simpan</button></div></form></dialog>
            <dialog id="wo-{{ $r->id }}" class="modal"><form method="POST" action="{{ route('finance.receivables.writeoff', $r->id) }}" class="modal-box space-y-3">@csrf
                <h3 class="font-semibold">Ajukan Hapus Buku</h3><p class="text-sm">Bagian klaim yang ditolak penjamin dan tidak bisa ditagih lagi. Perlu persetujuan Owner.</p>
                <input type="number" name="amount" placeholder="Nominal ditolak" class="input input-bordered w-full" aria-label="Nominal ditolak"><input name="reason" placeholder="Alasan / no. surat penolakan" class="input input-bordered w-full" aria-label="Alasan">
                <div class="modal-action"><button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">Batal</button><button class="btn btn-primary">Ajukan</button></div></form></dialog>
        @endif</td></tr>
    @empty<tr><td colspan="8" class="text-center text-base-content/60">Belum ada piutang penjamin.</td></tr>@endforelse</tbody>
</table></div>
@endsection

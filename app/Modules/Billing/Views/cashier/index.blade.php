@extends('layouts.app')
@section('title', 'Kasir')
@section('content')
@php $rp = fn ($n) => 'Rp'.number_format((float) $n, 0, ',', '.'); @endphp
@include('billing::cashier._nav', ['title' => 'Kasir'])
@if(! $shift)<div class="alert alert-warning mb-4 text-sm" role="status">Buka shift dulu sebelum menerima pembayaran. <a class="link font-medium" href="{{ route('billing.shift') }}">Buka Shift</a></div>@endif
@if($pendingApprovals)<div class="alert alert-info mb-4 text-sm"><a class="link" href="{{ route('billing.approvals') }}">{{ $pendingApprovals }} pengajuan menunggu persetujuan</a></div>@endif
<div class="mb-3 flex flex-wrap items-center justify-between gap-2">
    <div role="tablist" class="tabs tabs-box w-fit">@foreach($f === null ? [] : \App\Modules\Billing\Http\CashierController::FILTERS as $k => $l)<a role="tab" href="{{ route('billing.index', ['f' => $k, 'q' => $q ?: null]) }}" class="tab {{ $f === $k ? 'tab-active' : '' }}">{{ $l }}</a>@endforeach</div>
    <form method="GET" class="flex gap-2"><input type="hidden" name="f" value="{{ $f }}"><label class="sr-only" for="bq">Cari</label><input id="bq" name="q" value="{{ $q }}" placeholder="Tiket, nama, atau No. RM" class="input input-bordered input-sm min-h-11 w-64"><button class="btn btn-sm min-h-11">Cari</button></form>
</div>
<div class="bg-base-100 rounded-xl shadow overflow-x-auto"><table class="table text-sm">
    <thead class="bg-base-200 text-base-content/65"><tr><th>Tiket</th><th>Pasien</th><th class="hidden xl:table-cell">Penjamin</th><th class="hidden lg:table-cell text-right">Total tagihan</th><th class="text-right">Sisa dibayar pasien</th><th>Status</th><th></th></tr></thead>
    <tbody>@forelse($invoices as $i)
        @php $v = $i->visit; @endphp
        <tr><td class="font-mono">{{ $v?->queue_code ?? '—' }}</td><td>{{ $v?->patient?->name ?? '—' }}<div class="text-xs text-base-content/65">{{ $v?->patient?->mrn }}</div>
                @php $adm = \App\Models\Admission::where('invoice_id', $i->id)->whereNotNull('checked_in_at')->latest()->first(); @endphp
                @if($adm && \App\Core\Inpatient\InpatientService::depositOverdue($adm))<div class="text-xs font-semibold text-error">Deposit lewat 24 jam</div>@endif</td>
            <td class="hidden xl:table-cell">{{ $v ? config("erp.payers.{$v->payer_type}") : '—' }}@if($v?->payer_requested) <span class="text-xs text-warning">(sementara)</span>@endif</td>
            <td class="hidden lg:table-cell text-right tabular-nums">{{ $rp($i->total) }}</td><td class="text-right tabular-nums font-medium whitespace-nowrap">{{ $rp($i->remaining) }}</td>
            <td><span class="badge badge-sm whitespace-nowrap {{ $i->status === 'paid' ? 'badge-success' : ($i->paid > 0 ? 'badge-warning' : 'badge-ghost') }}">{{ $i->status_label }}</span></td>
            <td class="text-right whitespace-nowrap"><button type="button" class="btn btn-sm btn-ghost btn-square" title="Lihat tagihan" aria-label="Lihat tagihan" onclick="document.getElementById('invoice-preview-{{ $i->id }}').showModal()"><x-menu-icon name="eye" /><span class="sr-only">Lihat tagihan</span></button>
                @if($i->status === 'open')<a class="btn btn-sm btn-primary" href="{{ route('billing.show', $i) }}">Bayar</a>@endif</td></tr>
    @empty<tr><td colspan="7" class="text-base-content/65">Tidak ada tagihan.</td></tr>@endforelse</tbody>
</table></div>
<x-pagination :items="$invoices" label="tagihan" />
@foreach($invoices as $i)
@php $v = $i->visit; @endphp
<dialog id="invoice-preview-{{ $i->id }}" class="modal" data-invoice-preview>
    <div class="modal-box max-w-4xl bg-base-200 p-4 sm:p-6 text-sm">
        @include('billing::cashier._paper', ['inv' => $i])
        <div class="modal-action"><form method="dialog"><button class="btn btn-sm btn-ghost">Tutup</button></form><a class="btn btn-sm {{ $i->status === 'open' ? 'btn-primary' : 'btn-outline btn-square' }}" href="{{ route('billing.show', $i) }}" @if($i->status !== 'open') title="Buka tagihan" aria-label="Buka tagihan" @endif>@if($i->status === 'open') Bayar @else <x-menu-icon name="eye" /><span class="sr-only">Buka tagihan</span>@endif</a></div>
    </div>
    <form method="dialog" class="modal-backdrop"><button>Tutup</button></form>
</dialog>
@endforeach
@endsection

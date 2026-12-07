@extends('layouts.app')
@section('title', 'Persetujuan Kasir')
@section('content')
@php $rp = fn ($n) => 'Rp'.number_format((float) $n, 0, ',', '.'); @endphp
@include('billing::cashier._nav', ['title' => 'Persetujuan'])
<div class="bg-base-100 rounded-xl shadow overflow-x-auto"><table class="table text-sm">
    <thead class="bg-base-200 text-base-content/65"><tr><th>Waktu</th><th>Jenis</th><th>Pasien / tagihan</th><th class="text-right">Nominal</th><th>Alasan</th><th>Diajukan</th><th>Status</th><th></th></tr></thead>
    <tbody>@forelse($requests as $r)
        <tr><td>{{ $r->created_at->format('d/m H.i') }}</td><td>{{ \App\Models\BillingRequest::TYPES[$r->type] }}@if($r->refund_method) ({{ ucfirst($r->refund_method) }})@endif</td>
            <td>{{ $r->invoice?->visit?->patient?->name }}<div class="text-xs"><a class="link" href="{{ route('billing.show', $r->invoice) }}">{{ $r->invoice?->number }}</a></div></td>
            <td class="text-right tabular-nums">{{ $rp($r->amount) }}@if($r->percent) ({{ (float) $r->percent }}%)@endif</td><td>{{ $r->reason }}@if($r->responsible_name)<div class="text-xs text-base-content/65">PJ: {{ $r->responsible_name }} · {{ $r->responsible_phone }}</div>@endif</td><td>{{ $r->requester?->name }}</td>
            <td>{{ \App\Models\BillingRequest::STATUS[$r->status] }}@if($r->decider)<div class="text-xs text-base-content/65">{{ $r->decider->name }}@if($r->reject_reason) · {{ $r->reject_reason }}@endif</div>@endif</td>
            <td>@if($r->status === 'pending')
                <form method="POST" action="{{ route('billing.decide', $r) }}" class="flex flex-wrap gap-1">@csrf
                    <button name="decision" value="approve" class="btn btn-xs btn-primary">Setujui</button>
                    <input name="reject_reason" placeholder="Alasan tolak" aria-label="Alasan tolak" class="input input-bordered input-xs w-28"><button name="decision" value="reject" class="btn btn-xs btn-outline">Tolak</button></form>
            @endif</td></tr>
    @empty<tr><td colspan="8" class="text-base-content/65">Belum ada pengajuan.</td></tr>@endforelse</tbody>
</table></div>
@endsection

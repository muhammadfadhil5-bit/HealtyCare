@extends('layouts.app')
@section('title', 'Deposit Rawat Inap')
@section('content')
@php $rp = fn ($n) => 'Rp'.number_format((float) $n, 0, ',', '.'); $IP = \App\Core\Inpatient\InpatientService::class; @endphp
@include('billing::cashier._nav', ['title' => 'Deposit Rawat Inap'])
@if(! $shift)<div class="alert alert-warning mb-4 text-sm">Buka shift dulu sebelum menerima deposit. <a class="link" href="{{ route('billing.shift') }}">Buka Shift</a></div>@endif
<h2 class="mb-2 font-semibold">Sebelum check-in</h2>
<div class="grid gap-3 md:grid-cols-2">
@forelse($reqs as $r)
    <div class="rounded-xl bg-base-100 p-4 shadow text-sm"><strong>{{ $r->patient->name }}</strong> · {{ \App\Models\RoomRequest::SOURCE[$r->source] }} · {{ $IP::classes()[$r->room_class] ?? $r->room_class }}
        <div>Deposit {{ $rp($IP::depositPaid($r->invoice_id)) }} dari {{ $rp($IP::depositNominal($r)) }}</div>
        @if($shift && $r->invoice_id)@include('billing::cashier._deposit_form', ['inv' => \App\Models\Invoice::find($r->invoice_id), 'nominal' => max(0, $IP::depositNominal($r) - $IP::depositPaid($r->invoice_id))])@endif
    </div>
@empty<p class="text-sm text-base-content/65">Tidak ada.</p>@endforelse
</div>
<h2 class="mb-2 mt-6 font-semibold">Sedang dirawat, deposit belum lunas</h2>
<div class="grid gap-3 md:grid-cols-2">
@forelse($adms as $a)
    <div class="rounded-xl bg-base-100 p-4 shadow text-sm"><strong>{{ $a->patient->name }}</strong> · kamar {{ $a->room_code }} · masuk {{ $a->checked_in_at->format('d/m H.i') }}
        @if($IP::depositOverdue($a))<div class="font-semibold text-error">Deposit lewat 24 jam</div>@endif
        <div>Deposit {{ $rp($IP::depositPaid($a->invoice_id)) }} dari {{ $rp($IP::depositNominal($a)) }}</div>
        @if($shift)@include('billing::cashier._deposit_form', ['inv' => \App\Models\Invoice::find($a->invoice_id), 'nominal' => max(0, $IP::depositNominal($a) - $IP::depositPaid($a->invoice_id))])@endif
    </div>
@empty<p class="text-sm text-base-content/65">Tidak ada.</p>@endforelse
</div>
@endsection

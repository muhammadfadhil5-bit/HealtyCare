@extends('layouts.app')
@section('title', 'Penjamin & Klaim')
@section('content')
<x-page-header title="Penjamin & Klaim" subtitle="Klaim ke penjamin dari tagihan yang ditanggung." />
<x-module-tabs module="Insurance" />
<form method="POST" action="{{ route('claims.generate') }}" class="bg-base-100 rounded-xl shadow p-4 mb-4 text-sm flex items-center gap-3 max-w-xl">@csrf<span class="flex-1">{{ $pending }} tagihan dengan tanggungan penjamin belum dibuatkan klaim.</span><button class="bg-primary text-base-100 rounded-lg px-4 py-2 btn">Buat klaim draft</button></form>
<div class="bg-base-100 rounded-xl shadow overflow-x-auto"><table class="w-full text-sm table"><thead class="bg-base-200 text-left text-base-content/65"><tr><th class="p-3">Tagihan</th><th>Penjamin</th><th class="text-right">Nilai</th><th class="p-3">Status</th></tr></thead>
    @forelse($claims as $c)<tr class="border-t"><td class="p-3">{{ $c->invoice_number }}</td><td>{{ $insurers[$c->insurer_id] ?? '' }}</td><td class="text-right">{{ number_format($c->amount, 0, ',', '.') }}</td><td class="p-3"><span class="badge badge-sm badge-soft {{ ["draft" => "badge-ghost", "submitted" => "badge-info", "paid" => "badge-success", "rejected" => "badge-error"][$c->status] ?? "badge-ghost" }}">{{ ucfirst((string) $c->status) }}</span> <a class="link link-primary ml-2" href="{{ route('entity.edit', ['entity' => 'claims', 'id' => $c->id]) }}">ubah</a></td></tr>@empty<tr><td class="p-4 text-base-content/65" colspan="4">Belum ada klaim.</td></tr>@endforelse</table></div>
<x-pagination :items="$claims" label="klaim" />
@endsection

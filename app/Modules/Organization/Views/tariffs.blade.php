@extends('layouts.app')
@section('title', 'Tarif')
@section('content')
@php $cats = ['konsultasi' => 'Konsultasi', 'tindakan' => 'Tindakan', 'keperawatan' => 'Tindakan keperawatan', 'layanan_tambahan' => 'Layanan tambahan rawat inap', 'lainnya' => 'Lainnya']; @endphp
<x-page-header title="Tarif layanan" subtitle="{{ $tariffs->count() }} tarif · harga dipakai di tagihan semua outlet. Perubahan dari Operasional berlaku setelah disetujui Finance." />
@if($errors->any())<div class="alert alert-error mb-4">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
 @php $canEdit = auth()->user()->can('tariffs.manage'); $canApprove = auth()->user()->can('tariffs.approve'); $byId = $tariffs->keyBy('id'); @endphp
<div class="card bg-base-100 shadow-sm mb-4" data-tariff-changes><div class="card-body p-4 text-sm">
    <div class="font-semibold">Perubahan menunggu persetujuan Finance</div>
    @forelse($changes as $c)@php $d = json_decode($c->data, true); $t = $byId[$c->tariff_id] ?? null; @endphp
        <div class="flex flex-wrap items-center gap-2 border-t border-base-200 py-2">
            <span class="flex-1">@if($c->type === 'create')Tarif baru <b>{{ $d['code'] }}</b> {{ $d['name'] }} · Rp{{ number_format($d['price'], 0, ',', '.') }}@else<b>{{ $t?->code }}</b> {{ $t?->name }}: Rp{{ number_format($t?->price, 0, ',', '.') }} → Rp{{ number_format($d['price'], 0, ',', '.') }}{{ ! $d['is_active'] ? ' · nonaktif' : '' }}@endif
                <span class="text-xs text-base-content/60">· diajukan {{ $users[$c->requested_by] ?? '' }}</span></span>
            @if($canApprove && (int) $c->requested_by !== auth()->id())<form method="POST" action="{{ route('billing.tariffs.decide', $c->id) }}" class="flex gap-1">@csrf<button name="decision" value="approve" class="btn btn-primary btn-xs">Setujui</button><input name="reason" placeholder="Alasan tolak" class="input input-bordered input-xs w-32"><button name="decision" value="reject" class="btn btn-xs">Tolak</button></form>@endif
        </div>
    @empty<div class="text-base-content/60">Tidak ada.</div>@endforelse
</div></div>
@if($canEdit)<form method="POST" action="{{ route('billing.tariffs.store') }}" class="bg-base-100 rounded-xl shadow p-4 mb-4 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-2 text-sm">@csrf
    <input name="code" placeholder="Kode" class="border rounded-lg px-2 py-1.5" required><input name="name" placeholder="Nama" class="border rounded-lg px-2 py-1.5 col-span-1 md:col-span-2" required>
    <select name="category" class="border rounded-lg px-2 py-1.5"><option value="konsultasi">Konsultasi</option><option value="tindakan">Tindakan</option><option value="keperawatan">Tindakan keperawatan</option><option value="layanan_tambahan">Layanan tambahan rawat inap</option><option value="lainnya">Lainnya</option></select>
    <input type="number" name="price" placeholder="Harga" class="border rounded-lg px-2 py-1.5" required>
    <button class="bg-primary text-base-100 rounded-lg py-1.5 col-span-1 md:col-span-2 lg:col-span-5 btn">Ajukan tarif baru</button></form>@endif
<div class="bg-base-100 rounded-xl shadow overflow-x-auto"><table class="table table-zebra min-w-[760px] text-sm">
    <thead class="bg-base-200 text-left text-base-content/65"><tr><th class="p-3">Kode</th><th>Nama</th><th>Kategori</th><th>Harga</th><th>Aktif</th><th></th></tr></thead>
    @foreach($tariffs as $t)<tr class="border-t">
        <td class="p-3"><form id="f-{{ $t->id }}" method="POST" action="{{ route('billing.tariffs.update', $t) }}">@csrf @method('PUT')</form>{{ $t->code }}</td><td>{{ $t->name }}</td><td>{{ $cats[$t->category] ?? ucfirst(str_replace('_', ' ', (string) $t->category)) }}</td>
        <td><input form="f-{{ $t->id }}" type="number" name="price" value="{{ $t->price }}" class="input input-bordered input-sm w-32"></td>
        <td><select form="f-{{ $t->id }}" name="is_active" class="select select-bordered select-sm w-28"><option value="1" @selected($t->is_active)>Aktif</option><option value="0" @selected(! $t->is_active)>Nonaktif</option></select></td>
        <td class="whitespace-nowrap pr-4">@if($canEdit)<button form="f-{{ $t->id }}" class="btn btn-outline btn-sm">Ajukan</button>@endif</td></tr>@endforeach
</table></div>
@endsection

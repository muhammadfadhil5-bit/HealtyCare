@extends('layouts.app')
@section('title', 'Rawat Inap '.$a->patient->name)
@section('content')
@include('inpatient::_nav', ['title' => 'Detail Rawat Inap'])
@php
    $role = auth()->user()->role; $isDoctor = $role === 'doctor'; $isNurse = in_array($role, [...\App\Core\Inpatient\InpatientService::NURSES, 'outlet_admin', 'admin', 'owner'], true);
    $active = $a->status === 'admitted'; $cls = \App\Core\Inpatient\InpatientService::classes(); $rp = fn ($n) => 'Rp'.number_format((float) $n, 0, ',', '.');
    $roleLabel = config('rbac.labels'); $in = 'input input-bordered input-sm w-full'; $sel = 'select select-bordered select-sm w-full'; $fc = 'form-control flex flex-col gap-1';
@endphp

<div class="mb-4 rounded-xl bg-base-100 p-4 shadow">
    <div class="flex flex-wrap items-center gap-2">
        <span class="rounded bg-primary/10 px-2 py-0.5 font-mono font-semibold text-primary">{{ $a->room_code }}</span>
        <span class="text-lg font-semibold">{{ $a->patient->name }}</span>
        <span class="badge badge-ghost">{{ \App\Models\Admission::STATUS[$a->status] }}</span>
        @if(\App\Core\Inpatient\InpatientService::depositOverdue($a))<span class="font-semibold text-error">Deposit lewat 24 jam</span>@endif
    </div>
    <div class="mt-1 text-sm text-base-content/70">No. RM {{ $a->patient->mrn }} · {{ $cls[$a->room_class] ?? $a->room_class }} · Masuk {{ $a->checked_in_at->format('d/m H.i') }} ({{ \App\Models\RoomRequest::SOURCE[$a->source] ?? '' }})
        · Dokter penanggung jawab <strong>{{ $a->doctor?->name ?? '—' }}</strong></div>
    <div class="mt-1 text-sm">Deposit {{ $rp($depositPaid) }} dari {{ $rp($depositNominal) }}
        @if($a->escorts) · Penunggu: {{ collect($a->escorts)->map(fn ($e) => $e['name'].(($e['relation'] ?? '') ? ' ('.$e['relation'].')' : ''))->join(', ') }}@endif
        @if(count($a->room_history ?? []) > 1) · Riwayat kamar: {{ collect($a->room_history)->pluck('code')->join(' → ') }}@endif
        @if($a->discharge_at) · Izin pulang {{ $a->discharge_at->format('d/m H.i') }}@endif</div>
    <div class="mt-3 flex flex-wrap gap-2">
        @if($a->status === 'ready_checkout' && $isNurse)<form method="POST" action="{{ route('inpatient.checkout', $a) }}">@csrf<button class="btn btn-sm btn-primary">Check-out</button></form>
        @elseif($a->status === 'discharge_ok' && $isNurse)<form method="POST" action="{{ route('inpatient.checkout', $a) }}">@csrf<button class="btn btn-sm btn-outline">Check-out</button></form>@endif
        @if($invoice && auth()->user()->can('billing.view'))<a class="btn btn-sm btn-outline btn-square" href="{{ route('billing.show', $invoice) }}" title="Buka folio di kasir" aria-label="Buka folio di kasir"><x-menu-icon name="eye" /><span class="sr-only">Buka folio di kasir</span></a>@endif
    </div>
</div>

<div class="grid items-start gap-4 xl:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
<div class="space-y-4">
    <section class="rounded-xl bg-base-100 p-4 shadow" data-notes>
        <h2 class="mb-2 font-semibold">Catatan perkembangan</h2>
        <ol class="space-y-3 text-sm">@forelse($a->progressNotes as $n)
            <li class="border-l-4 pl-3 {{ $n->author_role === 'doctor' ? 'border-primary' : 'border-info' }}">
                <div class="text-xs text-base-content/65">{{ $n->created_at->format('d/m H.i') }} · {{ $n->author?->name }} ({{ $roleLabel[$n->author_role] ?? $n->author_role }}){{ $n->kind === 'instruction' ? ' · Instruksi' : '' }}{{ $n->corrects_id ? ' · Koreksi' : '' }}</div>
                @if($n->soap)<div>@foreach(['s' => 'S', 'o' => 'O', 'a' => 'A', 'p' => 'P'] as $k => $l)@if(filled($n->soap[$k] ?? null))<div><strong>{{ $l }}:</strong> {{ $n->soap[$k] }}</div>@endif @endforeach</div>@endif
                @if($n->vitals)<div>@foreach(\App\Models\ErCase::VITALS as $k => $l)@if(filled($n->vitals[$k] ?? null)){{ $l }} <strong>{{ $n->vitals[$k] }}</strong> · @endif @endforeach</div>@endif
                @if($n->body)<div>{{ $n->body }}</div>@endif
            </li>
        @empty<li class="text-base-content/65">Belum ada catatan.</li>@endforelse</ol>
        @if(in_array($a->status, ['admitted', 'discharge_ok'], true) && ($isDoctor || $isNurse))
            <form method="POST" action="{{ route('inpatient.note', $a) }}" class="mt-4 space-y-2 border-t border-base-200 pt-4">@csrf
                @if($isDoctor)
                    <div class="grid gap-2 md:grid-cols-2">@foreach(['s' => 'Subjektif', 'o' => 'Objektif', 'a' => 'Asesmen', 'p' => 'Plan'] as $k => $l)<label class="{{ $fc }}"><span class="label-text text-xs">{{ $l }}</span><textarea name="soap[{{ $k }}]" rows="2" class="textarea textarea-bordered w-full"></textarea></label>@endforeach</div>
                    <label class="{{ $fc }}"><span class="label-text text-xs">Instruksi (tindakan, pindah kamar karena alasan medis, dll.)</span><input name="body" class="{{ $in }}"></label>
                    <div class="flex justify-end"><button class="btn btn-sm btn-primary">Simpan Catatan Dokter</button></div>
                @else
                    @include('emergency::_vitals', ['values' => []])
                    <label class="{{ $fc }}"><span class="label-text text-xs">Catatan perawat</span><textarea name="body" rows="2" class="textarea textarea-bordered w-full"></textarea></label>
                    <div class="flex justify-end"><button class="btn btn-sm btn-primary">Simpan Catatan Perawat</button></div>
                @endif
                <p class="text-xs text-base-content/65">Catatan yang sudah disimpan tidak bisa diubah. Koreksi dengan menulis catatan baru.</p>
            </form>
        @endif
    </section>

    <section class="rounded-xl bg-base-100 p-4 shadow" data-meds>
        <h2 class="mb-2 font-semibold">Instruksi obat</h2>
        <table class="table text-sm"><tbody>@forelse($a->medOrders as $o)
            <tr><td><strong>{{ $o->drug_name }}</strong> {{ $o->dose }} · {{ $o->route }}<div class="text-xs text-base-content/65">Jam {{ implode(', ', $o->times) }} · {{ $o->doctor?->name }}</div></td>
                <td>{{ $o->stop_at && $o->stop_at->lte(now()) ? 'Dihentikan '.$o->stop_at->format('d/m H.i') : 'Aktif' }}</td>
                <td>@if($isDoctor && ! ($o->stop_at && $o->stop_at->lte(now())))<form method="POST" action="{{ route('inpatient.med.stop', $o) }}">@csrf<button class="btn btn-xs btn-outline">Hentikan</button></form>@endif</td></tr>
        @empty<tr><td class="text-base-content/65">Belum ada instruksi obat.</td></tr>@endforelse</tbody></table>
        @if($isDoctor && $active)
            <form method="POST" action="{{ route('inpatient.med.order', $a) }}" class="mt-3 grid gap-2 border-t border-base-200 pt-3 md:grid-cols-4">@csrf
                <label class="{{ $fc }} md:col-span-2"><span class="label-text text-xs">Obat</span><select name="item_id" class="{{ $sel }}">@foreach($drugs as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach</select></label>
                <label class="{{ $fc }}"><span class="label-text text-xs">Dosis</span><input name="dose" placeholder="1 g" class="{{ $in }}"></label>
                <label class="{{ $fc }}"><span class="label-text text-xs">Rute</span><select name="route" class="{{ $sel }}">@foreach(['Oral', 'IV', 'IM', 'SC', 'Topikal', 'Inhalasi'] as $r)<option>{{ $r }}</option>@endforeach</select></label>
                <label class="{{ $fc }} md:col-span-2"><span class="label-text text-xs">Jadwal (jam, pisahkan koma)</span><input name="times" placeholder="08:00, 20:00" class="{{ $in }}"></label>
                <label class="{{ $fc }}"><span class="label-text text-xs">Mulai</span><input type="datetime-local" name="start_at" class="{{ $in }}"></label>
                <label class="{{ $fc }}"><span class="label-text text-xs">Berhenti (opsional)</span><input type="datetime-local" name="stop_at" class="{{ $in }}"></label>
                <div class="md:col-span-4 flex justify-end"><button class="btn btn-sm btn-primary">Tambah Instruksi</button></div>
            </form>
        @endif
        @if($schedule->isNotEmpty())
            <h3 class="mb-1 mt-4 text-sm font-semibold">Jadwal obat hari ini</h3>
            <table class="table text-sm"><tbody>@foreach($schedule as $s)<tr @class(['bg-error/5' => $s['late']])><td class="font-mono">{{ $s['at']->format('H.i') }}</td><td>{{ $s['order']->drug_name }} {{ $s['order']->dose }}</td>
                <td>@if($s['given'])Diberikan {{ $s['given']->given_at->format('H.i') }} · {{ $s['given']->nurse?->name }}@elseif($s['late'])<span class="font-semibold text-error">Terlambat</span>@else Belum @endif</td>
                <td>@if(! $s['given'] && $isNurse && $active)<form method="POST" action="{{ route('inpatient.med.give', $a) }}" class="flex gap-1">@csrf<input type="hidden" name="item_id" value="{{ $s['order']->item_id }}"><input type="hidden" name="scheduled_at" value="{{ $s['at']->format('Y-m-d H:i') }}"><input name="qty" value="1" aria-label="Jumlah" class="input input-bordered input-xs w-14"><button class="btn btn-xs btn-primary">Catat Pemberian</button></form>@endif</td></tr>@endforeach</tbody></table>
        @endif
    </section>
</div>

<div class="space-y-4">
    @if($active && ($isDoctor || $isNurse))
    <section class="rounded-xl bg-base-100 p-4 shadow"><h2 class="mb-2 font-semibold">Tindakan</h2>
        <form method="POST" action="{{ route('inpatient.procedure', $a) }}" class="flex flex-wrap items-end gap-2">@csrf
            <label class="{{ $fc }} grow"><span class="label-text text-xs">{{ $isDoctor ? 'Tindakan' : 'Tindakan keperawatan' }} (pelaksana: Anda)</span><select name="tariff_id" class="{{ $sel }}">@foreach($isDoctor ? $procedures : $nursing as $t)<option value="{{ $t->id }}">{{ $t->name }} · {{ $rp($t->price) }}</option>@endforeach</select></label>
            <input name="qty" value="1" aria-label="Jumlah" class="input input-bordered input-sm w-16"><button class="btn btn-sm btn-outline">Tambah</button></form>
    </section>
    @endif
    @if(in_array($a->status, ['admitted', 'discharge_ok'], true) && $isNurse)
    <section class="rounded-xl bg-base-100 p-4 shadow"><h2 class="mb-2 font-semibold">Layanan tambahan</h2>
        <form method="POST" action="{{ route('inpatient.extra', $a) }}" class="flex flex-wrap items-end gap-2">@csrf
            <label class="{{ $fc }} grow"><span class="label-text text-xs">Layanan</span><select name="extra_tariff_id" class="{{ $sel }}">@foreach($extras as $t)<option value="{{ $t->id }}">{{ $t->name }} · {{ $rp($t->price) }}</option>@endforeach</select></label>
            <input name="qty" value="1" aria-label="Jumlah" class="input input-bordered input-sm w-16"><button class="btn btn-sm btn-outline">Tambah</button></form>
    </section>
    @endif
    @if($active && $isDoctor && ($labTests->isNotEmpty() || $radExams->isNotEmpty()))
    <section class="rounded-xl bg-base-100 p-4 shadow"><h2 class="mb-2 font-semibold">Order penunjang</h2>
        <form method="POST" action="{{ route('inpatient.support', $a) }}" class="space-y-2">@csrf
            @if($labTests->isNotEmpty())<label class="{{ $fc }}"><span class="label-text text-xs">Laboratorium</span><select name="lab[]" multiple class="select select-bordered h-24 w-full">@foreach($labTests as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach</select></label>@endif
            @if($radExams->isNotEmpty())<label class="{{ $fc }}"><span class="label-text text-xs">Radiologi</span><select name="rad[]" multiple class="select select-bordered h-20 w-full">@foreach($radExams as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach</select></label>@endif
            <div class="flex justify-end"><button class="btn btn-sm btn-outline">Order</button></div></form>
    </section>
    @endif
    @if($active && $isNurse)
    <section class="rounded-xl bg-base-100 p-4 shadow"><h2 class="mb-2 font-semibold">Pindah Kamar</h2>
        <form method="POST" action="{{ route('inpatient.transfer', $a) }}" class="space-y-2">@csrf
            <label class="{{ $fc }}"><span class="label-text text-xs">Kamar Siap</span><select name="room_id" class="{{ $sel }}"><option value="">Pilih kamar…</option>@foreach($ready as $r)<option value="{{ $r->id }}">{{ $r->code }} · {{ $cls[$r->class] ?? $r->class }} · {{ $rp($r->rate_per_night) }}</option>@endforeach</select></label>
            <label class="{{ $fc }}"><span class="label-text text-xs">Alasan (permintaan pasien / instruksi dokter)</span><input name="reason" class="{{ $in }}"></label>
            <div class="flex justify-end"><button class="btn btn-sm btn-outline">Pindah Kamar</button></div></form>
    </section>
    @endif
    @if($active && $isDoctor)
    <section class="rounded-xl bg-base-100 p-4 shadow" data-discharge><h2 class="mb-2 font-semibold">Izin Pulang</h2>
        <form method="POST" action="{{ route('inpatient.discharge', $a) }}" class="space-y-2">@csrf
            <label class="{{ $fc }}"><span class="label-text text-xs">Jenis</span><select name="discharge_type" class="{{ $sel }}"><option value="pulang">Pulang (izin dokter)</option><option value="aps">Pulang Paksa (APS)</option><option value="meninggal">Meninggal</option></select></label>
            <label class="{{ $fc }}"><span class="label-text text-xs">Diagnosa akhir</span><input name="data[final_dx]" class="{{ $in }}"></label>
            <label class="{{ $fc }}"><span class="label-text text-xs">Kondisi pulang</span><input name="data[condition]" class="{{ $in }}"></label>
            <label class="{{ $fc }}"><span class="label-text text-xs">Obat pulang / surat kontrol (bila ada)</span><input name="data[home_meds]" class="{{ $in }}"></label>
            <details class="text-sm"><summary class="cursor-pointer">Isian APS / Meninggal</summary><div class="mt-2 space-y-2">
                <input name="data[reason]" placeholder="Alasan pulang paksa" aria-label="Alasan pulang paksa" class="{{ $in }}">
                <input name="data[responsible]" placeholder="Nama penanggung jawab" aria-label="Nama penanggung jawab" class="{{ $in }}">
                <label class="flex items-center gap-2"><input type="checkbox" name="data[signed]" value="1" class="checkbox checkbox-sm"> Pernyataan menolak tindakan ditandatangani</label>
                <input type="datetime-local" name="data[time_of_death]" aria-label="Waktu meninggal" class="{{ $in }}">
                <input name="data[cause]" placeholder="Sebab meninggal" aria-label="Sebab meninggal" class="{{ $in }}"></div></details>
            <div class="flex justify-end"><button class="btn btn-sm btn-primary" onclick="return confirm('Beri izin pulang? Tarif kamar berhenti dihitung sekarang.')">Izin Pulang</button></div></form>
    </section>
    @endif
    @if($a->discharge_data)
    <section class="rounded-xl bg-base-100 p-4 shadow text-sm"><h2 class="mb-2 font-semibold">{{ ['pulang' => 'Izin Pulang', 'aps' => 'Pulang Paksa (APS)', 'meninggal' => 'Meninggal'][$a->discharge_type] ?? 'Izin Pulang' }}</h2>
        @foreach(['final_dx' => 'Diagnosa akhir', 'condition' => 'Kondisi', 'home_meds' => 'Obat pulang / kontrol', 'reason' => 'Alasan', 'responsible' => 'Penanggung jawab', 'time_of_death' => 'Waktu meninggal', 'cause' => 'Sebab'] as $k => $l)@if(filled($a->discharge_data[$k] ?? null))<div><span class="text-base-content/65">{{ $l }}:</span> {{ $a->discharge_data[$k] }}</div>@endif @endforeach
        @if($a->status === 'discharge_ok')<p class="mt-2 text-warning">{{ $a->settled_at ? 'Menunggu pelunasan folio di kasir.' : 'Menunggu settlement di kasir.' }}</p>@endif
    </section>
    @endif
    @if($invoice)
    <section class="rounded-xl bg-base-100 p-4 shadow" data-folio><h2 class="mb-2 font-semibold">Folio {{ $invoice->number }} @if($invoice->locked_at)<span class="badge badge-ghost">Dikunci</span>@endif</h2>
        <table class="table table-xs"><tbody>@foreach($invoice->items as $i)<tr><td>{{ $i->description }}@if($i->performer_name && ! str_contains($i->description, $i->performer_name))<div class="text-base-content/60">{{ $i->performer_name }}</div>@endif</td><td class="text-right">{{ $i->qty }}</td><td class="text-right tabular-nums">{{ $rp($i->amount) }}</td></tr>@endforeach</tbody>
            <tfoot><tr><th colspan="2">Total</th><th class="text-right tabular-nums">{{ $rp($invoice->total) }}</th></tr></tfoot></table>
    </section>
    @endif
</div>
</div>
@endsection

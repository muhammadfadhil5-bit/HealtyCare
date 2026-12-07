{{-- Spec Farmasi Klinik 5.1: Validasi Resep (cek stok), Ganti Obat, Catat Konsultasi Dokter, Retur Obat. --}}
@php
    $PS = \App\Core\Pharmacy\PharmacyService::class; $oid = $rx->outlet_id;
    $doctorId = $rx->visit->consultation?->doctor_id ?? $rx->visit->doctor_id; $doctorName = \App\Models\User::find($doctorId)?->name;
    $editable = in_array($rx->status, ['awaiting_validation', 'queued', 'preparing'], true);
    $allDoctors = \App\Models\User::where('role', 'doctor')->orderBy('name')->get(['id', 'name']);
    $drugsAll = \App\Models\Entity::for('items')->newQuery()->where('is_active', true)->where('category', 'obat')->orderBy('name')->get(['id', 'name']);
@endphp
<div class="bg-base-100 rounded-xl shadow p-4 text-sm" data-rx-validation>
    <div class="mb-2 flex items-center justify-between"><h2 class="font-semibold">Validasi Resep</h2><span class="badge">{{ $PS::STATUS[$rx->status] ?? $rx->status }}</span></div>
    <table class="table table-sm"><thead><tr><th>Obat (dari dokter)</th><th class="text-right">Stok depo</th><th>Penanda</th><th>Aksi</th></tr></thead><tbody>
    @foreach($rx->lines as $i => $l)
        @php
            $need = $l['type'] === 'drug' ? (float) $l['qty'] : 0;
            $stock = $l['type'] === 'drug' ? $PS::available($oid, $l['item_id'] ?? null) : null;
            $orig = $rx->original_lines[$i] ?? $l;
        @endphp
        <tr data-rx-line="{{ $i }}" class="{{ $l['status'] === 'stopped' ? 'opacity-60' : '' }}">
            <td>@if(! empty($l['substituted']))<s>{{ $orig['item_name'] }}</s> <span class="badge badge-sm badge-warning">Diganti</span><br>@endif
                <strong>{{ $l['item_name'] }}</strong> · {{ rtrim(rtrim(number_format($l['qty'], 2, ',', ''), '0'), ',') }} {{ $l['unit'] ?? '' }} · {{ $l['instruction'] }}
                @if($l['type'] === 'compound')
                    <ul class="mt-1 space-y-1 text-xs">@foreach($l['components'] as $ci => $cp)
                        @php $cs = $PS::available($oid, $cp['item_id'] ?? null); $cn = (float) $cp['total']; @endphp
                        <li data-rx-component="{{ $ci }}">{{ $cp['item_name'] }} {{ $cp['qty_per'] }}/racikan = {{ rtrim(rtrim(number_format($cn, 2, ',', ''), '0'), ',') }}
                            @if($editable)· stok {{ $cs }} <span class="{{ $cs + 0.0001 < $cn ? 'text-error font-medium' : 'text-success' }}">{{ $PS::stockFlag((float) $cs, $cn) }}</span>@endif
                            @if(! empty($cp['substituted']))<span class="badge badge-xs badge-warning">Diganti dari {{ $cp['substitution']['from_name'] }}</span>@endif
                            @if($editable && $l['status'] === 'active')@include('billing::cashier._rx_sub', ['rx' => $rx, 'i' => $i, 'ci' => $ci, 'cur' => ['item_id' => $cp['item_id'], 'qty' => $cn], 'need' => $cn, 'label' => 'Ganti komponen'])@endif
                        </li>@endforeach</ul>
                @endif
                @if(! empty($l['substitution']))<div class="text-xs text-base-content/65">Alasan: {{ $l['substitution']['reason'] }}@if(! $l['substitution']['same']) · disetujui {{ $l['substitution']['doctor_name'] }} ({{ $l['substitution']['approval_method'] }}, {{ $l['substitution']['approved_at'] }})@endif</div>@endif
                @if($l['status'] === 'stopped')<div class="text-xs text-error">Dihentikan (konsultasi dokter)</div>@endif
                @if(! empty($l['returned']))<div class="text-xs">Diretur {{ $l['returned'] }}</div>@endif
            </td>
            <td class="text-right tabular-nums">{{ $editable && $stock !== null ? $stock : '—' }}</td>
            <td>@if($editable && $l['type'] === 'compound' && $l['status'] === 'active')@php $short = collect($l['components'])->contains(fn ($cp) => $PS::available($oid, $cp['item_id'] ?? null) + 0.0001 < (float) $cp['total']); @endphp<span class="{{ $short ? 'text-error font-medium' : 'text-success' }}">{{ $short ? 'Komponen kurang' : 'Stok cukup' }}</span>@endif
                @if($editable && $l['type'] === 'drug' && $l['status'] === 'active')<span class="{{ $stock + 0.0001 < $need ? 'text-error font-medium' : 'text-success' }}">{{ $PS::stockFlag((float) $stock, $need) }}</span>@if(! ($l['item_id'] ?? null))<div class="text-xs text-warning">Belum ada di master obat</div>@endif @endif</td>
            <td class="min-w-48">
            @if($editable && $l['status'] === 'active')
                @if($l['type'] === 'drug')
                @include('billing::cashier._rx_sub', ['rx' => $rx, 'i' => $i, 'ci' => null, 'cur' => $l, 'need' => (float) $l['qty']])
                @endif
                <details><summary class="cursor-pointer link">Catat Konsultasi Dokter</summary>
                    <form method="POST" action="{{ route('billing.rx.consult', [$rx, $i]) }}" class="mt-1 grid gap-1 rounded border border-base-300 p-2">@csrf
                        <input name="problem" placeholder="Masalah (dosis janggal, interaksi)" aria-label="Masalah" class="input input-bordered input-xs">
                        <select name="consult_doctor_id" aria-label="Dokter yang dihubungi" class="select select-bordered select-xs">@foreach($allDoctors as $doc)<option value="{{ $doc->id }}" @selected($doc->id == $doctorId)>{{ $doc->name }}</option>@endforeach</select>
                        <select name="decision" aria-label="Keputusan dokter" class="select select-bordered select-xs"><option value="">Keputusan dokter</option><option value="lanjut">Lanjut sesuai resep</option><option value="diganti">Diganti</option><option value="dihentikan">Dihentikan</option></select>
                        <input type="time" name="at" value="{{ now()->format('H:i') }}" aria-label="Jam" class="input input-bordered input-xs">
                        <button class="btn btn-xs">Simpan</button>
                    </form></details>
            @elseif(in_array($rx->status, ['dispensed', 'partially_returned'], true) && $l['type'] === 'drug' && $l['status'] === 'active')
                <details><summary class="cursor-pointer link">Ajukan Retur Obat</summary>
                    <form method="POST" action="{{ route('billing.rx.return', [$rx, $i]) }}" class="mt-1 grid gap-1 rounded border border-base-300 p-2">@csrf
                        <input type="number" step="1" min="1" name="qty" placeholder="Jumlah" aria-label="Jumlah retur" class="input input-bordered input-xs">
                        <label class="flex items-center gap-1"><input type="checkbox" name="sealed" value="1" class="checkbox checkbox-xs"> Utuh dan bersegel</label>
                        <select name="refund_method" aria-label="Pengembalian" class="select select-bordered select-xs"><option value="tunai">Tunai</option><option value="saldo">Saldo</option></select>
                        <input name="reason" placeholder="Alasan" aria-label="Alasan retur" class="input input-bordered input-xs">
                        <button class="btn btn-xs">Ajukan</button>
                    </form></details>
            @endif
            </td></tr>
    @endforeach
    </tbody></table>
    @foreach($rx->consults ?? [] as $cs)<div class="text-xs text-base-content/65">Konsultasi {{ $cs['at'] }} · {{ $cs['drug'] }}: {{ $cs['problem'] }} → {{ ['lanjut' => 'Lanjut sesuai resep', 'diganti' => 'Diganti', 'dihentikan' => 'Dihentikan'][$cs['decision']] }} ({{ $cs['doctor_name'] }}, dicatat {{ $cs['by'] }})</div>@endforeach
    @if($rx->status === 'awaiting_validation')<p class="mt-2 text-xs text-base-content/65">Resep masuk Antrian Farmasi setelah tagihan Lunas.</p>@endif
</div>

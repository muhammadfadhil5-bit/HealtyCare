{{-- Form Ganti Obat untuk satu baris resep ($ci null) atau satu komponen racikan ($ci). --}}
@php
    $PS = \App\Core\Pharmacy\PharmacyService::class; $oid = $rx->outlet_id;
    $doctorId = $rx->visit->consultation?->doctor_id ?? $rx->visit->doctor_id; $doctorName = \App\Models\User::find($doctorId)?->name;
    $drugsAll ??= \App\Models\Entity::for('items')->newQuery()->where('is_active', true)->where('category', 'obat')->orderBy('name')->get(['id', 'name']);
@endphp
                @php $eq = $PS::equivalents($cur, $oid); @endphp
                <details><summary class="cursor-pointer link">{{ $label ?? 'Ganti Obat' }}</summary>
                    <form method="POST" action="{{ route('billing.rx.substitute', [$rx, $i]) }}" class="mt-1 grid gap-1 rounded border border-base-300 p-2">@csrf @if($ci !== null)<input type="hidden" name="component" value="{{ $ci }}">@endif
                        <select name="item_id" aria-label="Obat pengganti" class="select select-bordered select-xs w-full" onchange="this.form.querySelector('[data-diff]').hidden = this.selectedOptions[0]?.dataset.same === '1'">
                            <option value="">Pilih obat pengganti</option>
                            @if($eq->isNotEmpty())<optgroup label="Kandungan sama (harga tetap)">@foreach($eq as $e)<option value="{{ $e->id }}" data-same="1">{{ $e->name }} · stok {{ $PS::available($oid, $e->id) }}</option>@endforeach</optgroup>@endif
                            <optgroup label="Beda kandungan (wajib persetujuan dokter)">@foreach($drugsAll->whereNotIn('id', $eq->pluck('id')->push($cur['item_id'])) as $e)<option value="{{ $e->id }}" data-same="0">{{ $e->name }}</option>@endforeach</optgroup>
                        </select>
                        <input name="reason" value="Stok kosong" aria-label="Alasan penggantian" class="input input-bordered input-xs">
                        <div data-diff class="grid gap-1">
                            <select name="doctor_id" aria-label="Dokter yang menyetujui" class="select select-bordered select-xs"><option value="">Dokter yang menyetujui</option><option value="{{ $doctorId }}">{{ $doctorName }} (dokter pemeriksa)</option></select>
                            <select name="approval_method" aria-label="Cara persetujuan" class="select select-bordered select-xs"><option value="">Cara persetujuan</option><option value="telepon">Telepon</option><option value="langsung">Langsung</option></select>
                            <input type="time" name="approved_at" aria-label="Jam persetujuan" class="input input-bordered input-xs">
                        </div>
                        <button class="btn btn-xs btn-primary">Ganti Obat</button>
                    </form></details>

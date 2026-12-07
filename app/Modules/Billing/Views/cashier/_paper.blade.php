{{-- Lembar invoice A4 "TAGIHAN PASIEN": yang tampil di sini = yang dicetak. Dipakai di pratinjau (ikon mata) dan halaman bayar. --}}
@php
    $rp = fn ($n) => 'Rp '.number_format((float) $n, 0, ',', '.');
    $v = $inv->visit; $p = $v?->patient;
    $editable ??= false;
    if (! isset($cov)) {
        $cov = [];
        foreach ($inv->coverage ?? [] as $c) {
            foreach ($c['lines'] ?? [] as $l) { $cov[$l['description']][] = ['label' => $c['label'], 'amount' => $l['amount'], 'percent' => $l['percent']]; }
        }
    }
    $groups = ['konsultasi' => 'Pendaftaran & konsultasi', 'tindakan' => 'Tindakan & pemeriksaan', 'keperawatan' => 'Tindakan keperawatan', 'obat' => 'Obat & BHP', 'kamar' => 'Kamar', 'layanan_tambahan' => 'Layanan tambahan', 'layanan' => 'Layanan & administrasi'];
    $byScope = $inv->items->groupBy(fn ($it) => ($it->scope ?: 'layanan') === 'layanan' && preg_match('/^(Konsultasi|Pendaftaran|Layanan IGD)/i', (string) $it->description) ? 'konsultasi' : ($it->scope ?: 'layanan'))->sortBy(fn ($x, $k) => array_search($k, array_keys($groups)) === false ? 99 : array_search($k, array_keys($groups)));
    $covTotal = (float) collect($inv->coverage ?? [])->sum('amount');
    $stamp = $inv->status === 'void' ? ['VOID', '#9ca3af'] : ($inv->status === 'paid' ? ['LUNAS', '#16a34a'] : ['BELUM LUNAS', '#dc2626']);
    $poli = config("erp.polis.{$v?->poli}.label") ?? ($v?->poli ? ucwords(str_replace('_', ' ', $v->poli)) : '—');
    $clinic = \App\Core\Outlet\CurrentOutlet::get()?->name ?? config('app.name');
    $teal = '#0f4c45';
@endphp
<div class="invoice-paper relative mx-auto w-full max-w-[794px] overflow-hidden bg-white text-[11px] text-neutral-800 shadow-md" style="aspect-ratio: 210 / 297; padding: 6% 5.5%;" data-invoice-paper>
    <div aria-hidden="true" class="pointer-events-none absolute inset-0 flex items-center justify-center select-none">
        <span class="font-extrabold tracking-widest" style="font-size: 5.5em; color: {{ $stamp[1] }}; opacity: .13; transform: rotate(-35deg);">{{ $stamp[0] }}</span>
    </div>
    <div class="relative flex h-full flex-col">
        <div style="border-top: 2px solid {{ $teal }};" class="pt-3 flex items-start justify-between gap-4">
            <div class="text-sm font-bold">{{ $clinic }}</div>
            <div class="text-right">
                <div class="text-2xl font-extrabold tracking-wide" style="color: {{ $teal }};">TAGIHAN PASIEN</div>
                <table class="ml-auto mt-2 text-[10px]"><tbody>
                    <tr><td class="pr-6 text-left text-neutral-500">No. tagihan</td><td class="font-semibold">{{ $inv->number }}</td></tr>
                    <tr><td class="pr-6 text-left text-neutral-500">Tanggal</td><td>{{ $inv->created_at?->translatedFormat('d F Y') }}</td></tr>
                    <tr><td class="pr-6 text-left text-neutral-500">No. kunjungan</td><td>{{ $v?->queue_code ?? '—' }}</td></tr>
                    <tr><td class="pr-6 text-left text-neutral-500">Poli / unit</td><td>{{ $poli }}</td></tr>
                    <tr><td class="pr-6 text-left text-neutral-500">Dokter</td><td>{{ $v?->doctor?->name ?? '—' }}</td></tr>
                </tbody></table>
            </div>
        </div>

        <div class="mt-6 grid grid-cols-2 gap-4">
            <div><div class="text-[9px] font-semibold uppercase tracking-wider" style="color: {{ $teal }};">Pasien</div>
                <div class="font-semibold text-xs">{{ $p?->name ?? '—' }}</div>
                <div class="text-[10px] text-neutral-500">No. RM {{ $p?->mrn }}@if($p?->birth_date) · lahir {{ $p->birth_date->translatedFormat('d F Y') }}@endif</div>
                @if($p?->phone)<div class="text-[10px] text-neutral-500">telp. {{ $p->phone }}</div>@endif</div>
            <div><div class="text-[9px] font-semibold uppercase tracking-wider" style="color: {{ $teal }};">Penjamin</div>
                <div class="font-semibold text-xs">{{ $v ? \App\Core\Billing\CoverageService::payerLabel($v) : 'Umum' }}</div></div>
        </div>

        <table class="mt-4 w-full text-[10px]">
            <thead><tr style="border-top: 1px solid {{ $teal }}; border-bottom: 1px solid {{ $teal }};" class="font-semibold">
                <td class="py-1.5">Item</td><td class="text-center">Qty</td><td class="text-right">Harga</td><td class="text-right">Ditanggung penjamin</td><td class="text-right">Bayar pasien</td><td class="text-right">Total</td></tr></thead>
            <tbody>
            @foreach($byScope as $scope => $rows)
                <tr><td colspan="6" class="py-1 font-semibold" style="background: #e6f4f1;">{{ $groups[$scope] ?? ucfirst(str_replace('_', ' ', $scope)) }}</td></tr>
                @foreach($rows as $it)
                    @php $c = collect($cov[$it->description] ?? []); $ca = (float) $c->sum('amount'); $pct = $c->first()['percent'] ?? null;
                         $notes = array_filter([$pct && $pct < 100 ? 'Co-pay '.(100 - $pct).'%' : null, $c->isEmpty() && $v && $v->payer_type !== 'umum' ? 'Tidak ditanggung '.\App\Core\Billing\CoverageService::payerLabel($v) : null, $it->note]); @endphp
                    <tr class="border-b border-neutral-200 align-top">
                        <td class="py-1.5">{{ $it->description }}@if($notes)<div class="text-[9px] text-neutral-500">{{ implode(' · ', $notes) }}</div>@endif
                            </td>
                        <td class="text-center">{{ rtrim(rtrim(number_format((float) $it->qty, 2, ',', '.'), '0'), ',') }}</td>
                        <td class="text-right whitespace-nowrap">{{ $rp($it->unit_price) }}</td>
                        <td class="text-right whitespace-nowrap">{{ $ca > 0 ? $rp($ca) : '-' }}</td>
                        <td class="text-right whitespace-nowrap">{{ $rp((float) $it->amount - $ca) }}</td>
                        <td class="text-right whitespace-nowrap">{{ $rp($it->amount) }}</td></tr>
                @endforeach
            @endforeach
            </tbody>
        </table>

        <div class="mt-4 ml-auto w-1/2 text-[10px]">
            <div class="flex justify-between py-1"><span>Subtotal</span><span>{{ $rp($inv->total) }}</span></div>
            <div class="flex justify-between py-1"><span>Ditanggung penjamin</span><span>- {{ $rp($covTotal) }}</span></div>
            @if((float) $inv->discount_total > 0)<div class="flex justify-between py-1"><span>Diskon</span><span>- {{ $rp($inv->discount_total) }}</span></div>@endif
            @if($inv->paid > 0)<div class="flex justify-between py-1"><span>Sudah dibayar</span><span>- {{ $rp($inv->paid) }}</span></div>@endif
            <div class="mt-1 flex justify-between px-2 py-2 text-xs font-bold text-white" style="background: {{ $teal }};"><span>{{ $inv->paid > 0 ? 'Sisa bayar pasien' : 'Total bayar pasien' }}</span><span>{{ $rp($inv->paid > 0 ? $inv->remaining : $inv->due) }}</span></div>
        </div>

        <p class="mt-6 text-[9px] text-neutral-500">@if($inv->status === 'paid')Lunas. Terima kasih.@elseif($inv->status === 'void')Tagihan dibatalkan (void).@else Belum lunas, tagihan dihitung ulang sistem saat pembayaran.@endif Bagian "ditanggung penjamin" ditagihkan klinik ke penjamin.</p>

        <div class="mt-auto flex justify-between pt-4 text-[9px] text-neutral-500"><span>{{ $inv->number }} · {{ $stamp[0] }}</span><span>{{ $clinic }}</span></div>
    </div>
</div>

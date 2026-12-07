{{-- Header pasien: selalu terlihat, hanya baca (6.2). --}}
<div class="bg-base-100 rounded-xl shadow p-4 mb-4 text-sm">
    <h1 class="text-2xl font-semibold">{{ $p->name }}</h1>
    <p class="text-base-content/70">{{ $p->sex === 'P' ? 'Perempuan' : 'Laki-laki' }} · {{ $p->age }} th · Lahir {{ $p->birth_date?->format('d/m/Y') }} · No. RM {{ $p->mrn }}
        @php $payer = $p->payers()->where('is_active', true)->first(); @endphp · Penjamin: {{ $payer ? trim(config("erp.payers.{$payer->type}").' '.$payer->provider_name) : 'Umum' }}</p>
    <p class="mt-1 font-medium {{ $p->allergies ? 'text-error' : '' }}">{{ $p->allergies ? 'Alergi: '.$p->allergies : 'Tidak ada alergi tercatat' }}</p>
    <p class="text-xs text-base-content/65">Riwayat cabang lain: {{ $p->share_history ? 'diizinkan' : 'tidak diizinkan' }}</p>
</div>

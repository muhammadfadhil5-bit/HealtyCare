@props(['payers', 'selected' => 'umum', 'id' => 'payer-check'])
{{-- K05: pilih penjamin + Cek Kepesertaan. Hasil "pending"/"rejected" → kunjungan dibuat dengan penjamin Umum dulu. --}}
<div data-payer-check id="{{ $id }}" {{ $attributes->merge(['class' => 'form-control w-full']) }}>
    <span class="label-text">Penjamin <span class="text-error">* wajib</span></span>
    <div class="flex flex-col gap-2 sm:flex-row">
        <select name="payer_type" data-payer-select class="select select-bordered w-full" required>
            @foreach($payers as $key => $label)<option value="{{ $key }}" @selected(old('payer_type', $selected) === $key)>{{ $label }}</option>@endforeach
        </select>
        <button type="button" data-payer-check-button class="btn btn-outline shrink-0">Cek Kepesertaan</button>
    </div>
    <input type="hidden" name="payer_verification" data-payer-verification value="{{ old('payer_verification') }}">
    <p data-payer-result class="mt-1 text-sm text-base-content/70" aria-live="polite">Penjamin selain Umum: klik Cek Kepesertaan. Bila belum terverifikasi, kunjungan dibuat dengan penjamin Umum dulu.</p>
</div>
@once
<script>
document.addEventListener('click', async (event) => {
    const button = event.target.closest('[data-payer-check-button]');
    if (!button) return;
    const root = button.closest('[data-payer-check]');
    const payer = root.querySelector('[data-payer-select]').value;
    const result = root.querySelector('[data-payer-result]');
    button.disabled = true; result.textContent = 'Memeriksa kepesertaan…';
    try {
        const response = await fetch(@json(route('payer.check')), {method: 'POST', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content}, body: JSON.stringify({payer_type: payer})});
        const data = await response.json();
        root.querySelector('[data-payer-verification]').value = data.status || 'pending';
        result.textContent = data.message || 'Status kepesertaan tidak diketahui.';
        result.className = 'mt-1 text-sm ' + (data.status === 'verified' ? 'text-success' : (data.status === 'rejected' ? 'text-error' : 'text-warning'));
    } catch (_) {
        root.querySelector('[data-payer-verification]').value = 'pending';
        result.textContent = 'Cek kepesertaan gagal. Kunjungan akan dibuat dengan penjamin Umum dulu.';
        result.className = 'mt-1 text-sm text-warning';
    } finally { button.disabled = false; }
});
document.addEventListener('change', (event) => {
    if (!event.target.matches('[data-payer-select]')) return;
    const root = event.target.closest('[data-payer-check]');
    root.querySelector('[data-payer-verification]').value = event.target.value === 'umum' ? 'verified' : '';
});
</script>
@endonce

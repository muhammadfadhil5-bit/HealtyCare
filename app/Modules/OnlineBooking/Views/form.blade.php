<!DOCTYPE html>
<html lang="id">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="color-scheme" content="light"><title>Booking Online</title>@vite(['resources/css/app.css', 'resources/js/app.js'])</head>
<body class="min-h-screen bg-base-200 p-4">
<main class="mx-auto mt-6 w-full max-w-2xl rounded-xl bg-base-100 p-5 shadow md:mt-10 md:p-6">
    <h1 class="erp-page-title mb-5">Booking Kunjungan</h1>
    @if(session('status'))<div class="toast toast-top toast-center sm:toast-end" data-autohide="true" role="status" aria-live="polite"><div class="alert alert-success"><span>{{ session('status') }}</span></div></div>@endif
    @if($errors->any())<div class="alert alert-error mb-4" role="alert">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
    <form method="POST" action="{{ route('booking.submit') }}" class="space-y-4" id="online-booking-form">
        @csrf
        <div class="form-sections">
            <label class="form-control"><span class="label-text">Cabang <span class="text-error">* wajib</span></span><select id="outlet-id" name="outlet_id" class="select select-bordered w-full" required><option value="">Pilih cabang</option>@foreach($outlets as $o)<option value="{{ $o->id }}" @selected(old('outlet_id') === $o->id)>{{ $o->name }}{{ $o->city ? ' · '.$o->city : '' }}</option>@endforeach</select></label>
            <label class="form-control"><span class="label-text">Poli <span class="text-error">* wajib</span></span><select id="booking-poli" name="poli" class="select select-bordered w-full" required disabled><option value="">Pilih cabang dan tanggal terlebih dahulu</option></select></label>
            <label class="form-control"><span class="label-text">Tanggal kunjungan <span class="text-error">* wajib</span></span><input id="visit-date" type="date" name="visit_date" min="{{ today()->toDateString() }}" value="{{ old('visit_date') }}" class="input input-bordered w-full" required></label>
            <label class="form-control"><span class="label-text">Dokter dan jadwal praktik <span class="text-error">* wajib</span></span><select id="schedule-id" name="schedule_id" class="select select-bordered w-full" required disabled><option value="">Pilih cabang dan tanggal terlebih dahulu</option></select></label>
            <label class="form-control"><span class="label-text">Jam booking <span class="text-error">* wajib</span></span><input id="visit-time" type="time" name="visit_time" value="{{ old('visit_time') }}" class="input input-bordered w-full" required disabled><span id="schedule-help" class="label-text-alt mt-1">Pilih jadwal praktik untuk melihat rentang jam.</span></label>
        </div>
        <h2 class="erp-section-title pt-2">Data pasien</h2>
        <div class="form-sections">
            <label class="form-control"><span class="label-text">Nama lengkap <span class="text-error">* wajib</span></span><input name="patient_name" value="{{ old('patient_name') }}" class="input input-bordered w-full" required maxlength="150"></label>
            <label class="form-control"><span class="label-text">No. HP <span class="text-error">* wajib</span></span><input name="phone" value="{{ old('phone') }}" class="input input-bordered w-full" required maxlength="30"></label>
            <label class="form-control"><span class="label-text">Jenis identitas <span class="text-error">* wajib</span></span><select id="identity-type" name="identity_type" class="select select-bordered w-full" required><option value="NIK" @selected(old('identity_type') === 'NIK')>NIK pasien</option><option value="NIK_WALI" @selected(old('identity_type') === 'NIK_WALI')>NIK wali (untuk anak)</option><option value="PASPOR" @selected(old('identity_type') === 'PASPOR')>Paspor (WNA)</option></select></label>
            <label class="form-control"><span id="identity-label" class="label-text">NIK pasien <span class="text-error">* wajib</span></span><input id="identity-number" name="identity_number" value="{{ old('identity_number') }}" maxlength="40" class="input input-bordered w-full" required></label>
            <label class="form-control"><span class="label-text">Tanggal lahir <span class="text-error">* wajib</span></span><input type="date" name="birth_date" max="{{ today()->toDateString() }}" value="{{ old('birth_date') }}" class="input input-bordered w-full" required></label>
            <label class="form-control"><span class="label-text">Jenis kelamin <span class="text-error">* wajib</span></span><select name="sex" class="select select-bordered w-full" required><option value="">Pilih</option><option value="L" @selected(old('sex') === 'L')>Laki-laki</option><option value="P" @selected(old('sex') === 'P')>Perempuan</option></select></label>
            <label class="form-control md:col-span-2"><span class="label-text">Alamat</span><textarea name="address" rows="2" class="textarea textarea-bordered w-full">{{ old('address') }}</textarea></label>
            <label class="form-control md:col-span-2"><span class="label-text">Keluhan</span><textarea name="complaint" rows="2" class="textarea textarea-bordered w-full">{{ old('complaint') }}</textarea></label>
        </div>
        <button class="btn btn-primary w-full">Kirim booking</button>
    </form>
</main>
<script>
const outlet = document.getElementById('outlet-id');
const date = document.getElementById('visit-date');
const poli = document.getElementById('booking-poli');
const schedule = document.getElementById('schedule-id');
const time = document.getElementById('visit-time');
const scheduleHelp = document.getElementById('schedule-help');
const oldPoli = @json(old('poli'));
const oldSchedule = @json(old('schedule_id'));
let availableSchedules = [];
function renderSchedules() {
    schedule.innerHTML = '<option value="">Pilih dokter dan jadwal</option>';
    const schedules = availableSchedules.filter(item => item.poli === poli.value);
    schedules.forEach(item => {
        const option = new Option(`${item.doctor} · ${item.start}–${item.end} · sisa kuota ${item.remaining}`, item.id, false, item.id === oldSchedule);
        option.dataset.start = item.start; option.dataset.end = item.end; schedule.add(option);
    });
    schedule.disabled = !poli.value || schedules.length === 0;
    if (!poli.value) scheduleHelp.textContent = 'Pilih poli untuk melihat jadwal dokternya.';
    else scheduleHelp.textContent = schedules.length ? 'Pilih jadwal praktik dokter.' : 'Belum ada jadwal dengan kuota untuk poli ini pada tanggal tersebut.';
}
async function loadSchedules() {
    poli.innerHTML = '<option value="">Memuat poli…</option>';
    schedule.innerHTML = '<option value="">Memuat jadwal…</option>';
    poli.disabled = schedule.disabled = time.disabled = true;
    time.value = ''; time.removeAttribute('min'); time.removeAttribute('max');
    if (!outlet.value || !date.value) {
        poli.innerHTML = schedule.innerHTML = '<option value="">Pilih cabang dan tanggal terlebih dahulu</option>';
        scheduleHelp.textContent = 'Pilih cabang dan tanggal untuk melihat dokter serta jadwal praktik.';
        return;
    }
    try {
        const response = await fetch(`{{ route('booking.schedules') }}?outlet_id=${encodeURIComponent(outlet.value)}&visit_date=${encodeURIComponent(date.value)}`, {headers: {'Accept': 'application/json'}});
        const result = await response.json();
        if (!response.ok) throw new Error(result.message || 'Jadwal tidak dapat dimuat.');
        poli.innerHTML = '<option value="">Pilih poli</option>';
        Object.entries(result.polis).forEach(([key, label]) => poli.add(new Option(label, key, false, key === oldPoli)));
        poli.disabled = Object.keys(result.polis).length === 0;
        availableSchedules = result.schedules;
        renderSchedules();
        if (oldSchedule && schedule.value) schedule.dispatchEvent(new Event('change'));
    } catch (error) {
        poli.innerHTML = '<option value="">Jadwal tidak tersedia</option>';
        schedule.innerHTML = '<option value="">Jadwal tidak tersedia</option>';
        scheduleHelp.textContent = error.message;
    }
}
outlet.addEventListener('change', loadSchedules);
date.addEventListener('change', loadSchedules);
poli.addEventListener('change', () => { schedule.value = ''; time.value = ''; renderSchedules(); });
schedule.addEventListener('change', () => {
    const selected = schedule.selectedOptions[0];
    time.disabled = !selected?.dataset.start;
    if (!selected?.dataset.start) return;
    time.min = selected.dataset.start; time.max = selected.dataset.end;
    if (!time.value || time.value < time.min || time.value >= time.max) time.value = time.min;
    scheduleHelp.textContent = `Jam booking tersedia ${time.min} sampai sebelum ${time.max}.`;
});
const identityType = document.getElementById('identity-type');
const identityLabel = document.getElementById('identity-label');
const identityNumber = document.getElementById('identity-number');
identityType.addEventListener('change', () => {
    const labels = {NIK: 'NIK pasien', NIK_WALI: 'NIK wali pasien', PASPOR: 'Nomor paspor'};
    identityLabel.innerHTML = `${labels[identityType.value]} <span class="text-error">* wajib</span>`;
    identityNumber.maxLength = identityType.value === 'PASPOR' ? 40 : 16;
});
identityType.dispatchEvent(new Event('change'));
if (outlet.value && date.value) loadSchedules();
document.querySelectorAll('[data-autohide="true"]').forEach(toast => setTimeout(() => toast.remove(), 4000));
</script>
</body>
</html>

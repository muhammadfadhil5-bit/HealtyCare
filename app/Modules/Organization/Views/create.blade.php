@extends('layouts.app')
@section('title', 'Buat Outlet')
@section('content')
<h1 class="text-2xl font-semibold mb-4">Buat outlet baru</h1>
<form method="POST" action="{{ route('outlets.store') }}" class="bg-base-100 rounded-xl shadow p-6 space-y-5 max-w-3xl" x-data>
    @csrf
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div><label class="block text-sm mb-1">Nama</label><input name="name" value="{{ old('name') }}" class="w-full border rounded-lg px-3 py-2" required>@error('name')<p class="text-sm text-error">{{ $message }}</p>@enderror</div>
        <div><label class="block text-sm mb-1">Kode</label><input name="code" value="{{ old('code') }}" class="w-full border rounded-lg px-3 py-2" required>@error('code')<p class="text-sm text-error">{{ $message }}</p>@enderror</div>
        <div><label class="block text-sm mb-1">Klasifikasi</label>
            <select name="classification" id="classification" class="w-full border rounded-lg px-3 py-2">
                @foreach($classifications as $k => $c)<option value="{{ $k }}" @selected(old('classification') === $k)>{{ $c['label'] }}</option>@endforeach
            </select></div>
        <div><label class="block text-sm mb-1">Preset (opsional)</label>
            <select id="preset" class="w-full border rounded-lg px-3 py-2">
                <option value="">- pilih manual -</option>
                @foreach($presets as $k => $p)<option value="{{ $k }}">{{ $p['label'] }}</option>@endforeach
            </select></div>
        <div><label class="block text-sm mb-1">Kota</label><input name="city" value="{{ old('city') }}" class="w-full border rounded-lg px-3 py-2"></div>
        <div><label class="block text-sm mb-1">Telepon</label><input name="phone" value="{{ old('phone') }}" class="w-full border rounded-lg px-3 py-2"></div>
    </div>
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4"><div><label class="block text-sm mb-1">Latitude (absensi GPS)</label><input name="latitude" value="{{ old('latitude') }}" class="w-full border rounded-lg px-3 py-2"></div><div><label class="block text-sm mb-1">Longitude</label><input name="longitude" value="{{ old('longitude') }}" class="w-full border rounded-lg px-3 py-2"></div><div><label class="block text-sm mb-1">Radius geofence (m)</label><input name="geofence_m" value="{{ old('geofence_m', 100) }}" class="w-full border rounded-lg px-3 py-2"></div></div>
    <div><label class="block text-sm mb-1">Alamat</label><textarea name="address" class="w-full border rounded-lg px-3 py-2" rows="2">{{ old('address') }}</textarea></div>

    <div>
        <div class="text-sm font-medium mb-1">Layanan</div>
        @error('services')<p class="text-sm text-error mb-1">{{ $message }}</p>@enderror
        @foreach($errors->get('services.*') as $msgs)@foreach($msgs as $m)<p class="text-sm text-error">{{ $m }}</p>@endforeach @endforeach
        <div class="grid grid-cols-1 md:grid-cols-2 gap-2">
            @foreach($services as $k => $s)
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="services[]" value="{{ $k }}" data-kind="{{ implode(',', $s['kind']) }}" data-requires="{{ implode(',', $s['requires']) }}" @checked(in_array($k, old('services', [])))>
                    {{ $s['label'] }}@if($s['requires'])<span class="text-xs text-base-content/60">(butuh {{ implode(', ', array_map(fn($r) => $services[$r]['label'], $s['requires'])) }})</span>@endif</label>
            @endforeach
        </div>
    </div>
    <div>
        <div class="text-sm font-medium mb-1">Penjamin yang diterima</div>
        <div class="flex flex-wrap gap-4">@foreach($payers as $k => $label)<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="payers[]" value="{{ $k }}" @checked(in_array($k, old('payers', ['umum'])))>{{ $label }}</label>@endforeach</div>
    </div>
    <button class="bg-primary text-base-100 rounded-lg px-5 py-2 btn">Simpan & buat token aktivasi</button>
</form>
<script>
const presets = @json($presets);
document.getElementById('preset').addEventListener('change', e => {
    const p = presets[e.target.value]; if (!p) return;
    document.getElementById('classification').value = p.classification;
    document.querySelectorAll('input[name="services[]"]').forEach(c => c.checked = p.services.includes(c.value));
});
// otomatis centang layanan yang dibutuhkan
document.querySelectorAll('input[name="services[]"]').forEach(c => c.addEventListener('change', () => {
    if (!c.checked) return;
    (c.dataset.requires || '').split(',').filter(Boolean).forEach(r => { const d = document.querySelector(`input[name="services[]"][value="${r}"]`); if (d) d.checked = true; });
}));
</script>
@endsection

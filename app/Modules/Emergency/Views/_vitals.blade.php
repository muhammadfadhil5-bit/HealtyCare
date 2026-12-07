<fieldset>
    <legend class="mb-1 text-sm font-medium">Tanda vital</legend>
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
        @foreach(\App\Models\ErCase::VITALS as $k => $l)
            @php [$unit, $ph] = \App\Models\ErCase::VITAL_HINTS[$k]; @endphp
            <label class="form-control flex flex-col gap-1">
                <span class="label-text text-xs text-base-content/70">{{ $l }}</span>
                <span class="input input-bordered input-sm flex w-full items-center gap-1">
                    <input name="vitals[{{ $k }}]" value="{{ old("vitals.$k", $values[$k] ?? '') }}" placeholder="{{ $ph }}" class="w-full min-w-0 grow" inputmode="{{ $k === 'td' ? 'text' : 'decimal' }}">
                    <span class="shrink-0 text-xs text-base-content/60">{{ $unit }}</span>
                </span>
            </label>
        @endforeach
    </div>
    <label class="form-control flex flex-col gap-1 mt-3">
        <span class="label-text text-xs text-base-content/70">Tidak bisa diukur? Tulis alasannya</span>
        <input name="vitals_reason" value="{{ old('vitals_reason', $reason ?? '') }}" placeholder="mis. pasien gelisah, alat tidak tersedia" class="input input-bordered input-sm w-full">
    </label>
</fieldset>

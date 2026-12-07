<fieldset>
    <legend class="mb-1 text-sm font-medium">Kategori triase</legend>
    <div class="grid grid-cols-3 gap-2">
        @foreach(['merah' => ['Merah', 'Gawat', 'has-[:checked]:bg-error has-[:checked]:text-error-content border-error/50'], 'kuning' => ['Kuning', 'Mendesak', 'has-[:checked]:bg-warning has-[:checked]:text-warning-content border-warning/60'], 'hijau' => ['Hijau', 'Tidak mendesak', 'has-[:checked]:bg-success has-[:checked]:text-success-content border-success/50']] as $k => [$l, $hint, $cls])
            <label class="flex cursor-pointer flex-col items-center rounded-lg border-2 px-2 py-2 text-center transition {{ $cls }}">
                <input type="radio" name="category" value="{{ $k }}" class="sr-only" @checked(old('category', $selected ?? null) === $k)>
                <span class="font-semibold">{{ $l }}</span><span class="text-xs opacity-80">{{ $hint }}</span>
            </label>
        @endforeach
    </div>
</fieldset>

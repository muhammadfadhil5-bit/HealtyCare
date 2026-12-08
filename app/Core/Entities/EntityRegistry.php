<?php

namespace App\Core\Entities;

use Illuminate\Support\Facades\DB;

class EntityRegistry
{
    public static function spec(string $key): array
    {
        return config("entities.$key") ?? abort(404);
    }

    public static function forModule(string $module): array
    {
        return array_filter(config('entities'), fn ($s) => $s['module'] === $module);
    }

    public static function table(string $target): string
    {
        return str_starts_with($target, '@') ? substr($target, 1) : 'e_'.$target;
    }

    /** id => label untuk field bertipe ref. */
    public static function options(array $field): array
    {
        return DB::table(self::table($field['ref']))->where($field['where'] ?? [])->orderBy($field['label'])->limit(500)->pluck($field['label'], 'id')->all();
    }

    /** Peta label untuk semua field ref/select pada daftar baris. */
    public static function displayMaps(array $spec): array
    {
        $maps = [];
        foreach ($spec['fields'] as $name => $f) {
            if ($f['t'] === 'ref') {
                $maps[$name] = self::options($f);
            } elseif ($f['t'] === 'select') {
                $maps[$name] = $f['o'];
            }
        }

        return $maps;
    }

    public static function rules(array $spec): array
    {
        $rules = [];
        foreach ($spec['fields'] as $name => $f) {
            if ($f['system'] ?? false) {
                continue; // diisi alur kerja, bukan form
            }
            $base = $f['r'] ?? false ? ['required'] : ['nullable'];
            $rules[$name] = array_merge($base, match ($f['t']) {
                'int' => ['integer'], 'decimal' => ['numeric'], 'date' => ['date'], 'bool' => ['boolean'],
                'select' => ['in:'.implode(',', array_keys($f['o']))], 'file' => ['file', 'max:4096'],
                'text' => ['string', 'max:5000'], default => ['string', 'max:255'],
            });
        }

        return $rules;
    }
}

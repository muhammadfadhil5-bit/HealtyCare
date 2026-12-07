<?php

namespace App\Core\Support;

use Illuminate\Support\Str;

/** Primary key UUID v7: aman dibuat offline di outlet tanpa bentrok dengan cloud. */
trait HasUuidKey
{
    public static function bootHasUuidKey(): void
    {
        static::creating(function ($model) {
            if (! $model->getKey()) {
                $model->setAttribute($model->getKeyName(), (string) Str::uuid7());
            }
        });
    }

    public function getIncrementing(): bool
    {
        return false;
    }

    public function getKeyType(): string
    {
        return 'string';
    }
}

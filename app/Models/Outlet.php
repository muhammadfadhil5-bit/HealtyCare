<?php

namespace App\Models;

use App\Core\Support\HasUuidKey;
use Illuminate\Database\Eloquent\Model;

class Outlet extends Model
{
    use HasUuidKey;

    protected $guarded = [];

    protected $hidden = ['activation_token_hash', 'sync_key_hash', 'sync_key'];

    protected $casts = [
        'services' => 'array',
        'payers' => 'array',
        'activated_at' => 'datetime',
        'last_seen_at' => 'datetime',
        'sync_key' => 'encrypted',
    ];

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }

    public function getClassificationLabelAttribute(): string
    {
        return config("erp.classifications.{$this->classification}.label", $this->classification);
    }

    /** Outlet milik server lokal ini (hanya ada satu). */
    public static function current(): ?self
    {
        try {
            return static::query()->where('status', 'active')->orderBy('activated_at')->first();
        } catch (\Throwable) {
            return null; // tabel belum dimigrasi
        }
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }
}

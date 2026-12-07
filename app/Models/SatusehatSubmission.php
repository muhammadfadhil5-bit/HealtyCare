<?php

namespace App\Models;

use App\Core\Support\HasUuidKey;
use Illuminate\Database\Eloquent\Model;

class SatusehatSubmission extends Model
{
    use HasUuidKey;

    protected $guarded = [];

    protected $casts = ['payload' => 'array', 'response' => 'array', 'sent_at' => 'datetime', 'next_retry_at' => 'datetime'];

    public const PENDING = 'PENDING';
    public const PROCESSING = 'PROCESSING';
    public const SENT = 'SENT';
    public const FAILED = 'FAILED';
    public const NEEDS_ATTENTION = 'NEEDS_ATTENTION';

    public function outlet()
    {
        return $this->belongsTo(Outlet::class);
    }
}

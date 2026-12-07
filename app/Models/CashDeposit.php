<?php

namespace App\Models;

use App\Core\Support\{Auditable, HasUuidKey, NoDelete};

use Illuminate\Database\Eloquent\Model;

class CashDeposit extends Model
{
    use HasUuidKey, NoDelete, Auditable, \App\Core\Sync\Syncable;

    protected $guarded = [];

    protected $casts = ['business_date' => 'date'];

    public function cashier()
    {
        return $this->belongsTo(User::class, 'cashier_id');
    }
}

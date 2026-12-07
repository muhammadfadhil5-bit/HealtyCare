<?php

namespace App\Models;

use App\Core\Support\{Auditable, HasUuidKey, NoDelete};

use Illuminate\Database\Eloquent\Model;

class InvoiceItem extends Model
{
    use HasUuidKey, NoDelete, Auditable;

    protected $guarded = [];

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

}

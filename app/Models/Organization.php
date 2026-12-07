<?php

namespace App\Models;

use App\Core\Support\HasUuidKey;
use Illuminate\Database\Eloquent\Model;

class Organization extends Model
{
    use HasUuidKey;

    protected $guarded = [];
}

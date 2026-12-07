<?php

namespace App\Models;

use App\Core\Support\HasUuidKey;
use Illuminate\Database\Eloquent\Model;

class SatusehatCredential extends Model
{
    use HasUuidKey;

    protected $guarded = [];

    protected $hidden = ['client_id', 'client_secret'];

    protected $casts = ['client_id' => 'encrypted', 'client_secret' => 'encrypted', 'organization_ihs_id' => 'encrypted'];
}

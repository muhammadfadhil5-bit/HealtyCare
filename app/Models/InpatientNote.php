<?php

namespace App\Models;

use App\Core\Support\{Auditable, HasUuidKey, NoDelete};
use App\Core\Sync\Syncable;
use Illuminate\Database\Eloquent\Model;

/** Catatan perkembangan dokter/perawat; tidak bisa diubah, koreksi lewat catatan baru (C46). */
class InpatientNote extends Model
{
    use HasUuidKey, NoDelete, Auditable, Syncable;

    protected $guarded = [];

    protected $casts = ['soap' => 'array', 'vitals' => 'array'];

    public function author() { return $this->belongsTo(User::class, 'author_id'); }
}

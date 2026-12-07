<?php

namespace App\Models;

use App\Core\Support\HasUuidKey;
use Illuminate\Database\Eloquent\Model;

/** K03: entri antrian satu kunjungan di satu tahap (triase / dokter). */
class QueueEntry extends Model
{
    use HasUuidKey;

    protected $guarded = [];

    protected $casts = ['queue_date' => 'date', 'called_at' => 'datetime', 'served_at' => 'datetime', 'done_at' => 'datetime'];

    public const STAGES = ['triage' => 'Triase', 'doctor' => 'Dokter'];

    public const STATUS = ['waiting' => 'Menunggu', 'called' => 'Dipanggil', 'serving' => 'Dilayani', 'done' => 'Selesai', 'cancelled' => 'Batal'];

    /** Status yang dianggap masih di antrian (paling banyak satu per kunjungan per tahap). */
    public const ACTIVE = ['waiting', 'called', 'serving'];

    public function visit()
    {
        return $this->belongsTo(Visit::class);
    }
}

<?php

namespace App\Models;

use App\Core\Support\{HasUuidKey, NoDelete};
use Illuminate\Database\Eloquent\Model;

/** Dokumen pasien (K07), termasuk scan "Rekam medis lama". Tidak bisa dihapus (C46). */
class PatientDocument extends Model
{
    use HasUuidKey, NoDelete;

    public const CATEGORIES = ['rekam_medis_lama' => 'Rekam medis lama', 'hasil_luar' => 'Hasil pemeriksaan luar', 'lainnya' => 'Lainnya'];

    protected $guarded = [];
}

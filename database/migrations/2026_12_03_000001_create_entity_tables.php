<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Membuat tabel e_{key} untuk semua entitas di config/entities.php. Tabel baru = migrasi baru (jangan ubah yang sudah jalan). */
return new class extends Migration {
    public function up(): void
    {
        foreach (config('entities') as $key => $spec) {
            Schema::create("e_$key", function (Blueprint $t) use ($spec) {
                $t->uuid('id')->primary();
                $t->uuid('outlet_id')->nullable()->index();
                foreach ($spec['fields'] as $name => $f) {
                    if ($name === 'outlet_id') {
                        continue;   // kolom outlet_id sudah ada (dipakai juga sebagai tujuan pada distributions)
                    }
                    match ($f['t']) {
                        'text' => $t->text($name)->nullable(),
                        'int' => $t->integer($name)->nullable(),
                        'decimal' => $t->decimal($name, 14, 2)->nullable(),
                        'date' => $t->date($name)->nullable(),
                        'bool' => $t->boolean($name)->default(false),
                        'ref' => $t->string($name, 36)->nullable()->index(),
                        default => $t->string($name)->nullable(),
                    };
                }
                $t->boolean('is_active')->default(true);
                $t->unsignedInteger('version')->default(0);
                $t->timestamps();
            });
        }

        Schema::table('outlets', function (Blueprint $t) {
            $t->decimal('latitude', 10, 7)->nullable();
            $t->decimal('longitude', 10, 7)->nullable();
            $t->unsignedInteger('geofence_m')->default(100);
        });
    }

    public function down(): void
    {
        foreach (array_keys(config('entities')) as $key) {
            Schema::dropIfExists("e_$key");
        }
        Schema::table('outlets', fn (Blueprint $t) => $t->dropColumn(['latitude', 'longitude', 'geofence_m']));
    }
};

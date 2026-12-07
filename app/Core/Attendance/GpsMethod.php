<?php

namespace App\Core\Attendance;

use App\Models\Outlet;
use Illuminate\Http\Request;

class GpsMethod implements AttendanceMethod
{
    public function verify(Request $request, ?Outlet $outlet): array
    {
        $d = $request->validate(['latitude' => 'required|numeric|between:-90,90', 'longitude' => 'required|numeric|between:-180,180']);

        if ($outlet) {
            abort_if($outlet->latitude === null || $outlet->longitude === null, 422, 'Koordinat outlet belum diatur oleh manajemen.');
            $dist = self::distanceMeters((float) $d['latitude'], (float) $d['longitude'], (float) $outlet->latitude, (float) $outlet->longitude);
            abort_if($dist > $outlet->geofence_m, 422, 'Di luar area kerja ('.round($dist).' m dari outlet, batas '.$outlet->geofence_m.' m).');
        }

        return ['latitude' => $d['latitude'], 'longitude' => $d['longitude']];
    }

    public static function distanceMeters(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $r = 6371000;
        $a = sin(deg2rad($lat2 - $lat1) / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin(deg2rad($lon2 - $lon1) / 2) ** 2;

        return 2 * $r * asin(min(1, sqrt($a)));
    }
}

<?php

namespace App\Core\Attendance;

use App\Models\Outlet;
use Illuminate\Http\Request;

/**
 * Titik perluasan absensi. Tambahkan finger / NFC / wajah dengan kelas baru lalu daftarkan di config('erp.attendance.methods').
 * verify() mengembalikan data tambahan untuk log (mis. latitude/longitude) atau abort() bila ditolak.
 */
interface AttendanceMethod
{
    public function verify(Request $request, ?Outlet $outlet): array;
}

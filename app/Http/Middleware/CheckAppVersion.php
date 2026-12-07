<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Server lokal mengirim X-App-Version. Bila versi di bawah ERP_MIN_APP_VERSION, sinkronisasi ditolak (HTTP 426)
 * supaya outlet lama tidak mengirim struktur data usang. Tidak aktif bila ERP_MIN_APP_VERSION kosong.
 */
class CheckAppVersion
{
    public function handle(Request $request, Closure $next)
    {
        $min = config('erp.min_app_version');
        if ($min && $request->is('api/sync/*') && ! $request->is('api/sync/ping')) {
            $v = (string) $request->header('X-App-Version', '0');
            if (version_compare($v, $min, '<')) {
                return response()->json(['message' => "Versi aplikasi outlet ($v) di bawah minimum $min. Perbarui server lokal.", 'min_version' => $min], 426);
            }
        }

        return $next($request);
    }
}

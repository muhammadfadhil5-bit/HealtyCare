<?php

namespace App\Modules\Organization\Http;

use App\Models\Outlet;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;

class OutletActivationController extends Controller
{
    /** Dipanggil `erp:install-outlet` dari server lokal. Token sekali pakai. */
    public function __invoke(Request $request)
    {
        $data = $request->validate(['token' => 'required|string', 'app_version' => 'nullable|string|max:30']);

        $outlet = Outlet::where('activation_token_hash', Outlet::hashToken($data['token']))
            ->where(fn ($q) => $q->where('status', 'pending')->orWhere(fn ($w) => $w->where('status', 'active')->whereNull('sync_key_hash'))) // §15: token diterbitkan ulang
            ->first();

        if (! $outlet) {
            return response()->json(['message' => 'Token tidak valid atau sudah dipakai.'], 422);
        }

        $syncKey = Str::random(48);
        $outlet->update([
            'status' => 'active',
            'activated_at' => $outlet->activated_at ?? now(),
            'activation_token_hash' => null,   // sekali pakai
            'sync_key_hash' => Outlet::hashToken($syncKey),
            'app_version' => $data['app_version'] ?? null,
            'last_seen_at' => now(),
        ]);

        return response()->json([
            'sync_key' => $syncKey,
            'organization' => $outlet->organization?->only(['id', 'name', 'code']),
            'outlet' => $outlet->only(['id', 'organization_id', 'code', 'name', 'classification', 'services', 'payers', 'address', 'city', 'phone', 'latitude', 'longitude', 'geofence_m']),
        ]);
    }
}

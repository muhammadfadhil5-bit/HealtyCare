<?php

namespace App\Modules\Organization\Http;

use App\Core\Outlet\ServiceCatalog;
use App\Models\Organization;
use App\Models\Outlet;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OutletController extends Controller
{
    public function index()
    {
        return view('organization::index', ['outlets' => Outlet::orderBy('name')->get()]);
    }

    public function create()
    {
        return view('organization::create', [
            'classifications' => config('erp.classifications'),
            'services' => config('erp.services'),
            'presets' => config('erp.presets'),
            'payers' => config('erp.payers'),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:150',
            'code' => 'required|string|max:30|alpha_dash|unique:outlets,code',
            'classification' => 'required|in:'.implode(',', array_keys(config('erp.classifications'))),
            'services' => 'required|array',
            'services.*' => 'string',
            'payers' => 'nullable|array',
            'address' => 'nullable|string',
            'city' => 'nullable|string|max:100',
            'phone' => 'nullable|string|max:30',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'geofence_m' => 'nullable|integer|min:10|max:5000',
        ]);

        $errors = ServiceCatalog::validate($data['classification'], $data['services']);
        if ($errors) {
            throw ValidationException::withMessages(['services' => $errors]);
        }

        $token = Str::random(40);
        $org = Organization::first() ?? Organization::create(['name' => config('app.name'), 'code' => 'ORG']);

        $outlet = Outlet::create([
            'organization_id' => $org->id,
            'name' => $data['name'],
            'code' => strtoupper($data['code']),
            'classification' => $data['classification'],
            'services' => array_values($data['services']),
            'payers' => array_values($data['payers'] ?? ['umum']),
            'address' => $data['address'] ?? null,
            'city' => $data['city'] ?? null,
            'phone' => $data['phone'] ?? null,
            'latitude' => $data['latitude'] ?? null,
            'longitude' => $data['longitude'] ?? null,
            'geofence_m' => $data['geofence_m'] ?? 100,
            'status' => 'pending',
            'activation_token_hash' => Outlet::hashToken($token),
        ]);

        // Token asli hanya ditampilkan sekali
        return redirect()->route('outlets.show', $outlet)->with('token', $token)->with('status', 'Outlet dibuat. Salin token aktivasi sekarang.');
    }

    public function show(Outlet $outlet)
    {
        return view('organization::show', ['outlet' => $outlet]);
    }

    public function deactivate(Outlet $outlet)
    {
        $outlet->update(['status' => 'inactive']);

        return back()->with('status', 'Outlet dinonaktifkan. Data tetap tersimpan.');
    }

    public function reactivate(Outlet $outlet)
    {
        $outlet->update(['status' => $outlet->activated_at ? 'active' : 'pending']);

        return back()->with('status', 'Outlet diaktifkan kembali.');
    }

    public function regenerateToken(Outlet $outlet)
    {
        abort_if($outlet->status === 'active' && $outlet->activated_at, 422, 'Outlet sudah teraktivasi.');
        $token = Str::random(40);
        $outlet->update(['activation_token_hash' => Outlet::hashToken($token), 'status' => 'pending']);

        return back()->with('token', $token)->with('status', 'Token baru dibuat.');
    }
}

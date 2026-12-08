<?php

namespace App\Modules\Dashboard\Http;

use App\Core\Outlet\ModuleResolver;
use App\Models\Booking;
use App\Models\Outlet;
use App\Models\SatusehatSubmission;
use App\Models\SyncOutbox;
use Illuminate\Routing\Controller;

class DashboardController extends Controller
{
    public function __invoke(ModuleResolver $modules)
    {
        if (request()->user()?->role === 'housekeeping' && \Illuminate\Support\Facades\Route::has('housekeeping.index')) {
            return redirect()->route('housekeeping.index');
        }
        if ($modules->isCloud() && request()->user()?->can('dashboard.owner.view')) {
            return app(OwnerDashboardController::class)->index(request());
        }
        if ($modules->isCloud() && array_key_exists((string) request()->user()?->role, config('rbac.menus', []))) {
            return view('dashboard::role', ['cards' => \App\Core\Reporting\RoleDashboard::cards(request()->user()), 'title' => 'Dashboard '.request()->user()->roleLabel()]);
        }
        if ($modules->isCloud()) {
            return view('dashboard::cloud', [
                'outletsActive' => Outlet::where('status', 'active')->count(),
                'outletsPending' => Outlet::where('status', 'pending')->count(),
                'bookingsToday' => Booking::whereDate('visit_date', today())->count(),
                'submissions' => SatusehatSubmission::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
                'recent' => Outlet::latest()->limit(5)->get(),
            ]);
        }

        return view('dashboard::local', [
            'outlet' => Outlet::current(),
            'modules' => $modules->enabled(),
            'outboxPending' => SyncOutbox::where('status', 'pending')->count(),
            'lastSent' => ($t = SyncOutbox::where('status', 'sent')->max('updated_at')) ? \Illuminate\Support\Carbon::parse($t) : null,
            'visitsToday' => $modules->isEnabled('Registration') ? \App\Models\Visit::whereDate('visit_date', today())->count() : null,
            'unpaid' => $modules->isEnabled('Billing') ? \App\Models\Invoice::where('status', 'open')->count() : null,
        ]);
    }
}

<?php

namespace App\Modules\Audit\Http;

use App\Core\Support\PageSize;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

class AuditController extends Controller
{
    public function __invoke(Request $request)
    {
        $q = DB::table('audit_logs')->leftJoin('users', 'users.id', '=', 'audit_logs.user_id')->orderByDesc('audit_logs.id')->select('audit_logs.*', 'users.name as user_name');
        $user = $request->user();
        if ($user->account_type === 'OUTLET') $q->where('audit_logs.outlet_id', $user->outlet_id);
        if ($user->account_type === 'OUTLET' && $user->role === 'doctor') $q->whereIn('audit_logs.entity', ['consultations', 'diagnoses', 'prescriptions']);
        foreach (['entity', 'entity_id', 'action', 'user_id'] as $f) {
            if ($request->filled($f)) {
                $q->where("audit_logs.$f", $request->query($f));
            }
        }
        if ($request->filled('from')) $q->whereDate('audit_logs.created_at', '>=', $request->query('from'));
        if ($request->filled('to')) $q->whereDate('audit_logs.created_at', '<=', $request->query('to'));
        $logs = $q->paginate(PageSize::from($request))->withQueryString();
        if ($user->account_type === 'OUTLET' && $user->role !== 'doctor') {
            $logs->getCollection()->transform(function ($row) {
                $changes = json_decode($row->changes ?? '{}', true) ?: [];
                if (($changes['category'] ?? null) === 'medical' || in_array($row->entity, ['consultations', 'prescriptions', 'diagnoses'], true)) {
                    $row->changes = json_encode(array_intersect_key($changes, array_flip(['patient', 'patient_id', 'visit', 'visit_id', 'kind', 'type', 'reason', 'status', 'old_status', 'new_status', 'action'])));
                }
                return $row;
            });
        }

        return view('audit::index', ['logs' => $logs, 'entities' => DB::table('audit_logs')->distinct()->pluck('entity')]);
    }
}

<?php

namespace App\Modules\Dental\Http;

use App\Core\Outlet\CurrentOutlet;
use App\Models\Entity;
use App\Models\Patient;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class DentalController extends Controller
{
    public const UPPER = [18, 17, 16, 15, 14, 13, 12, 11, 21, 22, 23, 24, 25, 26, 27, 28];
    public const LOWER = [48, 47, 46, 45, 44, 43, 42, 41, 31, 32, 33, 34, 35, 36, 37, 38];

    public function index(Request $request)
    {
        $patient = $request->filled('patient') ? Patient::findOrFail($request->query('patient')) : null;
        $latest = [];
        $history = collect();
        if ($patient) {
            $history = Entity::for('tooth_records')->newQuery()->where('patient_id', $patient->id)->orderBy('recorded_on')->orderBy('created_at')->get();
            foreach ($history as $r) {
                $latest[$r->tooth_no] = $r->condition;   // catatan terbaru menimpa yang lama; riwayat tetap utuh
            }
        }

        return view('dental::index', [
            'patient' => $patient, 'latest' => $latest, 'history' => $history->reverse()->take(20),
            'patients' => Patient::where('is_active', true)->orderBy('name')->limit(300)->get(),
            'upper' => self::UPPER, 'lower' => self::LOWER, 'conditions' => config('entities.tooth_records.fields.condition.o'),
        ]);
    }

    public function record(Request $request, Patient $patient)
    {
        $d = $request->validate(['tooth_no' => 'required|integer|in:'.implode(',', array_merge(self::UPPER, self::LOWER)), 'condition' => 'required|in:'.implode(',', array_keys(config('entities.tooth_records.fields.condition.o'))), 'notes' => 'nullable|string|max:300']);
        Entity::for('tooth_records')->newQuery()->create($d + ['patient_id' => $patient->id, 'recorded_on' => today()->toDateString(), 'outlet_id' => CurrentOutlet::id(), 'is_active' => true]);

        return back()->with('status', 'Gigi '.$d['tooth_no'].' dicatat.');
    }
}

<?php

namespace App\Modules\OnlineBooking\Http;

use App\Models\Booking;
use App\Models\Entity;
use App\Models\Outlet;
use App\Core\Support\PageSize;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BookingController extends Controller
{
    private function openOutlets()
    {
        return Outlet::where('status', 'active')->orderBy('name')->get()
            ->filter(fn ($o) => in_array('booking_online', $o->services ?? [], true))->values();
    }

    public function form()
    {
        abort_unless(config('erp.mode') === 'cloud', 404);
        return view('onlinebooking::form', ['outlets' => $this->openOutlets()]);
    }

    public function schedules(Request $request)
    {
        abort_unless(config('erp.mode') === 'cloud', 404);
        $d = $request->validate(['outlet_id' => 'required|uuid|exists:outlets,id', 'visit_date' => 'required|date|after_or_equal:today']);
        $outlet = Outlet::where('status', 'active')->whereKey($d['outlet_id'])->firstOrFail();
        abort_unless(in_array('booking_online', $outlet->services ?? [], true), 422, 'Cabang belum membuka booking online.');
        $weekday = (string) Carbon::parse($d['visit_date'])->dayOfWeekIso;
        $schedules = Entity::for('doctor_schedules')->newQuery()->where('outlet_id', $outlet->id)
            ->where('weekday', $weekday)->where('is_active', true)->orderBy('start_time')->get();

        $availableSchedules = $schedules->map(function ($schedule) use ($d) {
            $used = Booking::where('schedule_id', $schedule->id)->whereDate('visit_date', $d['visit_date'])
                ->whereIn('status', Booking::HOLDS_QUOTA)->count();
            $quota = (int) $schedule->quota_online;
            if ($quota <= $used || ! $schedule->start_time || ! $schedule->end_time) return null;
            if ($d['visit_date'] === today()->toDateString() && substr((string) $schedule->end_time, 0, 5) <= now()->format('H:i')) return null;

            $start = substr($schedule->start_time, 0, 5);
            if ($d['visit_date'] === today()->toDateString()) $start = max($start, now()->format('H:i'));
            return ['id' => $schedule->id, 'doctor' => $schedule->doctor_name, 'poli' => $schedule->poli ?: 'umum', 'start' => $start, 'end' => substr($schedule->end_time, 0, 5), 'remaining' => $quota - $used];
        })->filter()->values();
        $polis = collect(config('erp.polis'))->filter(function ($poli) use ($outlet) {
            if ($poli['hidden'] ?? false) return false;
            return $poli['service'] ? in_array($poli['service'], $outlet->services ?? [], true) : in_array('rawat_jalan', $outlet->services ?? [], true);
        })->map(fn ($poli) => $poli['label']);

        return response()->json(['schedules' => $availableSchedules, 'polis' => $polis]);
    }

    public function submit(Request $request)
    {
        abort_unless(config('erp.mode') === 'cloud', 404);
        $data = $request->validate([
            'outlet_id' => 'required|exists:outlets,id',
            'patient_name' => 'required|string|max:150',
            'phone' => 'required|string|max:30',
            'identity_type' => 'required|in:NIK,NIK_WALI,PASPOR',
            'identity_number' => 'required|string|max:40',
            'guardian_nik' => 'nullable|digits:16',
            'birth_date' => 'required|date|before_or_equal:today',
            'sex' => 'required|in:L,P',
            'address' => 'nullable|string|max:500',
            'visit_date' => 'required|date|after_or_equal:today',
            'visit_time' => 'required|date_format:H:i',
            'schedule_id' => 'required|uuid',
            'poli' => 'required|string|max:50',
            'complaint' => 'nullable|string|max:500',
        ]);

        if ($data['identity_type'] === 'NIK') {
            validator($data, ['identity_number' => 'digits:16'])->validate();
        } elseif ($data['identity_type'] === 'NIK_WALI') {
            validator($data, ['identity_number' => 'digits:16'])->validate();
            $data['guardian_nik'] = $data['identity_number'];
        } elseif ($data['identity_type'] === 'PASPOR') {
            validator($data, ['identity_number' => ['regex:/^[A-Za-z0-9-]{4,40}$/']])->validate();
        }

        $outlet = Outlet::where('status', 'active')->findOrFail($data['outlet_id']);
        abort_unless(in_array('booking_online', $outlet->services ?? [], true), 422, 'Cabang tidak menerima booking online.');
        if ($data['identity_type'] === 'NIK_WALI') $data['guardian_nik'] = $data['identity_number'];
        $availablePolis = collect(config('erp.polis'))->filter(function ($poli) use ($outlet) {
            if ($poli['hidden'] ?? false) return false;
            return $poli['service'] ? in_array($poli['service'], $outlet->services ?? [], true) : in_array('rawat_jalan', $outlet->services ?? [], true);
        });
        if (! $availablePolis->has($data['poli'])) throw ValidationException::withMessages(['poli' => 'Poli tidak tersedia di cabang yang dipilih.']);
        $data['service'] = $availablePolis[$data['poli']]['service'] ?? 'rawat_jalan';

        DB::transaction(function () use (&$data, $outlet) {
            $weekday = (string) Carbon::parse($data['visit_date'])->dayOfWeekIso;
            $schedule = Entity::for('doctor_schedules')->newQuery()->whereKey($data['schedule_id'])->lockForUpdate()->first();
            if (! $schedule || $schedule->outlet_id !== $outlet->id || (string) $schedule->weekday !== $weekday || ($schedule->poli ?: 'umum') !== $data['poli'] || ! $schedule->is_active) {
                throw ValidationException::withMessages(['schedule_id' => 'Jadwal praktik tidak tersedia pada tanggal yang dipilih. Silakan pilih jadwal lain.']);
            }
            $startsAt = substr((string) $schedule->start_time, 0, 5);
            $endsAt = substr((string) $schedule->end_time, 0, 5);
            if (! ($startsAt <= $data['visit_time'] && $data['visit_time'] < $endsAt)) throw ValidationException::withMessages(['visit_time' => 'Jam booking harus berada di dalam jam praktik dokter.']);
            if ($data['visit_date'] === today()->toDateString() && $data['visit_time'] < now()->format('H:i')) throw ValidationException::withMessages(['visit_time' => 'Jam booking pada hari ini harus belum terlewati.']);

            $quota = (int) $schedule->quota_online;
            $used = Booking::where('schedule_id', $schedule->id)->whereDate('visit_date', $data['visit_date'])->whereIn('status', Booking::HOLDS_QUOTA)->count();
            if ($quota < 1 || $used >= $quota) throw ValidationException::withMessages(['schedule_id' => 'Kuota booking pada jadwal ini sudah penuh. Silakan pilih jadwal lain.']);
            $slotTaken = Booking::where('schedule_id', $schedule->id)->whereDate('visit_date', $data['visit_date'])
                ->where('visit_time', $data['visit_time'])->whereIn('status', Booking::HOLDS_QUOTA)->exists();
            if ($slotTaken) throw ValidationException::withMessages(['visit_time' => 'Jam tersebut sudah dipesan. Pilih jam lain yang masih berada dalam jadwal praktik.']);

            $conflict = Booking::whereDate('visit_date', $data['visit_date'])
                ->where('visit_time', $data['visit_time'])->whereIn('status', Booking::HOLDS_QUOTA)
                ->where(function ($query) use ($data) {
                    if ($data['identity_type'] === 'NIK') {
                        $query->where(fn ($person) => $person->where('identity_type', 'NIK')->where('identity_number', $data['identity_number']))
                            ->orWhere('nik', $data['identity_number']);
                    } else {
                        $identityColumn = $data['identity_type'] === 'NIK_WALI' ? 'guardian_nik' : 'identity_number';
                        $query->where($identityColumn, $data['identity_number'])
                            ->whereDate('birth_date', $data['birth_date'])
                            ->whereRaw('LOWER(patient_name) = ?', [mb_strtolower(trim($data['patient_name']))]);
                    }
                })->exists();
            if ($conflict) throw ValidationException::withMessages(['visit_time' => 'Anda sudah memiliki booking aktif pada jadwal ini.']);

            $data['outlet_id'] = $outlet->id;
            $data['schedule_id'] = $schedule->id;
            $data['doctor_name'] = $schedule->doctor_name;
            $data['nik'] = $data['identity_type'] === 'NIK' ? $data['identity_number'] : null;
            $data['booking_code'] = strtoupper('BK-'.\Illuminate\Support\Str::random(8));
            $data['status'] = 'dipesan';
            $data['status_history'] = [['status' => 'dipesan', 'at' => now()->toIso8601String(), 'source' => 'cloud']];
            Booking::create($data);
        });

        return redirect()->route('booking.form')->with('status', 'Booking diterima. Kami akan menghubungi Anda untuk konfirmasi.');
    }

    public function index(Request $request)
    {
        return view('onlinebooking::index', ['bookings' => Booking::with('outlet')->latest()->paginate(PageSize::from($request))->withQueryString(), 'statuses' => ['dipesan' => Booking::STATUSES['dipesan'], 'batal' => Booking::STATUSES['batal']]]);
    }

    public function status(Request $request, Booking $booking)
    {
        $data = $request->validate(['status' => 'required|in:dipesan,batal']);
        $was = $booking->status;
        abort_if($booking->visit_id && $data['status'] !== $was, 409, 'Booking sudah menjadi kunjungan; perubahan cloud ditolak.');
        if ($was !== $data['status']) {
            $data['status_history'] = array_merge($booking->status_history ?? [], [['status' => $data['status'], 'at' => now()->toIso8601String(), 'source' => 'cloud']]);
        }
        $booking->update($data);
        if ($was !== $booking->status && in_array($booking->status, ['diterima', 'batal'], true)) {
            $text = $booking->status === 'diterima'
                ? "Halo {$booking->patient_name}, booking Anda tanggal {$booking->visit_date->format('d M Y')} di {$booking->outlet->name} telah dikonfirmasi."
                : "Halo {$booking->patient_name}, booking Anda tanggal {$booking->visit_date->format('d M Y')} dibatalkan. Hubungi kami untuk jadwal ulang.";
            \App\Core\Notify\NotificationService::send($booking->phone, $text);
        }

        return back()->with('status', 'Status booking diperbarui.');
    }
}

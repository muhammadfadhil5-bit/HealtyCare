<?php

namespace App\Modules\Registration\Http;

use App\Core\Outlet\CurrentOutlet;
use App\Models\QueueEntry;
use App\Models\Visit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class QueueScreenController extends Controller
{
    /** Layar antrian (TV ruang tunggu) boleh dibuka staf pelayanan: pendaftaran, perawat triase, dan dokter. */
    private function authorizeScreen(): void
    {
        $user = auth()->user();
        abort_unless($user && ($user->can('registration.view') || $user->can('triage.view') || $user->can('emr.view')), 403);
    }

    public function show()
    {
        $this->authorizeScreen();
        return response()->view('registration::queue-screen')
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate');
    }

    public function data(Request $request): JsonResponse
    {
        $this->authorizeScreen();
        $visits = Visit::query()
            ->where('outlet_id', CurrentOutlet::id())
            ->whereDate('visit_date', today())
            ->whereNotIn('status', ['cancelled', 'no_show'])
            ->get();
        $byPoli = $visits->groupBy('poli');
        $entries = QueueEntry::with('visit')->where('outlet_id', CurrentOutlet::id())->whereDate('queue_date', today())
            ->where('status', '!=', 'cancelled')->get()->groupBy(fn ($e) => $e->visit?->poli);

        // Setiap poli punya satu kartu: panggilan triase dan dokter untuk pasien poli itu tampil di kartunya sendiri.
        $polis = collect(CurrentOutlet::polis())->map(function (string $label, string $key) use ($byPoli, $entries) {
            $poliVisits = $byPoli->get($key, collect());
            $poliEntries = $entries->get($key, collect());
            $triageCalled = $poliEntries->where('stage', 'triage')->where('status', 'called')
                ->map(fn ($e) => ['code' => $e->queue_code, 'room' => $e->room ?: 'Ruang triase', 'at' => $e->called_at]);
            $doctorCalled = $poliEntries->where('stage', 'doctor')->whereIn('status', ['called', 'serving'])
                ->map(fn ($e) => ['code' => $e->queue_code, 'room' => $e->room ?: 'Ruang dokter', 'at' => $e->called_at ?? $e->served_at]);
            $supportCalled = $poliEntries->whereIn('stage', ['lab', 'rad'])->whereIn('status', ['called', 'serving'])
                ->map(fn ($e) => ['code' => $e->queue_code, 'room' => $e->room ?: \App\Core\Lab\SupportOrders::ROOM[$e->stage], 'at' => $e->called_at ?? $e->served_at]);
            $calling = $triageCalled->concat($doctorCalled)->concat($supportCalled)->sortByDesc('at')->first();
            $triageWaiting = $poliEntries->where('stage', 'triage')->where('status', 'waiting')->sortBy('position');
            $doctorWaiting = $poliEntries->where('stage', 'doctor')->where('status', 'waiting')->sortBy('position');
            $next = $triageWaiting->first() ?? $doctorWaiting->first();
            $lastDone = $poliVisits->where('status', 'done')->sortByDesc('queue_no')->first();
            $highest = $poliVisits->max('queue_no');

            return [
                'key' => $key,
                'label' => $label,
                'calling' => $calling['code'] ?? null,
                'calling_room' => $calling['room'] ?? null,
                'last_done' => $lastDone?->queue_code,
                'next' => $next?->queue_code,
                'waiting_count' => $triageWaiting->count() + $doctorWaiting->count(),
                'registered_through' => $highest ? strtoupper(substr($key, 0, 1)).str_pad((string) $highest, 3, '0', STR_PAD_LEFT) : null,
            ];
        })->values();

        return response()->json([
            'clinic' => CurrentOutlet::get()->name,
            'announcements' => $this->announcements(),
            'polis' => $polis,
            'updated_at' => now()->toIso8601String(),
            'announce_window' => self::ANNOUNCE_SECONDS,
        ])->header('Cache-Control', 'no-store, no-cache, must-revalidate');
    }

    /** Panggilan dalam jendela ini tetap diumumkan walau perawat sudah klik Mulai Periksa sebelum layar sempat memuat ulang. */
    public const ANNOUNCE_SECONDS = 120;

    /**
     * Pengumuman suara: setiap Panggil / Panggil Ulang triase (key = id:call_count) dan setiap pasien
     * Panggil / Panggil Ulang dari Antrian Dokter (key yang sama). Urut dari yang paling lama supaya dibacakan berurutan.
     */
    private function announcements(): array
    {
        $since = now()->subSeconds(self::ANNOUNCE_SECONDS);
        $polis = CurrentOutlet::polis();
        $rooms = ['triage' => 'ruang triase', 'doctor' => 'ruang dokter', 'lab' => 'Laboratorium', 'rad' => 'Radiologi'];
        $calls = QueueEntry::with('visit')->where('outlet_id', CurrentOutlet::id())->whereIn('stage', array_keys($rooms))->whereDate('queue_date', today())
            ->where('called_at', '>=', $since)->where('status', '!=', 'cancelled')->get()
            ->map(fn ($e) => ['key' => $e->id.':'.$e->call_count, 'code' => $e->queue_code, 'room' => $e->room ?: $rooms[$e->stage], 'at' => $e->called_at, 'poli' => $e->visit?->poli]);

        return $calls->sortBy('at')->map(fn ($a) => ['key' => $a['key'], 'code' => $a['code'], 'room' => trim($a['room']), 'poli' => $a['poli']])->values()->all();
    }
}

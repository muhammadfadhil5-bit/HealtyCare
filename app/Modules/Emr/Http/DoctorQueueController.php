<?php

namespace App\Modules\Emr\Http;

use App\Core\Outlet\CurrentOutlet;
use App\Core\Queue\StageQueue;
use App\Models\QueueEntry;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * K03 Antrian Dokter: dokter memanggil pasien yang sudah selesai triase. Panggilan tampil di kartu poli
 * pada Layar Antrian dan dibacakan ("silakan menuju Ruang Poli Umum").
 */
class DoctorQueueController extends Controller
{
    /** Panggil pasien menunggu paling atas di antrian dokter ini. */
    public function callNext(Request $request)
    {
        $entry = QueueEntry::with('visit')->where('outlet_id', CurrentOutlet::id())->where('stage', 'doctor')
            ->whereDate('queue_date', today())->where('status', 'waiting')->orderBy('position')->get()
            ->first(fn (QueueEntry $e) => $this->mine($e));
        if (! $entry) {
            return back()->with('status', 'Tidak ada pasien yang menunggu dokter.');
        }

        return $this->call($request, $entry);
    }

    public function call(Request $request, QueueEntry $entry)
    {
        $this->own($entry);
        $entry = StageQueue::call($entry, self::room($entry), auth()->id());

        // RM1: Panggil langsung membuka halaman Pemeriksaan pasien itu.
        return redirect()->route('emr.show', $entry->visit_id)->with('status', "Memanggil {$entry->queue_code} ke {$entry->room}.");
    }

    public function recall(QueueEntry $entry)
    {
        $this->own($entry);
        StageQueue::recall($entry, auth()->id());

        return back()->with('status', "Panggilan {$entry->queue_code} diulang.");
    }

    public function skip(QueueEntry $entry)
    {
        $this->own($entry);
        StageQueue::skip($entry);

        return back()->with('status', "{$entry->queue_code} dilewati dan dipindah ke paling bawah antrian dokter.");
    }

    /** Ruang tujuan panggilan dokter, mis. "Ruang Poli Umum", "Ruang KIA". */
    public static function room(QueueEntry $entry): string
    {
        $label = CurrentOutlet::polis()[$entry->visit->poli] ?? $entry->visit->poli;

        return 'Ruang '.$label;
    }

    private function mine(QueueEntry $entry): bool
    {
        $user = auth()->user();

        return $user->role !== 'doctor' || $entry->visit?->doctor_id === null || (int) $entry->visit->doctor_id === (int) $user->id;
    }

    private function own(QueueEntry $entry): void
    {
        $entry->loadMissing('visit');
        abort_unless($entry->outlet_id === CurrentOutlet::id() && $entry->stage === 'doctor', 404);
        abort_unless($this->mine($entry), 403, 'Pasien ini milik dokter lain.');
    }
}

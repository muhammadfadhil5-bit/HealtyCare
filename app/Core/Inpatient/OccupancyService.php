<?php

namespace App\Core\Inpatient;

use App\Core\Outlet\CurrentOutlet;
use App\Models\Admission;
use App\Models\Entity;
use App\Models\RoomRequest;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;

/**
 * Kalender okupansi dan indikator rawat inap [tambahan, permintaan user].
 * Asumsi: 1 kamar = 1 tempat tidur (status dicatat per kamar, Spec Rawat Inap PT-6).
 * Hari perawatan = sensus harian: pasien dihitung pada setiap tanggal yang dilalui masa rawatnya
 * (masuk dan keluar di hari yang sama tetap 1 hari).
 */
class OccupancyService
{
    /** Masa rawat [mulai, selesai] sebuah admission; yang masih dirawat berakhir "sekarang". */
    public static function stay(Admission $a): array
    {
        return [$a->checked_in_at, $a->checked_out_at ?? now()];
    }

    /** Admission yang masa rawatnya bersinggungan dengan [from, to]. */
    public static function admissions(Carbon $from, Carbon $to): Collection
    {
        return Admission::with('patient')->where('outlet_id', CurrentOutlet::id())->whereNotNull('checked_in_at')
            ->where('checked_in_at', '<=', $to)->where(fn ($q) => $q->whereNull('checked_out_at')->orWhere('checked_out_at', '>=', $from))->get();
    }

    /** Potongan kamar per admission dari riwayat pindah kamar: [[room_id, code, from, to]]. */
    public static function segments(Admission $a): array
    {
        [$start, $end] = self::stay($a);
        $hist = collect($a->room_history ?: [['room_id' => $a->room_id, 'code' => $a->room_code, 'from' => $start->toDateTimeString()]])->values();
        $out = [];
        foreach ($hist as $i => $h) {
            $from = Carbon::parse($h['from']);
            $to = isset($hist[$i + 1]) ? Carbon::parse($hist[$i + 1]['from']) : $end;
            $out[] = ['room_id' => $h['room_id'] ?? $a->room_id, 'code' => $h['code'] ?? $a->room_code, 'from' => $from, 'to' => $to];
        }

        return $out;
    }

    /**
     * Kalender kamar × tanggal: sel berisi pasien yang menempati kamar pada tanggal itu,
     * plus jumlah permintaan/reservasi menunggu per kelas per tanggal rencana masuk.
     */
    public static function calendar(Carbon $from, int $days): array
    {
        $from = $from->copy()->startOfDay();
        $to = $from->copy()->addDays($days - 1)->endOfDay();
        $dates = collect(CarbonPeriod::create($from, $to->copy()->startOfDay()))->map(fn ($d) => $d->copy());
        $rooms = Entity::for('rooms')->newQuery()->where('is_active', true)->orderBy('class')->orderBy('code')->get();
        $grid = [];
        foreach (self::admissions($from, $to) as $a) {
            foreach (self::segments($a) as $s) {
                foreach ($dates as $d) {
                    if ($s['from']->lte($d->copy()->endOfDay()) && $s['to']->gte($d)) {
                        $grid[$s['room_id']][$d->toDateString()] = ['admission' => $a, 'name' => $a->patient->name, 'status' => $a->status];
                    }
                }
            }
        }
        $reserved = RoomRequest::where('outlet_id', CurrentOutlet::id())->whereIn('status', ['waiting', 'accepted'])->whereNotNull('planned_at')
            ->whereBetween('planned_at', [$from, $to])->get()
            ->groupBy(fn ($r) => $r->room_class)->map(fn ($g) => $g->countBy(fn ($r) => $r->planned_at->toDateString()));
        $capacity = $rooms->where('status', '!=', 'maintenance')->countBy('class');

        return compact('dates', 'rooms', 'grid', 'reserved', 'capacity');
    }

    /** Hari perawatan per tanggal (sensus harian) dalam periode. */
    public static function census(Carbon $from, Carbon $to): array
    {
        $out = [];
        $adms = self::admissions($from->copy()->startOfDay(), $to->copy()->endOfDay());
        foreach (CarbonPeriod::create($from->copy()->startOfDay(), $to->copy()->startOfDay()) as $d) {
            $out[$d->toDateString()] = $adms->filter(function ($a) use ($d) {
                [$s, $e] = self::stay($a);

                return $s->lte($d->copy()->endOfDay()) && $e->gte($d->copy()->startOfDay());
            })->count();
        }

        return $out;
    }

    /**
     * Indikator Depkes:
     *  BOR  = hari perawatan / (tempat tidur × hari periode) × 100%
     *  ALOS = total lama rawat pasien keluar / jumlah pasien keluar (hari)
     *  BTO  = jumlah pasien keluar / tempat tidur (kali)
     *  TOI  = (tempat tidur × hari periode − hari perawatan) / jumlah pasien keluar (hari)
     */
    public static function indicators(Carbon $from, Carbon $to): array
    {
        $from = $from->copy()->startOfDay();
        $to = $to->copy()->endOfDay();
        $days = (int) $from->diffInDays($to->copy()->startOfDay()) + 1;
        $rooms = Entity::for('rooms')->newQuery()->where('is_active', true)->get();
        $beds = $rooms->count();
        $census = self::census($from, $to);
        $patientDays = array_sum($census);
        $out = Admission::where('outlet_id', CurrentOutlet::id())->whereNotNull('checked_in_at')->whereBetween('checked_out_at', [$from, $to])->get();
        $discharged = $out->count();
        // Lama rawat: tanggal keluar − tanggal masuk; masuk dan keluar di hari yang sama = 1 hari.
        $los = $out->sum(fn ($a) => max(1, (int) $a->checked_in_at->copy()->startOfDay()->diffInDays($a->checked_out_at->copy()->startOfDay())));
        $available = $beds * $days;
        $byClass = $rooms->groupBy('class')->map(function ($rs, $class) use ($from, $to, $days) {
            $ids = $rs->pluck('id')->all();
            $pd = 0;
            foreach (self::admissions($from, $to) as $a) {
                foreach (CarbonPeriod::create($from, $to->copy()->startOfDay()) as $d) {
                    foreach (self::segments($a) as $s) {
                        if (in_array($s['room_id'], $ids, true) && $s['from']->lte($d->copy()->endOfDay()) && $s['to']->gte($d)) {
                            $pd++;
                            break;
                        }
                    }
                }
            }

            return ['beds' => count($ids), 'patient_days' => $pd, 'bor' => count($ids) ? round($pd / (count($ids) * $days) * 100, 1) : 0];
        });
        $revenue = \App\Models\InvoiceItem::query()->where('scope', 'kamar')->whereBetween('created_at', [$from, $to])
            ->whereIn('invoice_id', Admission::where('outlet_id', CurrentOutlet::id())->pluck('invoice_id'))->sum('amount');

        return [
            'days' => $days, 'beds' => $beds, 'patient_days' => $patientDays, 'discharged' => $discharged, 'admitted' => self::admissions($from, $to)->filter(fn ($a) => $a->checked_in_at->between($from, $to))->count(),
            'bor' => $available ? round($patientDays / $available * 100, 1) : 0,
            'alos' => $discharged ? round($los / $discharged, 1) : 0,
            'bto' => $beds ? round($discharged / $beds, 1) : 0,
            'toi' => $discharged ? round(($available - $patientDays) / $discharged, 1) : 0,
            'by_class' => $byClass, 'census' => $census, 'room_revenue' => (float) $revenue,
            'by_type' => $out->countBy(fn ($a) => $a->discharge_type ?: 'pulang'),
        ];
    }
}

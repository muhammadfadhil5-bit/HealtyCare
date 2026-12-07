<?php

namespace App\Core\Inpatient;

use App\Core\Billing\BillingService;
use App\Core\Billing\CashierService;
use App\Core\Inventory\StockService;
use App\Core\Outlet\CurrentOutlet;
use App\Models\Admission;
use App\Models\Consultation;
use App\Models\Entity;
use App\Models\ErCase;
use App\Models\InpatientNote;
use App\Models\Invoice;
use App\Models\MedAdministration;
use App\Models\MedOrder;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\RoomClass;
use App\Models\RoomRequest;
use App\Models\Tariff;
use App\Models\User;
use App\Models\Visit;
use App\Models\WardStockRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Spec Rawat Inap dan Housekeeping (K14, K34). */
class InpatientService
{
    public const WARD = 'ward';

    public const NURSES = ['ward_nurse', 'nurse'];

    private static function fail(array $errors): never
    {
        throw ValidationException::withMessages($errors);
    }

    // ---- Permintaan kamar (6) ----

    public static function request(Patient $patient, string $source, array $d, ?User $by, ?Visit $visit = null, ?int $doctorId = null): RoomRequest
    {
        $errors = [];
        if (trim((string) ($d['reason'] ?? '')) === '') $errors['reason'] = 'Isi alasan rawat / diagnosa awal.';
        if (! isset(self::classes()[$d['room_class'] ?? ''])) $errors['room_class'] = 'Pilih kelas kamar yang diminta.';
        if ($source === 'reservasi' && empty($d['planned_at'])) $errors['planned_at'] = 'Isi tanggal dan jam rencana masuk.';
        if ($errors) self::fail($errors);

        return RoomRequest::create(['outlet_id' => CurrentOutlet::id(), 'patient_id' => $patient->id, 'visit_id' => $visit?->id, 'source' => $source,
            'doctor_id' => in_array($source, ['igd', 'poli'], true) ? ($doctorId ?? $by?->id) : null, 'requested_by' => $by?->id,
            'reason' => trim($d['reason']), 'room_class' => $d['room_class'], 'payer_type' => $visit?->payer_type ?? ($d['payer_type'] ?? 'umum'),
            'planned_at' => $d['planned_at'] ?? null, 'status' => 'waiting']);
    }

    public static function classes(): array
    {
        return config('entities.rooms.fields.class.o') ?? [];
    }

    /** Terima: pilih kamar Siap. Kamar langsung Terisi; dua perawat memilih kamar sama → hanya yang pertama tersimpan (RI07). */
    public static function accept(RoomRequest $req, ?string $roomId, User $by): RoomRequest
    {
        if (! $roomId) self::fail(['room_id' => 'Pilih kamar.']);

        return DB::transaction(function () use ($req, $roomId, $by) {
            $req = RoomRequest::whereKey($req->id)->lockForUpdate()->firstOrFail();
            abort_unless($req->status === 'waiting', 409, 'Permintaan ini sudah diproses.');
            $room = Entity::for('rooms')->newQuery()->whereKey($roomId)->lockForUpdate()->firstOrFail();
            if ($room->status === 'occupied') {
                self::fail(['room_id' => "Kamar {$room->code} baru saja dipakai untuk pasien lain. Pilih kamar lain."]);
            }
            if (! $room->is_active || $room->status !== 'available') {
                self::fail(['room_id' => 'Kamar ini belum siap dipakai. Pilih kamar berstatus Siap.']);
            }
            $room->update(['status' => 'occupied']);
            $req->update(['status' => 'accepted', 'room_id' => $room->id, 'decided_by' => $by->id, 'decided_at' => now(),
                'invoice_id' => self::folioFor($req)->id]);

            return $req;
        });
    }

    /** Folio: pasien IGD memakai tagihan IGD (tagihan IGD masuk folio); jalur lain mendapat kunjungan rawat inap baru. */
    private static function folioFor(RoomRequest $req): Invoice
    {
        if ($req->source === 'igd' && $req->visit) {
            return BillingService::openForVisit($req->visit);
        }
        $outletId = $req->outlet_id;
        $visit = Visit::create(['outlet_id' => $outletId, 'patient_id' => $req->patient_id, 'visit_date' => today(), 'poli' => 'ranap',
            'queue_no' => CurrentOutlet::next("queue:$outletId:".today()->toDateString().':ranap'), 'doctor_id' => $req->doctor_id,
            'payer_type' => $req->payer_type, 'status' => 'registered', 'complaint' => $req->reason]);

        return BillingService::openForVisit($visit);
    }

    public static function reject(RoomRequest $req, ?string $reason, User $by): void
    {
        if (trim((string) $reason) === '') self::fail(['reject_reason' => 'Isi alasan penolakan.']);
        abort_unless($req->status === 'waiting', 409, 'Permintaan ini sudah diproses.');
        $req->update(['status' => 'rejected', 'reject_reason' => trim($reason), 'decided_by' => $by->id, 'decided_at' => now()]);
    }

    // ---- Deposit (7) ----

    public static function depositNominal(RoomRequest|Admission $x): float
    {
        return (float) (RoomClass::of($x->outlet_id, $x->room_class)?->deposit ?? 0);
    }

    public static function depositPaid(?string $invoiceId): float
    {
        return $invoiceId ? round((float) Payment::where('invoice_id', $invoiceId)->where('kind', 'deposit')->sum('amount'), 2) : 0.0;
    }

    public static function depositSettled(RoomRequest|Admission $x): bool
    {
        $nominal = self::depositNominal($x);

        return $nominal <= 0 || self::depositPaid($x->invoice_id) + 0.001 >= $nominal;
    }

    /** Pasien Umum dari IGD: deposit paling lambat 24 jam setelah check-in. */
    public static function depositOverdue(Admission $a): bool
    {
        return $a->source === 'igd' && in_array($a->status, ['admitted', 'discharge_ok'], true) && $a->checked_in_at
            && Visit::whereKey($a->visit_id)->value('payer_type') === 'umum' && $a->checked_in_at->lte(now()->subHours(24)) && ! self::depositSettled($a);
    }

    public static function payDeposit(Invoice $invoice, array $d, User $cashier): Payment
    {
        $shift = CashierService::requireShift($cashier);
        $amount = (float) preg_replace('/[^\d]/', '', (string) ($d['amount'] ?? ''));
        $methods = config('erp.cashier_methods');
        $errors = [];
        if (! isset($methods[$d['method'] ?? ''])) $errors['method'] = 'Pilih metode pembayaran.';
        if ($amount <= 0) $errors['amount'] = 'Isi nominal lebih dari Rp0.';
        if (($d['method'] ?? 'tunai') !== 'tunai' && trim((string) ($d['reference'] ?? '')) === '') $errors['reference'] = 'Isi nomor referensi.';
        if ($errors) self::fail($errors);

        return Payment::create(['invoice_id' => $invoice->id, 'method' => $d['method'], 'amount' => $amount, 'kind' => 'deposit', 'cashier_id' => $cashier->id,
            'paid_at' => now(), 'shift_id' => $shift->id, 'status' => 'accepted', 'payer_type' => 'pasien', 'payer_note' => 'Deposit rawat inap',
            'reference' => trim((string) ($d['reference'] ?? '')) ?: null, 'cash_received' => $amount, 'change_amount' => 0,
            'receipt_no' => 'DP-'.now()->format('ymd').'-'.str_pad((string) CurrentOutlet::next('dp:'.$invoice->outlet_id.':'.now()->format('ymd')), 4, '0', STR_PAD_LEFT)]);
    }

    // ---- Check-in ----

    public static function checkIn(RoomRequest $req, array $escorts, User $by): Admission
    {
        abort_unless($req->status === 'accepted', 409, 'Terima permintaan dan pilih kamar dulu.');
        if ($req->needsDepositBeforeCheckIn() && ! self::depositSettled($req)) {
            self::fail(['deposit' => 'Deposit belum dibayar. Arahkan pasien/keluarga ke kasir.']);
        }
        $escorts = array_values(array_filter(array_map(fn ($e) => array_map(fn ($v) => trim((string) $v), (array) $e), $escorts), fn ($e) => ($e['name'] ?? '') !== ''));
        $class = RoomClass::of($req->outlet_id, $req->room_class);
        $room = Entity::for('rooms')->newQuery()->findOrFail($req->room_id);
        $max = (int) (RoomClass::of($req->outlet_id, $room->class)?->max_escorts ?? $class?->max_escorts ?? 1);
        if (count($escorts) > $max) self::fail(['escorts' => "Jumlah penunggu maksimal untuk kelas ini {$max} orang."]);

        return DB::transaction(function () use ($req, $escorts, $room) {
            $invoice = Invoice::findOrFail($req->invoice_id);
            $doctorId = $req->doctor_id ?? self::dutyDoctor()?->id; // Reservasi/rujukan: dokter jaga saat check-in (RI04)
            $a = Admission::create(['outlet_id' => $req->outlet_id, 'patient_id' => $req->patient_id, 'visit_id' => $invoice->visit_id, 'invoice_id' => $invoice->id,
                'request_id' => $req->id, 'source' => $req->source, 'room_id' => $room->id, 'room_code' => $room->code, 'room_class' => $room->class,
                'rate' => $room->rate_per_night, 'check_in' => today(), 'checked_in_at' => now(), 'doctor_id' => $doctorId, 'status' => 'admitted',
                'room_history' => [['room_id' => $room->id, 'code' => $room->code, 'class' => $room->class, 'rate' => (float) $room->rate_per_night, 'from' => now()->toDateTimeString()]],
                'escorts' => $escorts, 'notes' => $req->reason]);
            $req->update(['status' => 'done', 'admission_id' => $a->id]);
            Visit::whereKey($invoice->visit_id)->update(['status' => 'in_exam', 'doctor_id' => DB::raw('coalesce(doctor_id, '.(int) $doctorId.')')]);
            ErCase::where('visit_id', $invoice->visit_id)->where('status', 'ranap')->get()->each(fn ($c) => $c->update(['status' => 'done_ranap', 'closed_at' => now()]));

            return $a;
        });
    }

    /** Dokter jaga hari ini: jadwal IGD dulu, lalu dokter mana pun yang terjadwal hari ini. */
    public static function dutyDoctor(): ?User
    {
        $s = Entity::for('doctor_schedules')->newQuery()->where('outlet_id', CurrentOutlet::id())->where('weekday', (string) today()->dayOfWeekIso)
            ->where('is_active', true)->whereNotNull('doctor_id')->orderByRaw("poli = 'igd' desc")->first();

        return $s ? User::find($s->doctor_id) : null;
    }

    // ---- Folio dan tarif kamar (10) ----

    /** Periode 24 jam sejak check-in; sisa > 2 jam = 1 malam; < 24 jam = 1 malam; tarif = kamar di akhir periode. */
    public static function periods(Admission $a, Carbon $end, bool $final): array
    {
        $start = $a->checked_in_at;
        $minutes = max(0, (int) $start->diffInMinutes($end));
        $full = intdiv($minutes, 1440);
        $n = $full + ($final && ($minutes - $full * 1440) > 120 ? 1 : 0);
        if ($final) $n = max(1, $n);
        $escorts = count($a->escorts ?? []);
        $out = [];
        for ($i = 1; $i <= $n; $i++) {
            $at = $i <= $full ? $start->copy()->addMinutes(1440 * $i) : $end->copy();
            $room = self::roomAt($a, $at);
            $fee = $escorts ? (float) (RoomClass::of($a->outlet_id, $room['class'])?->escort_fee ?? 0) : 0;
            $out[] = ['no' => $i, 'end' => $at, 'room' => $room, 'escort_fee' => $fee * $escorts, 'escorts' => $escorts];
        }

        return $out;
    }

    private static function roomAt(Admission $a, Carbon $at): array
    {
        $hist = collect($a->room_history ?? [])->filter(fn ($h) => Carbon::parse($h['from'])->lte($at));

        return $hist->last() ?? ($a->room_history[0] ?? ['code' => $a->room_code, 'class' => $a->room_class, 'rate' => (float) $a->rate]);
    }

    /** Tagihkan malam yang belum masuk folio. Selama dirawat: hanya periode 24 jam yang sudah lewat. */
    public static function billNights(Admission $a, ?Carbon $end = null, bool $final = false): int
    {
        if (! $a->checked_in_at) {
            return 0;
        }
        $end ??= $a->discharge_at ?? now();
        $periods = self::periods($a, $end, $final);
        $new = array_slice($periods, (int) $a->nights_billed);
        $invoice = Invoice::findOrFail($a->invoice_id);
        foreach ($new as $p) {
            BillingService::addItem($invoice, null, "Kamar {$p['room']['code']} (".(self::classes()[$p['room']['class']] ?? $p['room']['class']).") malam ke-{$p['no']}", 1, (float) $p['room']['rate'], 'kamar', $p['room']['code']);
            if ($p['escort_fee'] > 0) {
                BillingService::addItem($invoice, null, "Penunggu ({$p['escorts']} orang) malam ke-{$p['no']}", $p['escorts'], $p['escort_fee'] / $p['escorts'], 'layanan_tambahan', 'PENUNGGU');
            }
        }
        if ($new) {
            $a->update(['nights_billed' => count($periods)]);
        }

        return count($new);
    }

    /** Folio bertambah setiap 24 jam (dipanggil saat halaman dibuka & erp:accrue-rooms). */
    public static function accrue(Admission $a): int
    {
        return $a->status === 'admitted' && $a->checked_in_at ? self::billNights($a) : 0;
    }

    // ---- Pindah kamar (11) ----

    public static function transfer(Admission $a, ?string $roomId, ?string $reason, User $by): Admission
    {
        $errors = [];
        if (trim((string) $reason) === '') $errors['reason'] = 'Isi alasan pindah kamar.';
        if (! $roomId) $errors['room_id'] = 'Pilih kamar.';
        if ($errors) self::fail($errors);
        abort_unless($a->status === 'admitted', 409, 'Pasien tidak sedang dirawat.');

        return DB::transaction(function () use ($a, $roomId, $reason, $by) {
            self::billNights($a); // periode yang sudah lewat memakai kamar lama
            $room = Entity::for('rooms')->newQuery()->whereKey($roomId)->lockForUpdate()->firstOrFail();
            if ($room->status === 'occupied') self::fail(['room_id' => "Kamar {$room->code} baru saja dipakai untuk pasien lain. Pilih kamar lain."]);
            if (! $room->is_active || $room->status !== 'available') self::fail(['room_id' => 'Kamar ini belum siap dipakai. Pilih kamar berstatus Siap.']);
            Entity::for('rooms')->newQuery()->whereKey($a->room_id)->update(['status' => 'cleaning']);
            $room->update(['status' => 'occupied']);
            $hist = $a->room_history ?? [];
            $hist[] = ['room_id' => $room->id, 'code' => $room->code, 'class' => $room->class, 'rate' => (float) $room->rate_per_night, 'from' => now()->toDateTimeString(),
                'reason' => trim($reason), 'by' => $by->name];
            $a->update(['room_id' => $room->id, 'room_code' => $room->code, 'room_class' => $room->class, 'rate' => $room->rate_per_night, 'room_history' => $hist]);

            return $a->fresh();
        });
    }

    // ---- Catatan & instruksi (8.1, 8.2) ----

    public static function note(Admission $a, array $d, User $by): InpatientNote
    {
        abort_unless(in_array($a->status, ['admitted', 'discharge_ok'], true), 409, 'Pasien tidak sedang dirawat.');
        if ($by->role === 'doctor') {
            $soap = array_filter(array_map(fn ($x) => trim((string) $x), array_intersect_key((array) ($d['soap'] ?? []), array_flip(['s', 'o', 'a', 'p']))));
            if (! $soap && trim((string) ($d['body'] ?? '')) === '') self::fail(['soap' => 'Isi catatan SOAP atau instruksi.']);

            return InpatientNote::create(['admission_id' => $a->id, 'author_id' => $by->id, 'author_role' => 'doctor', 'kind' => ($d['kind'] ?? '') === 'instruction' ? 'instruction' : 'doctor',
                'soap' => $soap ?: null, 'body' => trim((string) ($d['body'] ?? '')) ?: null, 'corrects_id' => $d['corrects_id'] ?? null]);
        }
        $vitals = array_filter(array_map(fn ($x) => trim((string) $x), array_intersect_key((array) ($d['vitals'] ?? []), ErCase::VITALS)));
        if (! $vitals && trim((string) ($d['body'] ?? '')) === '') self::fail(['body' => 'Isi catatan atau tanda vital.']);

        return InpatientNote::create(['admission_id' => $a->id, 'author_id' => $by->id, 'author_role' => $by->role, 'kind' => 'nurse',
            'vitals' => $vitals ?: null, 'body' => trim((string) ($d['body'] ?? '')) ?: null, 'corrects_id' => $d['corrects_id'] ?? null]);
    }

    public static function orderMed(Admission $a, array $d, User $doctor): MedOrder
    {
        abort_unless($a->status === 'admitted', 409, 'Pasien tidak sedang dirawat.');
        $item = Entity::for('items')->newQuery()->find($d['item_id'] ?? null);
        if (! $item) self::fail(['item_id' => 'Pilih obat.']);
        $times = collect(preg_split('/[\s,;]+/', (string) ($d['times'] ?? '')))->map(fn ($t) => str_replace('.', ':', trim($t)))
            ->filter(fn ($t) => preg_match('/^([01]?\d|2[0-3]):[0-5]\d$/', $t))->map(fn ($t) => Carbon::createFromFormat('H:i', $t)->format('H:i'))->unique()->sort()->values()->all();
        if (trim((string) ($d['dose'] ?? '')) === '' || ! $times) self::fail(['dose' => 'Isi dosis dan jadwal pemberian.']);

        return MedOrder::create(['admission_id' => $a->id, 'item_id' => $item->id, 'drug_name' => $item->name, 'dose' => trim($d['dose']),
            'route' => trim((string) ($d['route'] ?? '')) ?: 'Oral', 'times' => $times, 'start_at' => ! empty($d['start_at']) ? Carbon::parse($d['start_at']) : now(),
            'stop_at' => ! empty($d['stop_at']) ? Carbon::parse($d['stop_at']) : null, 'doctor_id' => $doctor->id]);
    }

    public static function stopMed(MedOrder $o, User $doctor): void
    {
        abort_if($o->stop_at && $o->stop_at->lte(now()), 409, 'Instruksi sudah dihentikan.');
        $o->update(['stop_at' => now(), 'stopped_by' => $doctor->id]);
    }

    /** Jadwal Obat: semua jam pemberian instruksi aktif pada tanggal tertentu. Terlambat = lewat 30 menit belum dicatat. */
    public static function schedule(Collection $admissions, Carbon $date): Collection
    {
        $slots = collect();
        foreach ($admissions as $a) {
            foreach ($a->medOrders as $o) {
                $given = $o->administrations()->get()->keyBy(fn ($x) => $x->scheduled_at->format('Y-m-d H:i'));
                foreach ($o->times as $t) {
                    $at = Carbon::parse($date->toDateString().' '.$t);
                    if (! $o->activeAt($at) && ! isset($given[$at->format('Y-m-d H:i')])) {
                        continue;
                    }
                    $g = $given[$at->format('Y-m-d H:i')] ?? null;
                    $slots->push(['admission' => $a, 'order' => $o, 'at' => $at, 'given' => $g, 'late' => ! $g && now()->gt($at->copy()->addMinutes(30))]);
                }
            }
        }

        return $slots->sortBy(fn ($s) => [$s['at']->timestamp, $s['admission']->room_code])->values();
    }

    /** Catat Pemberian: hanya untuk instruksi aktif; stok ruangan berkurang; obat masuk folio saat diberikan (PT-3). */
    public static function give(Admission $a, ?string $itemId, ?string $scheduledAt, $qty, User $nurse): MedAdministration
    {
        abort_unless($a->status === 'admitted', 409, 'Pasien tidak sedang dirawat.');
        $at = $scheduledAt ? Carbon::parse($scheduledAt) : now();
        $order = $a->medOrders()->where('item_id', $itemId)->get()->first(fn (MedOrder $o) => $o->activeAt($at));
        if (! $order) self::fail(['item_id' => 'Obat ini tidak ada di instruksi dokter yang aktif.']);
        $qty = (float) ($qty ?: 1);
        if (StockService::balance($a->outlet_id, $order->item_id, self::WARD) + 0.0001 < $qty) {
            self::fail(['qty' => "Stok {$order->drug_name} di ruangan tidak cukup. Minta isi ulang dulu."]);
        }
        abort_if(MedAdministration::where('med_order_id', $order->id)->where('scheduled_at', $at)->exists(), 409, 'Jadwal ini sudah dicatat diberikan.');

        return DB::transaction(function () use ($a, $order, $at, $qty, $nurse) {
            $m = MedAdministration::create(['med_order_id' => $order->id, 'admission_id' => $a->id, 'scheduled_at' => $at, 'given_at' => now(), 'qty' => $qty, 'nurse_id' => $nurse->id]);
            StockService::issue($a->outlet_id, $order->item_id, $qty, 'ward_use', 'med_administration', $m->id, $order->drug_name, null, self::WARD);
            $item = Entity::for('items')->newQuery()->find($order->item_id);
            BillingService::addItem(Invoice::findOrFail($a->invoice_id), null, "Obat: ".trim($order->drug_name.(filled($order->dose) && ! str_contains(mb_strtolower((string) $order->drug_name), mb_strtolower(trim((string) $order->dose))) ? ' '.$order->dose : ''))." ({$at->format('d/m H.i')})", (int) ceil($qty), (float) ($item?->price_sell ?? 0), 'obat', $item?->code,
                ['performer_id' => $nurse->id, 'performer_name' => $nurse->name]);

            return $m;
        });
    }

    // ---- Stok ruangan (9) ----

    public static function requestRefill(string $itemId, $qty, User $by): WardStockRequest
    {
        $item = Entity::for('items')->newQuery()->find($itemId);
        if (! $item || (float) $qty <= 0) self::fail(['qty' => 'Pilih obat dan isi jumlah lebih dari 0.']);

        return WardStockRequest::create(['outlet_id' => CurrentOutlet::id(), 'item_id' => $item->id, 'item_name' => $item->name, 'qty' => (float) $qty, 'status' => 'requested', 'requested_by' => $by->id]);
    }

    /** Farmasi/gudang outlet mengirim (mutasi keluar dari gudang outlet). */
    public static function sendRefill(WardStockRequest $r, User $by): void
    {
        abort_unless($r->status === 'requested', 409, 'Permintaan sudah diproses.');
        DB::transaction(function () use ($r, $by) {
            StockService::issue($r->outlet_id, $r->item_id, (float) $r->qty, 'transfer_out', 'ward_stock_request', $r->id, 'Kirim ke stok ruangan rawat inap');
            $r->update(['status' => 'sent', 'sent_by' => $by->id]);
        });
    }

    /** Perawat menerima: stok ruangan bertambah. */
    public static function receiveRefill(WardStockRequest $r, User $by): void
    {
        abort_unless($r->status === 'sent', 409, 'Barang belum dikirim farmasi.');
        DB::transaction(function () use ($r, $by) {
            StockService::receive($r->outlet_id, $r->item_id, (float) $r->qty, null, null, 'transfer_in', 'ward_stock_request', $r->id, 'Terima dari farmasi', self::WARD);
            $r->update(['status' => 'received', 'received_by' => $by->id]);
        });
    }

    // ---- Tindakan, layanan tambahan, penunjang (8.3–8.5) ----

    /** Tindakan dokter/perawat: pelaksana = user login; fee pelaksana tercatat (C27). */
    public static function procedure(Admission $a, ?string $tariffId, $qty, User $by): void
    {
        abort_unless($a->status === 'admitted', 409, 'Pasien tidak sedang dirawat.');
        $t = Tariff::where('is_active', true)->find($tariffId);
        $allowed = $by->role === 'doctor' ? ['tindakan', 'keperawatan'] : ['keperawatan'];
        if (! $t || ! in_array($t->category, $allowed, true)) self::fail(['tariff_id' => 'Pilih tindakan.']);
        $qty = max(1, (int) $qty);
        $invoice = Invoice::findOrFail($a->invoice_id);
        BillingService::addItem($invoice, null, "Tindakan: {$t->name}", $qty, (float) $t->price, 'tindakan', $t->code, ['performer_id' => $by->id, 'performer_name' => $by->name]);
        self::fee($invoice, $by, $t, $qty);
    }

    private static function fee(Invoice $invoice, User $performer, Tariff $t, int $qty): void
    {
        $rules = Entity::for('doctor_fee_rules')->newQuery()->where('is_active', true)->whereIn('doctor_id', [(string) $performer->id, '*'])->get();
        $rule = $rules->sortByDesc(fn ($r) => ($r->doctor_id !== '*' ? 2 : 0) + ($r->tariff_code !== '*' ? 1 : 0))->first(fn ($r) => $r->tariff_code === '*' || $r->tariff_code === $t->code);
        $amount = $rule ? ($rule->fee_type === 'percent' ? $t->price * $qty * (float) $rule->value / 100 : (float) $rule->value * $qty)
            : ($performer->role !== 'doctor' ? $t->price * $qty * (float) config('erp.nurse_fee_percent', 10) / 100 : 0);
        Entity::for('doctor_fees')->newQuery()->create(['outlet_id' => $invoice->outlet_id, 'doctor_id' => (string) $performer->id, 'doctor_name' => $performer->name,
            'invoice_number' => $invoice->number, 'item_description' => "Tindakan: {$t->name}", 'amount' => round($amount, 2), 'status' => 'unpaid', 'is_active' => true]);
    }

    public static function extra(Admission $a, ?string $tariffId, $qty, User $by): void
    {
        abort_unless(in_array($a->status, ['admitted', 'discharge_ok'], true), 409, 'Pasien tidak sedang dirawat.');
        $t = Tariff::where('is_active', true)->where('category', 'layanan_tambahan')->find($tariffId);
        if (! $t) self::fail(['extra_tariff_id' => 'Pilih layanan tambahan.']);
        BillingService::addItem(Invoice::findOrFail($a->invoice_id), null, $t->name.' · '.now()->format('d/m H.i').' · '.$by->name, max(1, (int) $qty), (float) $t->price, 'layanan_tambahan', $t->code,
            ['performer_id' => $by->id, 'performer_name' => $by->name]);
    }

    /** Order penunjang langsung masuk folio dan langsung siap dikerjakan (8.4). */
    public static function orderSupport(Admission $a, array $lab, array $rad, User $doctor): void
    {
        abort_unless($a->status === 'admitted', 409, 'Pasien tidak sedang dirawat.');
        if (! $lab && ! $rad) self::fail(['orders' => 'Pilih pemeriksaan lab atau radiologi.']);
        $c = new Consultation(['orders' => ['lab' => $lab, 'rad' => $rad], 'doctor_id' => $doctor->id]);
        \App\Core\Lab\SupportOrders::place(Visit::findOrFail($a->visit_id), $c, Invoice::findOrFail($a->invoice_id));
    }

    // ---- Izin pulang, settlement, check-out (12) ----

    public static function discharge(Admission $a, array $d, User $doctor): void
    {
        abort_unless($a->status === 'admitted', 409, 'Pasien tidak sedang dirawat.');
        $type = $d['discharge_type'] ?? 'pulang';
        $in = array_map(fn ($x) => is_string($x) ? trim($x) : $x, (array) ($d['data'] ?? []));
        $required = [
            'pulang' => ['final_dx' => 'Isi diagnosa akhir sebelum memberi izin pulang.', 'condition' => 'Isi kondisi pasien saat pulang.'],
            'aps' => ['final_dx' => 'Isi diagnosa akhir sebelum memberi izin pulang.', 'reason' => 'Isi alasan pulang paksa.',
                'responsible' => 'Isi nama penanggung jawab yang menandatangani pernyataan.', 'signed' => 'Centang bahwa pernyataan menolak tindakan sudah ditandatangani.'],
            'meninggal' => ['final_dx' => 'Isi diagnosa akhir sebelum memberi izin pulang.', 'time_of_death' => 'Isi waktu meninggal.', 'cause' => 'Isi sebab meninggal.'],
        ][$type] ?? null;
        if (! $required) self::fail(['discharge_type' => 'Pilih jenis pulang.']);
        $errors = [];
        foreach ($required as $k => $msg) {
            if (($in[$k] ?? '') === '' || ($in[$k] ?? null) === null) $errors["data.$k"] = $msg;
        }
        if ($errors) self::fail($errors);
        DB::transaction(function () use ($a, $type, $in, $doctor) {
            $a->update(['status' => 'discharge_ok', 'discharge_at' => now(), 'discharge_type' => $type, 'discharged_by' => $doctor->id,
                'discharge_data' => array_intersect_key($in, array_flip(['final_dx', 'condition', 'home_meds', 'control', 'reason', 'responsible', 'signed', 'time_of_death', 'cause']))]);
            self::billNights($a->fresh(), $a->discharge_at, true); // tarif kamar berhenti di jam Izin Pulang
        });
    }

    /** Settlement: folio dikunci, deposit dikurangkan, kelebihan deposit dikembalikan (tunai/saldo, PT-5). */
    public static function settle(Admission $a, ?string $refundMethod, User $cashier): void
    {
        abort_unless($a->status === 'discharge_ok' && ! $a->settled_at, 409, 'Settlement setelah dokter memberi Izin Pulang.');
        $shift = CashierService::requireShift($cashier);
        DB::transaction(function () use ($a, $refundMethod, $cashier, $shift) {
            $invoice = Invoice::whereKey($a->invoice_id)->lockForUpdate()->firstOrFail();
            $deposit = self::depositPaid($invoice->id) + (float) Payment::where('invoice_id', $invoice->id)->where('kind', 'deposit_refund')->sum('amount');
            $applied = min($deposit, $invoice->remaining);
            if ($applied > 0) {
                Payment::create(['invoice_id' => $invoice->id, 'method' => 'deposit', 'amount' => $applied, 'kind' => 'payment', 'cashier_id' => $cashier->id, 'paid_at' => now(),
                    'shift_id' => $shift->id, 'status' => 'accepted', 'payer_type' => 'pasien', 'payer_note' => 'Potong deposit', 'cash_received' => $applied, 'change_amount' => 0,
                    'receipt_no' => 'KW-'.now()->format('ymd').'-'.str_pad((string) CurrentOutlet::next('kw:'.$invoice->outlet_id.':'.now()->format('ymd')), 4, '0', STR_PAD_LEFT)]);
            }
            $excess = round($deposit - $applied, 2);
            if ($excess > 0) {
                if (! in_array($refundMethod, ['tunai', 'saldo'], true)) self::fail(['refund_method' => 'Pilih pengembalian kelebihan deposit: Tunai atau Saldo.']);
                Payment::create(['invoice_id' => $invoice->id, 'method' => $refundMethod, 'amount' => -$excess, 'kind' => 'deposit_refund', 'cashier_id' => $cashier->id,
                    'paid_at' => now(), 'shift_id' => $shift->id, 'status' => 'accepted', 'payer_note' => 'Kelebihan deposit', 'reason' => 'Kelebihan deposit rawat inap']);
                if ($refundMethod === 'saldo') Patient::whereKey($a->patient_id)->increment('balance', $excess);
            }
            $invoice->update(['locked_at' => now()]);
            $a->update(['settled_at' => now()]);
            BillingService::recalc($invoice);
        });
    }

    /** Izin pulang → Siap check-out saat folio lunas atau Tertunda disetujui. */
    public static function markSettled(Invoice $invoice): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasColumn('admissions', 'settled_at') || ! ($invoice->status === 'paid' || $invoice->deferred_at)) {
            return;
        }
        Admission::where('invoice_id', $invoice->id)->where('status', 'discharge_ok')->whereNotNull('settled_at')->get()
            ->each(fn (Admission $a) => $a->update(['status' => 'ready_checkout']));
    }

    public static function checkOut(Admission $a, User $by): void
    {
        if ($a->status !== 'ready_checkout') self::fail(['checkout' => 'Folio belum lunas. Selesaikan pembayaran di kasir dulu.']);
        DB::transaction(function () use ($a) {
            $a->update(['status' => 'done', 'checked_out_at' => now(), 'check_out' => today()]);
            Entity::for('rooms')->newQuery()->whereKey($a->room_id)->update(['status' => 'cleaning']);
            Visit::whereKey($a->visit_id)->update(['status' => 'done']);
        });
    }

    // ---- Housekeeping (13) ----

    public static function roomStatus(string $roomId, string $action, ?string $note, User $by): void
    {
        $room = Entity::for('rooms')->newQuery()->findOrFail($roomId);
        [$from, $to] = ['cleaned' => [['cleaning'], 'available'], 'maintenance' => [['available', 'cleaning'], 'maintenance'], 'maintenance_done' => [['maintenance'], 'cleaning']][$action]
            ?? abort(404);
        abort_unless(in_array($room->status, $from, true), 409, 'Status kamar '.$room->code.' tidak bisa diubah dari status sekarang.');
        if ($action === 'maintenance' && trim((string) $note) === '') self::fail(['note' => 'Isi kerusakan yang perlu diperbaiki.']);
        DB::transaction(function () use ($room, $to, $action, $note, $by) {
            $room->update(['status' => $to]);
            if ($action === 'maintenance') { // permintaan perbaikan ke GA (C45)
                Entity::for('maintenance_requests')->newQuery()->create(['outlet_id' => CurrentOutlet::id(), 'title' => "Perbaikan kamar {$room->code}", 'location' => $room->name,
                    'priority' => 'sedang', 'status' => 'baru', 'description' => trim($note).' (dilaporkan '.$by->name.')', 'is_active' => true]);
            }
        });
    }
}

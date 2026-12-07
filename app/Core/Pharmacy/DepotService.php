<?php

namespace App\Core\Pharmacy;

use App\Core\Inventory\StockService;
use App\Core\Outlet\CurrentOutlet;
use App\Models\Entity;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Stok depo farmasi, permintaan & penerimaan dari gudang pusat (K20, K21). */
class DepotService
{
    public const REQ_STATUS = ['draft' => 'Draf', 'sent' => 'Dikirim', 'received' => 'Diterima', 'received_diff' => 'Diterima dengan selisih'];

    public const EXPIRY_WARN_DAYS = 90; // PT-7 [asumsi]

    /** PT-6 [asumsi]: stok minimum dari master obat; jumlah usulan = 2 × minimum − stok sekarang. */
    public static function suggest(float $balance, float $min): float
    {
        return max(1, ceil(2 * $min - $balance));
    }

    /** F10: obat ≤ stok minimum masuk draf permintaan (satu draf terbuka per outlet). */
    public static function ensureDraft(?string $outletId = null): ?object
    {
        $outletId ??= CurrentOutlet::id();
        if (! $outletId || ! \Illuminate\Support\Facades\Schema::hasTable('pharmacy_requests')) {
            return null;
        }
        $low = Entity::for('items')->newQuery()->where('is_active', true)->where('min_stock', '>', 0)->get()
            ->map(fn ($i) => ['item' => $i, 'balance' => StockService::available($outletId, $i->id)])->filter(fn ($r) => $r['balance'] <= (float) $r['item']->min_stock);
        if ($low->isEmpty()) {
            return null;
        }
        $pending = DB::table('pharmacy_requests')->where('outlet_id', $outletId)->where('status', 'sent')->get()
            ->flatMap(fn ($r) => collect(json_decode($r->lines, true))->pluck('item_id'))->all();
        $draft = \App\Models\PharmacyRequest::firstOrNew(['outlet_id' => $outletId, 'status' => 'draft']);
        $lines = collect($draft->lines ?? [])->keyBy('item_id');
        foreach ($low as $r) {
            $id = $r['item']->id;
            if ($lines->has($id) || in_array($id, $pending, true)) {
                continue;
            }
            $sug = self::suggest($r['balance'], (float) $r['item']->min_stock);
            $lines[$id] = ['item_id' => $id, 'name' => $r['item']->name, 'balance' => $r['balance'], 'min' => (float) $r['item']->min_stock, 'suggested' => $sug, 'qty' => $sug];
        }
        if (! $draft->exists && $lines->isEmpty()) {
            return null;
        }
        $draft->fill(['lines' => $lines->values()->all(), 'number' => $draft->number ?? 'PB-'.now()->format('ymd').'-'.str_pad((string) CurrentOutlet::next('pb:'.$outletId), 4, '0', STR_PAD_LEFT)])->save();

        return $draft;
    }

    /** F11 Kirim Permintaan: jumlah boleh diubah; tercatat juga sebagai permintaan ke gudang pusat (sinkron ke cloud). */
    public static function send(\App\Models\PharmacyRequest $r, array $qty, User $by): void
    {
        abort_unless($r->status === 'draft', 409, 'Permintaan sudah dikirim.');
        $lines = collect($r->lines)->map(fn ($l) => array_merge($l, ['qty' => (float) ($qty[$l['item_id']] ?? $l['qty'])]))->filter(fn ($l) => $l['qty'] > 0)->values()->all();
        if (! $lines) {
            throw ValidationException::withMessages(['qty' => 'Isi jumlah diminta minimal untuk satu obat.']);
        }
        DB::transaction(function () use ($r, $lines, $by) {
            foreach ($lines as $l) {
                Entity::for('stock_requests')->newQuery()->create(['outlet_id' => $r->outlet_id, 'item_id' => $l['item_id'], 'qty' => $l['qty'], 'status' => 'requested', 'notes' => $r->number, 'is_active' => true]);
            }
            $r->update(['lines' => $lines, 'status' => 'sent', 'sent_by' => $by->id, 'sent_at' => now()]);
        });
    }

    /** Offline: permintaan terkirim lokal tapi belum sampai cloud → "Dikirim (menunggu koneksi)". */
    public static function awaitingConnection(\App\Models\PharmacyRequest $r): bool
    {
        return $r->status === 'sent' && DB::table('sync_outbox')->where('entity', 'pharmacy_requests')->where('entity_id', $r->id)->where('status', 'pending')->exists();
    }

    /** F12 Terima: stok bertambah sesuai fisik per batch; selisih dicatat untuk pusat. */
    public static function receive(?\App\Models\PharmacyRequest $r, array $rows, User $by): string
    {
        $outletId = CurrentOutlet::id();
        $dists = Entity::for('distributions')->newQuery()->where('outlet_id', $outletId)->where('status', 'sent')->whereIn('id', array_keys($rows))->get();
        abort_if($dists->isEmpty(), 422, 'Pilih kiriman yang diterima.');
        $e = [];
        foreach ($dists as $d) {
            $row = $rows[$d->id] ?? [];
            $fisik = $row['received'] ?? null;
            if ($fisik === null || $fisik === '' || ! is_numeric($fisik) || $fisik < 0) {
                $e["rows.{$d->id}.received"] = 'Isi jumlah fisik yang diterima untuk setiap batch.';
                continue;
            }
            $diff = (float) $d->qty - (float) $fisik;
            if (abs($diff) > 0.0001 && blank($row['note'] ?? null)) {
                $e["rows.{$d->id}.note"] = 'Ada selisih '.rtrim(rtrim(number_format(abs($diff), 2, '.', ''), '0'), '.').'. Isi keterangan selisih.';
            }
        }
        if ($e) throw ValidationException::withMessages($e);
        $anyDiff = false;
        DB::transaction(function () use ($dists, $rows, $r, $by, $outletId, &$anyDiff) {
            foreach ($dists as $d) {
                $fisik = (float) $rows[$d->id]['received'];
                $diff = abs((float) $d->qty - $fisik) > 0.0001;
                $anyDiff = $anyDiff || $diff;
                if ($fisik > 0) {
                    StockService::receive($outletId, $d->item_id, $fisik, $d->batch_no, $d->expiry, 'distribution_in', 'distribution', $d->dist_no);
                }
                \App\Core\Inventory\WarehouseService::onDistributionReceived($d);
                \App\Models\GoodsReceipt::create(['outlet_id' => $outletId, 'request_id' => $r?->id, 'dist_id' => $d->id, 'dist_no' => $d->dist_no, 'item_id' => $d->item_id,
                    'batch_no' => $d->batch_no, 'expiry' => $d->expiry, 'shipped' => $d->qty, 'received' => $fisik, 'note' => $diff ? trim($rows[$d->id]['note']) : null, 'received_by' => $by->id]);
                $d->update(['status' => $diff ? 'received_diff' : 'received', 'received_qty' => $fisik, 'damaged_qty' => 0, 'diff_note' => $diff ? trim($rows[$d->id]['note']) : null, 'notes' => trim(($d->notes ? $d->notes.' · ' : '').($diff ? "Diterima {$fisik} dari {$d->qty}: ".trim($rows[$d->id]['note']) : 'Diterima sesuai'))]);
            }
            $r?->update(['status' => $anyDiff ? 'received_diff' : 'received', 'received_by' => $by->id, 'received_at' => now()]);
        });

        return $anyDiff ? 'received_diff' : 'received';
    }

    /** F13 Isi Stok Ruangan: mutasi depo → stok ruangan rawat inap. */
    public static function fillWard(string $itemId, $qty, User $by): void
    {
        $qty = (float) $qty;
        $item = Entity::for('items')->newQuery()->find($itemId);
        if (! $item || $qty <= 0) throw ValidationException::withMessages(['qty' => 'Pilih obat dan isi jumlah lebih dari 0.']);
        $outletId = CurrentOutlet::id();
        $stock = StockService::available($outletId, $itemId);
        if ($stock + 0.0001 < $qty) throw ValidationException::withMessages(['qty' => "Stok {$item->name} di depo tinggal {$stock}."]);
        DB::transaction(function () use ($outletId, $item, $qty) {
            foreach (StockService::issue($outletId, $item->id, $qty, 'transfer_out', 'ward_fill', null, 'Isi stok ruangan rawat inap') as $b) {
                StockService::receive($outletId, $item->id, $b['qty'], $b['batch_no'], $b['expiry'], 'transfer_in', 'ward_fill', null, 'Dari depo farmasi', \App\Core\Inpatient\InpatientService::WARD);
            }
        });
    }
}

<?php

namespace App\Core\Inventory;

use App\Models\StockMovement;
use Illuminate\Support\Facades\DB;

/** Satu-satunya pintu perubahan stok. outletId null = Gudang Pusat. FEFO (kedaluwarsa terdekat keluar lebih dulu). */
class StockService
{
    private static ?bool $hasLocation = null;

    public static function balance(?string $outletId, string $itemId, ?string $location = null): float
    {
        return round((float) self::scope($outletId, $location)->where('item_id', $itemId)->sum('qty'), 2);
    }

    /** Stok yang boleh keluar: batch kedaluwarsa tidak dihitung (Spec Farmasi Klinik 12). */
    public static function available(?string $outletId, string $itemId, ?string $location = null): float
    {
        $today = now()->toDateString();

        return round(array_sum(array_map(fn ($b) => $b['qty'], array_filter(self::batches($outletId, $itemId, $location), fn ($b) => ! $b['expiry'] || substr((string) $b['expiry'], 0, 10) >= $today))), 2);
    }

    /** Saldo per batch yang masih > 0, kedaluwarsa terdekat dulu. */
    public static function batches(?string $outletId, string $itemId, ?string $location = null): array
    {
        $rows = self::scope($outletId, $location)->where('item_id', $itemId)
            ->selectRaw('batch_no, expiry, sum(qty) as qty')->groupBy('batch_no', 'expiry')->get();

        return $rows->filter(fn ($r) => (float) $r->qty > 0.0001)
            ->sortBy(fn ($r) => $r->expiry ?? '9999-12-31')->map(fn ($r) => ['batch_no' => $r->batch_no, 'expiry' => $r->expiry, 'qty' => round((float) $r->qty, 2)])->values()->all();
    }

    public static function receive(?string $outletId, string $itemId, float $qty, ?string $batch, ?string $expiry, string $type, ?string $refType = null, ?string $refId = null, ?string $note = null, ?string $location = null): StockMovement
    {
        abort_unless($qty > 0, 422, 'Jumlah harus lebih dari 0.');

        return StockMovement::create(['outlet_id' => $outletId, 'item_id' => $itemId, 'batch_no' => $batch, 'expiry' => $expiry, 'qty' => $qty, 'type' => $type, 'ref_type' => $refType, 'ref_id' => $refId, 'note' => $note, 'user_id' => auth()->id(), 'location' => $location]);
    }

    /**
     * Keluarkan stok FEFO. Mengembalikan daftar [batch_no, expiry, qty] yang diambil.
     * $onlyBatch membatasi ke satu batch (mis. retur batch tertentu).
     */
    public static function issue(?string $outletId, string $itemId, float $qty, string $type, ?string $refType = null, ?string $refId = null, ?string $note = null, ?string $onlyBatch = null, ?string $location = null): array
    {
        abort_unless($qty > 0, 422, 'Jumlah harus lebih dari 0.');

        return DB::transaction(function () use ($outletId, $itemId, $qty, $type, $refType, $refId, $note, $onlyBatch, $location) {
            $batches = self::batches($outletId, $itemId, $location);
            if ($onlyBatch !== null) {
                $batches = array_values(array_filter($batches, fn ($b) => $b['batch_no'] === $onlyBatch)); // retur/opname batch tertentu boleh walau kedaluwarsa
            } else {
                $today = now()->toDateString();
                $batches = array_values(array_filter($batches, fn ($b) => ! $b['expiry'] || substr((string) $b['expiry'], 0, 10) >= $today)); // batch kedaluwarsa tidak bisa keluar
            }
            $available = array_sum(array_column($batches, 'qty'));
            abort_if($available + 0.0001 < $qty, 422, 'Stok tidak cukup (tersedia '.$available.', diminta '.$qty.').');

            $left = $qty;
            $taken = [];
            foreach ($batches as $b) {
                if ($left <= 0.0001) {
                    break;
                }
                $take = min($left, $b['qty']);
                StockMovement::create(['outlet_id' => $outletId, 'item_id' => $itemId, 'batch_no' => $b['batch_no'], 'expiry' => $b['expiry'], 'qty' => -$take, 'type' => $type, 'ref_type' => $refType, 'ref_id' => $refId, 'note' => $note, 'user_id' => auth()->id(), 'location' => $location]);
                $taken[] = ['batch_no' => $b['batch_no'], 'expiry' => $b['expiry'], 'qty' => $take];
                $left -= $take;
            }

            return $taken;
        });
    }

    private static function scope(?string $outletId, ?string $location = null)
    {
        // query builder polos (tanpa cast) agar tanggal kedaluwarsa tetap string Y-m-d
        // location null = gudang outlet; 'ward' = stok ruangan rawat inap (gudang tersendiri, Spec Rawat Inap 9).
        self::$hasLocation ??= \Illuminate\Support\Facades\Schema::hasColumn('stock_movements', 'location');
        $q = DB::table('stock_movements')->when(self::$hasLocation,
            fn ($w) => $location === null ? $w->whereNull('location') : $w->where('location', $location));

        return $outletId === null ? $q->whereNull('outlet_id') : $q->where('outlet_id', $outletId);
    }
}

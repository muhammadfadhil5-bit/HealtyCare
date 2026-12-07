<?php

namespace App\Core\Billing;

use App\Models\Entity;
use App\Models\Invoice;
use Illuminate\Support\Str;

class CoverageService
{
    /** Hitung cover untuk tagihan. Hanya bila kunjungan bukan "umum" dan pasien punya penjamin aktif. */
    public static function compute(Invoice $invoice): array
    {
        $none = ['payers' => [], 'covered' => 0.0, 'patient_due' => (float) $invoice->total];
        $invoice->loadMissing('visit.patient.payers', 'items');
        $payers = self::payersFor($invoice->visit);
        if (! $payers) {
            return $none;
        }
        $items = $invoice->items->map(fn ($i) => ['description' => $i->description, 'amount' => (float) $i->amount, 'scope' => $i->scope, 'code' => $i->code])->all();

        return CoverageCalculator::compute($items, $payers, self::rules());
    }

    /** Apakah satu item (mis. pemeriksaan lab) ditanggung penuh penjamin kunjungan ini (C40)? */
    public static function fullyCovered(\App\Models\Visit $visit, string $scope, ?string $code, float $amount): bool
    {
        $payers = self::payersFor($visit);
        if (! $payers || $amount <= 0) {
            return $payers !== [] && $amount <= 0;
        }
        $r = CoverageCalculator::compute([['description' => $code, 'amount' => $amount, 'scope' => $scope, 'code' => $code]], $payers, self::rules());

        return $r['covered'] >= $amount - 0.001;
    }

    /** Nama penjamin utama kunjungan, untuk teks "Tidak ditanggung …". */
    public static function payerLabel(\App\Models\Visit $visit): string
    {
        return config("erp.payers.{$visit->payer_type}", $visit->payer_type);
    }

    public static function payersFor(\App\Models\Visit $visit): array
    {
        $visit->loadMissing('patient.payers');
        if ($visit->payer_type === 'umum') {
            return [];
        }
        $insurers = Entity::for('insurers')->newQuery()->where('is_active', true)->get();
        $payers = [];
        foreach ($visit->patient->payers->where('is_active', true) as $p) {
            $ins = $insurers->first(fn ($i) => $p->provider_name && Str::lower($i->name) === Str::lower($p->provider_name))
                ?? $insurers->first(fn ($i) => ! $p->provider_name && $i->type === $p->type);
            if ($ins) {
                $payers[] = ['id' => $p->id, 'label' => trim(config("erp.payers.{$p->type}").' '.$p->provider_name).' ('.$p->policy_no.')', 'insurer_id' => $ins->id];
            }
        }
        return $payers;
    }

    private static function rules(): array
    {
        return Entity::for('coverage_rules')->newQuery()->where('is_active', true)->get()
            ->map(fn ($r) => ['insurer_id' => $r->insurer_id, 'scope' => $r->scope, 'item_code' => $r->item_code, 'cover_percent' => $r->cover_percent, 'limit_amount' => $r->limit_amount])->all();
    }
}

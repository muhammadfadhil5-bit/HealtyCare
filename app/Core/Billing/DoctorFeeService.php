<?php

namespace App\Core\Billing;

use App\Models\Entity;
use App\Models\Invoice;
use App\Models\Tariff;
use App\Models\User;

/** Fee dokter otomatis dari item tindakan saat tagihan lunas. Aturan dari cloud (doctor_fee_rules). */
class DoctorFeeService
{
    public static function generate(Invoice $invoice): int
    {
        $invoice->loadMissing('items', 'visit');
        $doctorId = $invoice->visit->doctor_id;
        if (! $doctorId || Entity::for('doctor_fees')->newQuery()->where('invoice_number', $invoice->number)->exists()) {
            return 0;
        }
        $doctor = User::find($doctorId);
        $rules = Entity::for('doctor_fee_rules')->newQuery()->where('is_active', true)->whereIn('doctor_id', [(string) $doctorId, '*'])->get();
        $n = 0;

        foreach ($invoice->items as $item) {
            $code = $item->tariff_id ? Tariff::find($item->tariff_id)?->code : null;
            if (! $code) {
                continue;
            }
            // aturan paling spesifik menang: dokter+tarif, tarif, dokter, umum
            $rule = $rules->sortByDesc(fn ($r) => ($r->doctor_id !== '*' ? 2 : 0) + ($r->tariff_code !== '*' ? 1 : 0))
                ->first(fn ($r) => $r->tariff_code === '*' || $r->tariff_code === $code);
            if (! $rule) {
                continue;
            }
            $amount = $rule->fee_type === 'percent' ? $item->amount * (float) $rule->value / 100 : (float) $rule->value * $item->qty;
            Entity::for('doctor_fees')->newQuery()->create([
                'outlet_id' => $invoice->outlet_id, 'doctor_id' => (string) $doctorId, 'doctor_name' => $doctor?->name, 'invoice_number' => $invoice->number,
                'item_description' => $item->description, 'amount' => round($amount, 2), 'status' => 'unpaid', 'is_active' => true,
            ]);
            $n++;
        }

        return $n;
    }
}

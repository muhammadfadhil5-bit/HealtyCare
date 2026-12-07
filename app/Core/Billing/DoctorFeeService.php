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
        // Spec HR C27: skema berlaku sesuai masa berlaku dan penjamin (kosong = semua penjamin).
        $today = now()->toDateString();
        $insurer = (string) ($invoice->insurer_id ?? '');
        $rules = Entity::for('doctor_fee_rules')->newQuery()->where('is_active', true)->whereIn('doctor_id', [(string) $doctorId, '*'])->get()
            ->filter(fn ($r) => (! $r->valid_from || (string) $r->valid_from <= $today) && (! $r->valid_to || (string) $r->valid_to >= $today)
                && (! $r->insurer_id || $r->insurer_id === '*' || $r->insurer_id === $insurer));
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

    /**
     * Spec HR K8 / §4.7: tagihan di-void → fee yang belum dibayar menjadi Batal; fee yang sudah dibayar dikoreksi dengan fee bernilai minus.
     */
    public static function cancelForInvoice(Invoice $invoice): int
    {
        $n = 0;
        foreach (Entity::for('doctor_fees')->newQuery()->where('invoice_number', $invoice->number)->where('amount', '>', 0)->get() as $fee) {
            if ($fee->status === 'unpaid') {
                $fee->update(['status' => 'batal', 'payslip_id' => null]);
                $n++;
            } elseif ($fee->status === 'paid' && ! Entity::for('doctor_fees')->newQuery()->where('invoice_number', $invoice->number)->where('item_description', 'Koreksi void: '.$fee->item_description)->where('doctor_id', $fee->doctor_id)->exists()) {
                Entity::for('doctor_fees')->newQuery()->create(['outlet_id' => $fee->outlet_id, 'doctor_id' => $fee->doctor_id, 'doctor_name' => $fee->doctor_name, 'invoice_number' => $fee->invoice_number,
                    'item_description' => 'Koreksi void: '.$fee->item_description, 'amount' => -1 * (float) $fee->amount, 'status' => 'unpaid', 'is_active' => true]);
                $n++;
            }
        }

        return $n;
    }
}

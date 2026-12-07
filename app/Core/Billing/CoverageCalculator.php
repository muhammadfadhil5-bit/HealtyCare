<?php

namespace App\Core\Billing;

/**
 * Menghitung tanggungan penjamin per item (fungsi murni, mudah diuji).
 *  $items : [{description, amount, scope, code}]
 *  $payers: [{id, label, insurer_id}] urut prioritas
 *  $rules : [{insurer_id, scope, item_code, cover_percent, limit_amount}]
 * Penjamin 1 menanggung dulu; sisanya ditawarkan ke penjamin 2, dst. Plafon dihitung kumulatif per aturan per tagihan.
 */
class CoverageCalculator
{
    public static function compute(array $items, array $payers, array $rules): array
    {
        $remaining = [];
        foreach ($items as $i => $it) {
            $remaining[$i] = round((float) $it['amount'], 2);
        }
        $used = [];
        $out = [];
        $totalCovered = 0.0;

        foreach ($payers as $payer) {
            $covered = 0.0;
            $lines = [];
            foreach ($items as $i => $it) {
                if ($remaining[$i] <= 0) {
                    continue;
                }
                $ruleKey = self::pickRule($rules, $payer['insurer_id'] ?? null, $it);
                if ($ruleKey === null) {
                    continue;
                }
                $r = $rules[$ruleKey];
                $amount = round($remaining[$i] * (float) $r['cover_percent'] / 100, 2);
                $limit = (float) ($r['limit_amount'] ?? 0);
                if ($limit > 0) {
                    $amount = min($amount, max(0, round($limit - ($used[$ruleKey] ?? 0), 2)));
                }
                if ($amount <= 0) {
                    continue;
                }
                $used[$ruleKey] = ($used[$ruleKey] ?? 0) + $amount;
                $remaining[$i] = round($remaining[$i] - $amount, 2);
                $covered += $amount;
                $lines[] = ['description' => $it['description'], 'amount' => $amount, 'percent' => (float) $r['cover_percent']];
            }
            if ($covered > 0) {
                $out[] = ['payer_id' => $payer['id'], 'insurer_id' => $payer['insurer_id'] ?? null, 'label' => $payer['label'], 'amount' => round($covered, 2), 'lines' => $lines];
                $totalCovered += $covered;
            }
        }

        $total = round(array_sum(array_column($items, 'amount')), 2);

        return ['payers' => $out, 'covered' => round($totalCovered, 2), 'patient_due' => round($total - $totalCovered, 2)];
    }

    /** Aturan paling spesifik: kode item sama > '*', lingkup sama. */
    private static function pickRule(array $rules, $insurerId, array $item): ?int
    {
        $best = null;
        $bestScore = -1;
        foreach ($rules as $k => $r) {
            if ((string) $r['insurer_id'] !== (string) $insurerId || $r['scope'] !== $item['scope']) {
                continue;
            }
            $code = $r['item_code'] ?? '*';
            if ($code !== '*' && $code !== ($item['code'] ?? null)) {
                continue;
            }
            $score = $code === '*' ? 1 : 2;
            if ($score > $bestScore) {
                $best = $k;
                $bestScore = $score;
            }
        }

        return $best;
    }
}

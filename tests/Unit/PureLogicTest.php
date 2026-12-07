<?php

namespace Tests\Unit;

use App\Core\Billing\CoverageCalculator;
use App\Core\Hr\Pph21;
use App\Core\Security\Totp;
use App\Modules\Satusehat\Services\EncounterBundleBuilder;
use PHPUnit\Framework\TestCase;

class PureLogicTest extends TestCase
{
    public function test_coverage_calculator_two_payers_with_limit(): void
    {
        $items = [['description' => 'Konsul', 'amount' => 100000, 'scope' => 'layanan', 'code' => 'K'], ['description' => 'Nebul', 'amount' => 60000, 'scope' => 'tindakan', 'code' => 'N'], ['description' => 'Obat', 'amount' => 40000, 'scope' => 'obat', 'code' => 'A']];
        $payers = [['id' => 'p1', 'label' => 'BPJS', 'insurer_id' => 'i1'], ['id' => 'p2', 'label' => 'X', 'insurer_id' => 'i2']];
        $rules = [
            ['insurer_id' => 'i1', 'scope' => 'layanan', 'item_code' => '*', 'cover_percent' => 100, 'limit_amount' => 0],
            ['insurer_id' => 'i1', 'scope' => 'tindakan', 'item_code' => '*', 'cover_percent' => 50, 'limit_amount' => 0],
            ['insurer_id' => 'i1', 'scope' => 'tindakan', 'item_code' => 'N', 'cover_percent' => 70, 'limit_amount' => 30000],
            ['insurer_id' => 'i2', 'scope' => 'tindakan', 'item_code' => '*', 'cover_percent' => 100, 'limit_amount' => 0],
            ['insurer_id' => 'i2', 'scope' => 'obat', 'item_code' => '*', 'cover_percent' => 80, 'limit_amount' => 0],
        ];
        $r = CoverageCalculator::compute($items, $payers, $rules);
        $this->assertEquals(130000, $r['payers'][0]['amount']);
        $this->assertEquals(62000, $r['payers'][1]['amount']);
        $this->assertEquals(8000, $r['patient_due']);
    }

    public function test_pph21(): void
    {
        $this->assertEquals(250000, Pph21::monthly(10_000_000, 'TK0'));
        $this->assertEquals(0, Pph21::monthly(4_000_000, 'TK0'));
        $this->assertEquals(3479166.67, Pph21::monthly(30_000_000, 'K1'));
    }

    public function test_totp_rfc6238_vectors(): void
    {
        $s = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
        $this->assertSame('94287082', Totp::code($s, 59, 8));
        $this->assertSame('07081804', Totp::code($s, 1111111109, 8));
        $this->assertTrue(Totp::verify($s, Totp::code($s, 1000), 1000));
        $this->assertFalse(Totp::verify($s, '000000', 1000));
    }

    public function test_vital_observations_mapping(): void
    {
        $o = EncounterBundleBuilder::vitalObservations(['td' => '120/80', 'nadi' => '88', 'suhu' => '36,8', 'bb' => 'abc']);
        $codes = array_column($o, 'loinc');
        $this->assertSame(['8480-6', '8462-7', '8867-4', '8310-5'], $codes);
        $this->assertSame(36.8, $o[3]['value']);
    }
}

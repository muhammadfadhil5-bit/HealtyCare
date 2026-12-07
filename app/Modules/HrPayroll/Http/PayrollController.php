<?php

namespace App\Modules\HrPayroll\Http;

use App\Core\Entities\EntityRegistry;
use App\Core\Hr\PayrollService;
use App\Models\Entity;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class PayrollController extends Controller
{
    /** Halaman depan modul: kartu ke penggajian, persetujuan cuti, dan data SDM. */
    public function home()
    {
        $cards = [
            ['Penggajian', Entity::for('payslips')->newQuery()->count().' slip gaji · hitung gaji per periode', route('payroll.index')],
            ['Persetujuan cuti', Entity::for('leaves')->newQuery()->where('status', 'diajukan')->count().' pengajuan menunggu', route('payroll.leaves')],
        ];
        foreach (EntityRegistry::forModule('HrPayroll') as $k => $e) {
            if ($k !== 'payslips' && in_array($e['mode'] ?? 'both', ['both', config('erp.mode')], true)) {
                $cards[] = [$e['label'], \Illuminate\Support\Facades\DB::table('e_'.$k)->count().' data · '.count($e['fields']).' kolom', route('entity.index', $k)];
            }
        }

        return view('hrpayroll::home', ['cards' => $cards]);
    }

    public function index()
    {
        return view('hrpayroll::index', [
            'slips' => Entity::for('payslips')->newQuery()->latest()->limit(100)->get(),
            'names' => Entity::for('employees')->newQuery()->pluck('name', 'id'),
            'entities' => EntityRegistry::forModule('HrPayroll'),
        ]);
    }

    public function run(Request $request)
    {
        $n = PayrollService::run($request->validate(['period' => 'required|string'])['period']);

        return back()->with('status', "$n slip gaji dibuat.");
    }

    public function slip(string $id)
    {
        $slip = Entity::for('payslips')->newQuery()->findOrFail($id);

        return view('hrpayroll::slip', ['slip' => $slip, 'emp' => Entity::for('employees')->newQuery()->find($slip->employee_id)]);
    }

    /** Isi komponen umum (BPJS & PPh 21) bila belum ada. Persentase mengikuti ketentuan umum; sesuaikan di Komponen Gaji. */
    public function seedDefaults()
    {
        $defs = [
            ['BPJS Ketenagakerjaan JHT (karyawan 2%)', 'deduction', 'percent_base', 2], ['BPJS Ketenagakerjaan JP (karyawan 1%)', 'deduction', 'percent_base', 1],
            ['BPJS Kesehatan (karyawan 1%)', 'deduction', 'percent_base', 1], ['PPh 21 (perkiraan)', 'deduction', 'pph21', 0],
        ];
        $n = 0;
        foreach ($defs as [$name, $kind, $calc, $v]) {
            if (! Entity::for('payroll_components')->newQuery()->where('name', $name)->exists()) {
                Entity::for('payroll_components')->newQuery()->create(['name' => $name, 'kind' => $kind, 'calc' => $calc, 'value' => $v, 'is_active' => true]);
                $n++;
            }
        }

        return back()->with('status', "$n komponen standar ditambahkan.");
    }
}

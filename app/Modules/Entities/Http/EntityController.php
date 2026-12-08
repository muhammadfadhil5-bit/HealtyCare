<?php

namespace App\Modules\Entities\Http;

use App\Core\Entities\EntityRegistry;
use App\Core\Outlet\CurrentOutlet;
use App\Core\Outlet\ModuleResolver;
use App\Core\Support\PageSize;
use App\Models\Entity;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EntityController extends Controller
{
    private function spec(string $entity, bool $write = false): array
    {
        $spec = EntityRegistry::spec($entity);
        $resolver = app(ModuleResolver::class);
        abort_unless($resolver->isEnabled($spec['module']), 404);
        abort_unless(in_array($spec['mode'], ['both', config('erp.mode')], true), 404);
        $perm = config("erp.module_catalog.{$spec['module']}.permission");
        // Spec Integrasi §4: pemilik data (mis. Marketing untuk paket) boleh membuka datanya walau tanpa akses modul.
        abort_if($perm && ! auth()->user()->can($perm) && ! (isset($spec['manage']) && auth()->user()->can($spec['manage'])), 403,
            $write && isset($spec['owner']) ? "Data ini dikelola oleh {$spec['owner']}. Anda hanya dapat melihat." : '');
        abort_if(isset($spec['perm']) && ! auth()->user()->can($spec['perm']), 403); // Spec HR §7: data gaji
        abort_if($write && ($spec['readonly'] ?? false), 404);
        // Spec HR §11: menulis data SDM butuh permission sesuai jenis data.
        $hrManage = ['licenses' => 'hr.licenses.manage', 'doctor_fee_rules' => 'hr.fee.schemes.manage', 'payroll_components' => 'hr.rules.manage'][$entity]
            ?? ($spec['module'] === 'HrPayroll' ? 'hr.employees.manage' : null);
        abort_if($write && $hrManage && ! auth()->user()->can($hrManage), 403);
        // Spec Role Manajemen 5: menulis data modul butuh permission .manage (melihat cukup .view).
        $manage = $spec['manage'] ?? ['MasterData' => 'masterdata.manage', 'Procurement' => 'procurement.manage', 'CentralWarehouse' => 'warehouse.manage', 'GeneralAffair' => 'ga.manage'][$spec['module']] ?? null;
        // Spec Integrasi §4: satu data satu pemilik; departemen lain hanya melihat.
        abort_if($write && $manage && ! auth()->user()->can($manage), 403, isset($spec['owner']) ? "Data ini dikelola oleh {$spec['owner']}. Anda hanya dapat melihat." : '');

        return $spec;
    }

    public function index(Request $request, string $entity)
    {
        $spec = $this->spec($entity);
        $q = Entity::for($entity)->newQuery()->latest();
        if ($term = trim((string) $request->query('q'))) {
            $cols = array_filter($spec['list'], fn ($c) => in_array($spec['fields'][$c]['t'], ['string', 'text'], true));
            $q->where(function ($w) use ($cols, $term) {
                foreach ($cols as $c) {
                    $w->orWhere($c, 'like', "%$term%");
                }
            });
        }

        return view('entities::index', ['key' => $entity, 'spec' => $spec, 'rows' => $q->paginate(PageSize::from($request))->withQueryString(), 'maps' => EntityRegistry::displayMaps($spec), 'term' => $term ?? '']);
    }

    /** Ekspor CSV seluruh kolom daftar (maks 5.000 baris). Sel berawalan = + - @ diberi tanda kutip agar aman di Excel. */
    public function export(string $entity)
    {
        $spec = $this->spec($entity);
        $maps = EntityRegistry::displayMaps($spec);
        $safe = fn ($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'".$v : $v;

        return response()->streamDownload(function () use ($entity, $spec, $maps, $safe) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_map(fn ($c) => $spec['fields'][$c]['l'] ?? $c, $spec['list']));
            foreach (Entity::for($entity)->newQuery()->latest()->limit(5000)->get() as $row) {
                fputcsv($out, array_map(fn ($c) => $safe($maps[$c][$row->$c] ?? $row->$c), $spec['list']));
            }
            fclose($out);
        }, "$entity-".now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function create(string $entity)
    {
        $spec = $this->spec($entity, true);

        return view('entities::form', ['key' => $entity, 'spec' => $spec, 'row' => new Entity, 'maps' => EntityRegistry::displayMaps($spec)]);
    }

    public function store(Request $request, string $entity)
    {
        $spec = $this->spec($entity, true);
        $data = $this->clean($request, $entity, $spec);
        $data['outlet_id'] ??= config('erp.mode') === 'local' ? CurrentOutlet::id() : null;
        $data['is_active'] = true;
        if ($entity === 'doctor_schedules' && config('erp.mode') === 'local') {
            $data['outlet_id'] = CurrentOutlet::id(); // Spec Integrasi §5.7: Admin Outlet hanya untuk outletnya
        }
        if ($entity === 'packages') {
            $data['approval_status'] = 'pending'; // Spec Integrasi §5.6: menunggu Finance
        }
        $this->hrGuards($entity, $data);
        $row = Entity::for($entity)->newQuery()->create($data);
        if ($entity === 'employees') {
            \App\Core\Hr\HrService::processExits();
        }
        $msg = $entity === 'purchase_orders' ? $this->poApproval($row) : null;

        return redirect()->route('entity.index', $entity)->with('status', $msg ?? 'Tersimpan.');
    }

    /** Spec Role Manajemen 8 / skenario 3: PO di atas batas yang akan dikirim ke pemasok menunggu persetujuan Owner dulu. */
    /** Spec HR PT-9: nakes tanpa SIP aktif tidak bisa dijadwalkan praktik. */
    private function hrGuards(string $entity, array $data): void
    {
        if ($entity === 'doctor_schedules' && ! empty($data['doctor_id']) && config('erp.mode') === 'cloud') {
            $ok = DB::table('e_licenses')->where('user_id', (string) $data['doctor_id'])->where('kind', 'sip')->where('is_active', true)
                ->where('expires_on', '>=', today()->toDateString())->exists();
            if (! $ok) {
                throw \Illuminate\Validation\ValidationException::withMessages(['doctor_id' => 'Dokter belum memiliki SIP aktif. SDM perlu mengisi SIP di Perizinan.']);
            }
        }
    }

    private function poApproval($po): ?string
    {
        $limit = (float) config('erp.procurement.po_approval_limit');
        $total = max((float) $po->total, (float) DB::table('e_po_items')->where('po_id', $po->id)->sum(DB::raw('qty * unit_price')));
        $approved = DB::table('finance_approvals')->where('type', 'po')->where('ref_id', $po->id)->where('status', 'approved')->exists();
        if ($po->status !== 'ordered' || $total <= $limit || $approved) {
            return null;
        }
        $po->update(['status' => 'pending_approval']);
        if (! DB::table('finance_approvals')->where('type', 'po')->where('ref_id', $po->id)->where('status', 'pending')->exists()) {
            DB::table('finance_approvals')->insert(['id' => (string) \Illuminate\Support\Str::uuid(), 'type' => 'po', 'ref_id' => $po->id, 'title' => "PO {$po->po_no}", 'amount' => $total,
                'payload' => '{}', 'status' => 'pending', 'requested_by' => auth()->id(), 'created_at' => now(), 'updated_at' => now()]);
        }

        return 'PO di atas Rp'.number_format($limit, 0, ',', '.').' menunggu persetujuan Owner sebelum dikirim ke pemasok.';
    }

    public function edit(string $entity, string $id)
    {
        $spec = $this->spec($entity, true);

        return view('entities::form', ['key' => $entity, 'spec' => $spec, 'row' => Entity::for($entity)->newQuery()->findOrFail($id), 'maps' => EntityRegistry::displayMaps($spec)]);
    }

    public function update(Request $request, string $entity, string $id)
    {
        $spec = $this->spec($entity, true);
        $row = Entity::for($entity)->newQuery()->findOrFail($id);
        DB::transaction(function () use ($row, $request, $entity, $spec) {
            $data = $this->clean($request, $entity, $spec, true);
            $this->hrGuards($entity, $data + $row->getAttributes());
            if ($entity === 'purchase_orders' && $row->status === 'pending_approval' && ($data['status'] ?? null) === 'ordered') {
                $data['status'] = 'pending_approval'; // belum disetujui: tidak bisa dikirim ke pemasok
            }
            if ($entity === 'packages') {
                $data['approval_status'] = 'pending';
                $data['reject_reason'] = null;
            }
            if ($entity === 'doctor_schedules' && config('erp.mode') === 'local') {
                abort_unless((string) $row->outlet_id === (string) CurrentOutlet::id(), 403);
                unset($data['outlet_id']);
            }
            $row->update($data);
            if ($entity === 'purchase_orders') {
                session()->flash('po_msg', $this->poApproval($row->fresh()));
            }
            if ($entity === 'employees') {
                \App\Core\Hr\HrService::processExits(); // Spec HR keputusan 9: akun pegawai keluar otomatis nonaktif
            }
            if ($entity === 'doctor_schedules' && config('erp.mode') === 'cloud') {
                app(\App\Core\Booking\BookingScheduleService::class)->cancelUnconverted((string) $row->id);
            }
        });

        return redirect()->route('entity.index', $entity)->with('status', session('po_msg') ?? 'Diperbarui.');
    }

    /** Tidak ada hapus: nonaktifkan / aktifkan. */
    public function toggle(string $entity, string $id)
    {
        $this->spec($entity, true);
        $row = Entity::for($entity)->newQuery()->findOrFail($id);
        DB::transaction(function () use ($row, $entity) {
            $row->update(['is_active' => ! $row->is_active]);
            if ($entity === 'employees') {
                \App\Core\Hr\HrService::processExits(); // Spec HR keputusan 9: akun pegawai keluar otomatis nonaktif
            }
            if ($entity === 'doctor_schedules' && config('erp.mode') === 'cloud') {
                app(\App\Core\Booking\BookingScheduleService::class)->cancelUnconverted((string) $row->id, 'Jadwal praktik ditiadakan');
            }
        });

        return back()->with('status', $row->is_active ? 'Diaktifkan.' : 'Dinonaktifkan.');
    }

    private function clean(Request $request, string $entity, array $spec, bool $updating = false): array
    {
        $request->validate(EntityRegistry::rules($spec));
        if ($entity === 'doctor_schedules') {
            // C30: jadwal terhubung ke akun dokter; nama tampilan diisi dari akun bila kosong.
            $doctor = \App\Models\User::where('role', 'doctor')->find($request->input('doctor_id'));
            if (! $doctor) {
                throw \Illuminate\Validation\ValidationException::withMessages(['doctor_id' => 'Pilih akun dokter.']);
            }
            if (blank($request->input('doctor_name'))) {
                $request->merge(['doctor_name' => $doctor->name]);
            }
        }
        if ($entity === 'doctor_schedules' && config('erp.mode') === 'cloud') {
            $request->validate([
                'outlet_id' => 'required|uuid|exists:outlets,id',
                'weekday' => 'required|in:1,2,3,4,5,6,7',
                'start_time' => 'required|date_format:H:i',
                'end_time' => 'required|date_format:H:i|after:start_time',
                'quota_online' => 'required|integer|min:0',
            ]);
            if (! \App\Models\Outlet::whereKey($request->input('outlet_id'))->where('status', 'active')->exists()) {
                throw ValidationException::withMessages(['outlet_id' => 'Pilih outlet yang sudah aktif.']);
            }
        }
        $data = [];
        foreach ($spec['fields'] as $name => $f) {
            if ($f['system'] ?? false) {
                continue;
            }
            if ($f['t'] === 'bool') {
                $data[$name] = $request->boolean($name);
            } elseif ($f['t'] === 'file') {
                if ($request->hasFile($name)) {
                    $data[$name] = $request->file($name)->store("entities/$entity", 'public');
                }
            } elseif ($request->has($name) || ! $updating) {
                $data[$name] = $request->input($name) === '' ? null : $request->input($name);
            }
        }

        return $data;
    }
}

<?php

namespace App\Modules\Users\Http;

use App\Models\User;
use App\Core\Support\PageSize;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;

class UserController extends Controller
{
    public function index(Request $request)
    {
        if ($this->isOutletAdmin($request->user())) {
            $users = User::where('account_type', 'OUTLET')->where('outlet_id', $request->user()->outlet_id)
                ->where('role', '!=', 'outlet_admin')->withCount('passwordResetAudits')
                ->with(['passwordResetAudits' => fn ($q) => $q->latest()->limit(1), 'passwordResetAudits.actor'])
                ->orderBy('name')->paginate(PageSize::from($request))->withQueryString();
            return view('users::outlet-index', ['users' => $users, 'outlet' => $request->user()->outlet]);
        }
        return view('users::index', ['users' => User::with('outlet')->orderBy('name')->paginate(PageSize::from($request))->withQueryString(), 'roles' => array_values(array_diff(array_keys(config('rbac.roles')), ['owner'])),
            'outlets' => \App\Models\Outlet::where('status', 'active')->orderBy('name')->get(['id', 'name'])]);
    }

    public function store(Request $request)
    {
        if ($this->isOutletAdmin($request->user())) return $this->storeOutletStaff($request);
        abort_unless(config('erp.mode') === 'cloud', 403);
        abort_unless($request->user()->can('users.create'), 403);
        if (is_array($request->input('role')) || is_array($request->input('roles'))) {
            return back()->withInput()->withErrors(['role' => 'Satu user hanya boleh memiliki satu role.']);
        }
        // Spec Role Manajemen PT-3: akun Owner dibuat saat instalasi, tidak lewat HR.
        $roles = array_values(array_diff(array_keys(config('rbac.roles')), ['owner']));
        $d = $request->validate(['name' => 'required|string|max:150', 'email' => 'required|email|unique:users,email', 'password' => 'required|string|min:8', 'role' => ['required', Rule::in($roles)], 'account_type' => 'nullable|in:OUTLET,MANAJEMEN', 'outlet_id' => 'nullable|uuid|exists:outlets,id', 'ihs_number' => 'nullable|string|max:40', 'nik' => 'nullable|digits:16']);
        $d['account_type'] = in_array($d['role'], User::MANAGEMENT_ROLES, true) ? 'MANAJEMEN' : 'OUTLET';
        if ($d['account_type'] === 'OUTLET') {
            if (empty($d['outlet_id'])) return back()->withInput()->withErrors(['outlet_id' => 'Pilih outlet untuk akun staf.']);
            abort_unless(\App\Models\Outlet::whereKey($d['outlet_id'])->where('status', 'active')->exists(), 422, 'Pilih outlet aktif.');
            if ($d['role'] === 'outlet_admin' && User::where('outlet_id', $d['outlet_id'])->where('role', 'outlet_admin')->exists()) return back()->withErrors(['role' => 'Outlet sudah memiliki admin.']);
        } else {
            $d['outlet_id'] = null;
        }
        // Spec Role Manajemen 12: akun baru Menunggu aktivasi (IT untuk role manajemen, Admin Outlet untuk staf outlet).
        $user = User::create($d + ['is_active' => false, 'pending_activation' => true, 'created_by' => $request->user()->id]);
        $this->recordAudit($request->user(), $user->outlet_id, 'users', (string) $user->id, 'created', ['role' => $user->role, 'status' => 'pending_activation']);

        return back()->with('status', 'Pengguna dibuat, menunggu aktivasi '.($user->account_type === 'MANAJEMEN' ? 'IT.' : 'Admin Outlet.'));
    }

    /** Pengguna tidak dihapus; ubah peran atau ganti password. */
    public function update(Request $request, User $user)
    {
        if ($this->isOutletAdmin($request->user())) {
            abort_unless($this->ownsStaff($request->user(), $user) && $user->is_active, 404);
            $data = $request->validate(['name' => 'required|string|max:150', 'contact' => 'nullable|string|max:50']);
            $user->update($data);
            if (config('erp.mode') === 'local') $this->queueUserSync($user);
            return back()->with('status', 'Profil staf diperbarui.');
        }
        abort_unless($request->user()->can('users.create'), 403);
        if (is_array($request->input('role')) || is_array($request->input('roles'))) {
            return back()->withErrors(['role' => 'Satu user hanya boleh memiliki satu role.']);
        }
        $roles = array_values(array_diff(array_keys(config('rbac.roles')), ['owner']));
        $d = $request->validate(['role' => ['required', Rule::in($user->role === 'owner' ? ['owner'] : $roles)], 'password' => 'nullable|string|min:8', 'ihs_number' => 'nullable|string|max:40', 'nik' => 'nullable|digits:16']);
        // Perubahan role mengikuti alur yang sama: menunggu aktivasi IT / Admin Outlet (Spec 12.3).
        if ($d['role'] !== $user->role) {
            $user->forceFill(['pending_role' => $d['role']])->save();
            $this->recordAudit($request->user(), $user->outlet_id, 'users', (string) $user->id, 'role_change_requested', ['from' => $user->role, 'to' => $d['role']]);
        }
        unset($d['role']);
        $user->update(array_filter($d, fn ($v) => $v !== null && $v !== ''));

        return back()->with('status', $user->pending_role ? 'Perubahan role menunggu aktivasi.' : 'Pengguna diperbarui.');
    }

    /** Spec Role Manajemen 12: IT mengaktifkan akun/role manajemen, Admin Outlet mengaktifkan staf di outletnya sendiri. */
    public function activate(Request $request, User $user)
    {
        $actor = $request->user();
        abort_unless($user->pending_activation || $user->pending_role, 409, 'Tidak ada yang perlu diaktifkan.');
        abort_if($actor->id === $user->id || (int) $user->created_by === $actor->id && $actor->role !== 'owner', 403, 'Anda tidak dapat menyetujui pengajuan Anda sendiri.');
        $role = $user->pending_role ?: $user->role;
        $management = in_array($role, User::MANAGEMENT_ROLES, true);
        $allowed = $management
            ? $actor->can('users.activate')
            : ($this->isOutletAdmin($actor) ? $user->outlet_id === $actor->outlet_id && $role !== 'outlet_admin' : in_array($actor->role, ['owner', 'it'], true));
        abort_unless($allowed, 403, $management ? 'Akun manajemen diaktifkan oleh IT.' : 'Akun staf diaktifkan oleh Admin Outlet di outletnya.');
        $user->forceFill(['role' => $role, 'pending_role' => null, 'pending_activation' => false, 'is_active' => true])->save();
        $this->recordAudit($actor, $user->outlet_id, 'users', (string) $user->id, 'activated', ['role' => $role]);

        return back()->with('status', 'Akun diaktifkan.');
    }

    public function toggle(Request $request, User $user)
    {
        abort_unless(! $this->isOutletAdmin($request->user()) && $request->user()->can('users.activate'), 403);
        abort_if($user->id === $request->user()->id, 422, 'Tidak bisa menonaktifkan akun sendiri.');
        $user->update(['is_active' => ! $user->is_active]);

        return back()->with('status', $user->is_active ? 'Akun diaktifkan.' : 'Akun dinonaktifkan.');
    }

    public function resetPassword(Request $request, User $user)
    {
        $actor = $request->user();
        abort_unless($actor->can('users.access'), 403);
        abort_if($actor->id === $user->id || $user->account_type !== 'OUTLET', 403);
        if ($actor->account_type === 'OUTLET') {
            // Akun outlet lain tidak boleh terlihat ada.
            abort_if($user->outlet_id !== $actor->outlet_id, 404);
            abort_if(! $this->ownsStaff($actor, $user) || ! $user->is_active, 403);
        }
        $temporaryPassword = Str::password(16);
        DB::transaction(function () use ($user, $actor, $temporaryPassword) {
            $changedAt = now();
            $user->forceFill(['password' => Hash::make($temporaryPassword), 'must_change_password' => true, 'failed_login_attempts' => 0, 'is_locked' => false, 'password_changed_at' => $changedAt])->save();
            $this->recordAudit($actor, $user->outlet_id, 'users', (string) $user->id, 'password_reset', ['target_user_id' => $user->id]);
            $resetAudit = ['uuid' => (string) Str::uuid(), 'user_id' => $user->id, 'user_sync_uuid' => $user->sync_uuid, 'actor_id' => $actor->id, 'actor_sync_uuid' => $actor->sync_uuid, 'source' => config('erp.mode') === 'local' ? 'LOCAL' : 'CLOUD', 'created_at' => now()];
            DB::table('password_reset_audits')->insert($resetAudit);
            if (config('erp.mode') === 'local') {
                $version = (int) DB::table('sync_outbox')->where('entity', 'users')->where('entity_id', (string) $user->id)->max('version') + 1;
                DB::table('sync_outbox')->insert(['entity' => 'users', 'entity_id' => (string) $user->id, 'version' => $version, 'payload' => json_encode($user->getAttributes()), 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
                DB::table('sync_outbox')->insert(['entity' => 'password_reset_audits', 'entity_id' => $resetAudit['uuid'], 'version' => 1, 'payload' => json_encode($resetAudit), 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
            }
        });

        return response()->json(['temporary_password' => $temporaryPassword]);
    }

    public function createOutletForm(Request $request)
    {
        abort_unless($this->isOutletAdmin($request->user()), 403);
        return view('users::outlet-create');
    }

    public function profile(Request $request, User $user)
    {
        abort_unless($this->isOutletAdmin($request->user()) && $this->ownsStaff($request->user(), $user) && $user->is_active, 404);
        return view('users::outlet-profile', ['staff' => $user]);
    }

    public function resetHistory(Request $request, User $user)
    {
        abort_unless($this->isOutletAdmin($request->user()) && $this->ownsStaff($request->user(), $user), 404);
        $history = DB::table('password_reset_audits')->leftJoin('users as actors', 'actors.id', '=', 'password_reset_audits.actor_id')
            ->where('password_reset_audits.user_id', $user->id)->orderByDesc('password_reset_audits.created_at')
            ->get(['password_reset_audits.created_at', 'password_reset_audits.source', 'actors.name as actor_name']);
        return view('users::outlet-history', ['staff' => $user, 'history' => $history]);
    }

    private function storeOutletStaff(Request $request)
    {
        $actor = $request->user();
        $data = $request->validate([
            'name' => 'required|string|max:150', 'username' => ['required', 'string', 'max:80', 'alpha_dash', Rule::unique('users', 'username')],
            'role' => ['required', Rule::in(config('rbac.outlet_staff_roles'))], 'contact' => 'nullable|string|max:50',
        ], ['username.unique' => 'Nama pengguna sudah dipakai. Gunakan nama lain.']);
        $temporaryPassword = Str::password(16);
        $email = str_contains($data['username'], '@') ? $data['username'] : $data['username'].'@outlet.local';
        if (User::where('email', $email)->exists()) {
            return back()->withInput()->withErrors(['username' => 'Nama pengguna sudah dipakai. Gunakan nama lain.']);
        }
        $staff = DB::transaction(function () use ($data, $actor, $temporaryPassword, $email) {
            $staff = User::create([
                'sync_uuid' => (string) Str::uuid(), 'name' => $data['name'], 'username' => $data['username'], 'email' => $email, 'contact' => $data['contact'] ?? null,
                'password' => Hash::make($temporaryPassword), 'role' => $data['role'], 'account_type' => 'OUTLET',
                'account_source' => 'LOKAL', 'created_by' => $actor->id, 'outlet_id' => $actor->outlet_id,
                'must_change_password' => true, 'password_changed_at' => now(), 'is_active' => true,
            ]);
            $this->queueUserSync($staff);
            $this->recordAudit($actor, $actor->outlet_id, 'users', (string) $staff->id, 'created', ['username' => $staff->username, 'role' => $staff->role]);
            return $staff;
        });
        $online = config('erp.mode') === 'local' && \Illuminate\Support\Facades\Cache::get('erp.cloud-online.'.$actor->outlet_id, false);
        $message = $online ? 'Data berhasil disimpan.' : 'Data tersimpan dan akan dikirim saat tersambung.';
        return redirect()->route('users.index')->with('status', $message)->with('new_account_once', ['name' => $staff->name, 'username' => $staff->username, 'password' => $temporaryPassword]);
    }

    private function isOutletAdmin(?User $user): bool
    {
        return $user?->account_type === 'OUTLET' && $user->role === 'outlet_admin';
    }

    private function ownsStaff(User $actor, User $target): bool
    {
        return $target->account_type === 'OUTLET' && $target->outlet_id === $actor->outlet_id && $target->role !== 'outlet_admin';
    }

    private function queueUserSync(User $user): void
    {
        $version = (int) DB::table('sync_outbox')->where('entity', 'users')->where('entity_id', (string) $user->id)->max('version') + 1;
        DB::table('sync_outbox')->insert(['entity' => 'users', 'entity_id' => (string) $user->id, 'version' => $version, 'payload' => json_encode($user->getAttributes()), 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function recordAudit(User $actor, ?string $outletId, string $entity, string $entityId, string $action, array $changes): void
    {
        $row = ['sync_uuid' => (string) Str::uuid(), 'actor_sync_uuid' => $actor->sync_uuid, 'user_id' => $actor->id, 'outlet_id' => $outletId, 'entity' => $entity, 'entity_id' => $entityId, 'action' => $action, 'changes' => json_encode($changes), 'category' => 'security', 'created_at' => now()];
        DB::table('audit_logs')->insert($row);
        if (config('erp.mode') === 'local' && $outletId) DB::table('sync_outbox')->insert(['entity' => 'audit_logs', 'entity_id' => $row['sync_uuid'], 'version' => 1, 'payload' => json_encode($row), 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function passwordChangeForm()
    {
        abort_unless(request()->user()->must_change_password, 404);
        return view('auth::password-change');
    }

    public function passwordChange(Request $request)
    {
        abort_unless($request->user()->must_change_password, 404);
        $data = $request->validate(['password' => 'required|string|min:12|confirmed']);
        $request->user()->forceFill(['password' => Hash::make($data['password']), 'must_change_password' => false, 'password_changed_at' => now()])->save();
        if (config('erp.mode') === 'local') $this->queueUserSync($request->user());
        return redirect()->route('dashboard');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    /** Role akun manajemen (cloud); role lain adalah akun outlet. */
    public const MANAGEMENT_ROLES = ['owner', 'hr', 'finance', 'marketing', 'purchasing', 'warehouse', 'ga', 'it', 'operations'];

    protected static function booted(): void
    {
        static::creating(function (self $user) {
            $user->sync_uuid ??= (string) Str::uuid();
            $user->account_type ??= in_array($user->role, self::MANAGEMENT_ROLES, true) && ! $user->outlet_id ? 'MANAJEMEN' : 'OUTLET';
        });

        static::saving(function (self $user) {
            if ($user->role !== 'outlet_admin' || ! $user->outlet_id || ! $user->isDirty(['role', 'outlet_id'])) {
                return;
            }
            $taken = static::where('role', 'outlet_admin')->where('outlet_id', $user->outlet_id)
                ->when($user->exists, fn ($q) => $q->whereKeyNot($user->getKey()))->exists();
            if ($taken) {
                throw ValidationException::withMessages(['role' => 'Outlet ini sudah memiliki admin outlet.']);
            }
        });
    }

    protected $fillable = ['sync_uuid', 'name', 'email', 'username', 'contact', 'account_source', 'created_by', 'password', 'role', 'outlet_id', 'ihs_number', 'nik', 'is_active', 'account_type', 'must_change_password', 'failed_login_attempts', 'is_locked', 'password_changed_at', 'pending_activation', 'pending_role'];

    protected $hidden = ['password', 'remember_token', 'two_factor_secret'];

    protected function casts(): array
    {
        return ['email_verified_at' => 'datetime', 'password' => 'hashed', 'is_active' => 'boolean', 'must_change_password' => 'boolean', 'is_locked' => 'boolean', 'password_changed_at' => 'datetime', 'two_factor_enabled' => 'boolean', 'pending_activation' => 'boolean', 'two_factor_secret' => 'encrypted'];
    }

    /** Spec HR §7 / K1: data gaji hanya HR, Finance, Owner. IT (['*']) tetap tidak boleh. */
    public const SALARY_PERMISSIONS = ['hr.salary.view', 'hr.payroll.run', 'hr.payroll.approve', 'hr.payroll.pay', 'hr.rules.manage', 'hr.rules.approve'];

    /** Spec Purchasing K9: IT hanya melihat Purchasing; tidak membuat, mengubah, atau menyetujui. */
    public const IT_READ_ONLY = ['procurement.manage', 'procurement.approve.finance', 'procurement.approve.owner', 'procurement.request', 'supplier.manage', 'supply.minmax.manage', 'supplier.return.request',
        'warehouse.manage', 'warehouse.opname', 'warehouse.opname.approve', 'warehouse.adjust.approve', 'warehouse.disposal.approve', 'warehouse.transfer.approve'];

    public function hasPermission(string $permission): bool
    {
        if ($permission === 'self.view' || $permission === 'tasks.view') { // Spec Integrasi §7: Tugas Saya untuk semua role
            return true; // Menu Data Saya untuk semua role.
        }
        if ($this->role === 'it' && (in_array($permission, self::SALARY_PERMISSIONS, true) || in_array($permission, self::IT_READ_ONLY, true))) {
            return false;
        }
        $perms = config("rbac.roles.{$this->role}", []);

        return in_array('*', $perms, true) || in_array($permission, $perms, true);
    }

    public function isManagement(): bool
    {
        return in_array($this->role, self::MANAGEMENT_ROLES, true);
    }

    public function roleLabel(): string
    {
        return config("rbac.labels.{$this->role}", $this->role);
    }

    public function outlet()
    {
        return $this->belongsTo(Outlet::class);
    }

    public function passwordResetAudits()
    {
        return $this->hasMany(PasswordResetAudit::class)->latest();
    }
}

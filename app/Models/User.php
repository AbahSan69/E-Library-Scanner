<?php

namespace App\Models;

use App\Enums\PermissionKey;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'status',
        'role_id',
        'must_change_password',
        'last_login_at',
        'deactivated_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'email_verified_at'    => 'datetime',
        'must_change_password' => 'boolean',
        'last_login_at'        => 'datetime',
        'deactivated_at'       => 'datetime',
    ];

    protected ?array $resolvedPermissionCache = null;

    public function role()
    {
        return $this->belongsTo(Role::class);
    }

    public function userPermissions()
    {
        return $this->belongsToMany(Permission::class, 'user_permissions', 'user_id', 'permission_id')
            ->withPivot('allowed');
    }

    public function isActiveAccount(): bool
    {
        return strtolower((string) $this->status) === 'active' && $this->deactivated_at === null;
    }

    public function flushPermissionCache(): void
    {
        $this->resolvedPermissionCache = null;
    }

    public function hasPermission(string $permissionKey): bool
    {
        if (!$this->isActiveAccount()) {
            return false;
        }

        if ($this->resolvedPermissionCache === null) {
            $this->resolvedPermissionCache = $this->resolveEffectivePermissions();
        }

        return in_array($permissionKey, $this->resolvedPermissionCache, true);
    }

    protected function resolveEffectivePermissions(): array
    {
        $roleId = (int) $this->role_id;

        if (!Schema::hasTable('permissions') || !Schema::hasTable('role_permission')) {
            return PermissionKey::defaultPermissionsForRole($roleId);
        }

        $rolePerms = $this->role
            ? $this->role->permissions()->pluck('permissions.key')->all()
            : [];

        if (empty($rolePerms) && Permission::count() === 0) {
            $rolePerms = PermissionKey::defaultPermissionsForRole($roleId);
        }

        $effective = array_fill_keys($rolePerms, true);

        if (Schema::hasTable('user_permissions')) {
            foreach ($this->userPermissions()->get(['permissions.key', 'user_permissions.allowed']) as $perm) {
                if ((bool) $perm->pivot->allowed) {
                    $effective[$perm->key] = true;
                } else {
                    unset($effective[$perm->key]);
                }
            }
        }

        return array_keys($effective);
    }
}

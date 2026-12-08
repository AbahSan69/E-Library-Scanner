<?php

namespace App\Http\Controllers;

use App\Enums\PermissionKey;
use App\Models\Permission;
use App\Models\Role;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RolePermissionController extends Controller
{
    public function index()
    {
        $this->ensurePermissionsSeeded();

        $roles = Role::with('permissions')->orderBy('id')->get();
        $permissionsByModule = Permission::orderBy('module')->orderBy('id')->get()->groupBy('module');

        return view('pengguna.roles', compact('roles', 'permissionsByModule'));
    }

    public function update(Request $request, Role $role, ActivityLogger $logger)
    {
        $this->ensurePermissionsSeeded();

        $data = $request->validate([
            'permissions'   => ['nullable', 'array'],
            'permissions.*' => ['string', 'exists:permissions,key'],
        ]);

        $selectedKeys = collect($data['permissions'] ?? [])->unique()->values()->all();

        // Pengaman: Role Admin (ID 1) selalu mempertahankan izin pengelolaan pengguna & pengaturan
        if ((int) $role->id === 1) {
            foreach ([PermissionKey::PENGGUNA_KELOLA, PermissionKey::PENGATURAN_KELOLA] as $critical) {
                if (!in_array($critical, $selectedKeys, true)) {
                    $selectedKeys[] = $critical;
                }
            }
        }

        DB::transaction(function () use ($role, $selectedKeys, $logger) {
            $before = $role->permissions()->pluck('permissions.key')->all();
            $permIds = Permission::whereIn('key', $selectedKeys)->pluck('id')->all();

            $role->permissions()->sync($permIds);

            $logger->log(
                'izin.role.ubah',
                $role,
                "Memperbarui izin untuk peran {$role->nama}",
                ['permissions' => $before],
                ['permissions' => $selectedKeys]
            );
        });

        return redirect()->route('admin.roles.index')
            ->with('toast_success', "Izin untuk peran {$role->nama} berhasil diperbarui!");
    }

    protected function ensurePermissionsSeeded(): void
    {
        foreach (PermissionKey::definitions() as $key => $meta) {
            Permission::firstOrCreate(
                ['key' => $key],
                ['name' => $meta['name'], 'module' => $meta['module']]
            );
        }
    }
}

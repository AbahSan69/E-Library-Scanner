<?php

namespace Database\Seeders;

use App\Enums\PermissionKey;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RolePermissionSeeder extends Seeder
{
    /**
     * Hanya memastikan master Role & Permission tersedia secara aman (zero data loss).
     * Tidak mengubah/menghapus data akun, buku, siswa, maupun transaksi yang sudah ada.
     */
    public function run(): void
    {
        $roles = [
            1 => 'Admin / Kepala Perpustakaan',
            2 => 'Petugas Perpustakaan',
            3 => 'Kepala Sekolah / Auditor',
        ];

        foreach ($roles as $id => $nama) {
            Role::firstOrCreate(['id' => $id], ['nama' => $nama]);
        }

        foreach (PermissionKey::definitions() as $key => $meta) {
            Permission::firstOrCreate(
                ['key' => $key],
                ['name' => $meta['name'], 'module' => $meta['module']]
            );
        }

        foreach ([1, 2, 3] as $roleId) {
            $role = Role::find($roleId);
            if ($role && $role->permissions()->count() === 0) {
                $defaultKeys = PermissionKey::defaultPermissionsForRole($roleId);
                $permIds = Permission::whereIn('key', $defaultKeys)->pluck('id')->all();
                $role->permissions()->sync($permIds);
            }
        }
    }
}

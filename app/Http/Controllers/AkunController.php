<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreAkunRequest;
use App\Http\Requests\UpdateAkunRequest;
use App\Models\Role;
use App\Models\User;
use App\Services\ActivityLogger;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AkunController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));
        $query = User::with('role')->orderByDesc('id');

        if ($search !== '') {
            $query->where(function ($w) use ($search) {
                $w->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%");
            });
        }

        $akun = $query->paginate(25)->appends($request->only('search'));
        $total_akun = $akun->total();
        $roles = Role::orderBy('id')->get();

        return view('pengguna.akun', compact('akun', 'total_akun', 'roles'));
    }

    public function simpan_akun(StoreAkunRequest $request, ActivityLogger $logger)
    {
        $data = $request->validated();

        DB::beginTransaction();

        try {
            $user = User::create([
                'name'           => $data['name'],
                'email'          => $data['email'],
                'password'       => Hash::make($data['password']),
                'status'         => $data['status'],
                'role_id'        => $data['role'],
                'deactivated_at' => $data['status'] === 'inactive' ? now() : null,
            ]);

            $logger->log(
                'akun.tambah',
                $user,
                "Menambahkan akun {$user->name} ({$user->email})",
                null,
                ['role_id' => $user->role_id, 'status' => $user->status]
            );

            DB::commit();

            return redirect()->route('admin.akun')
                         ->with('toast_success', 'Akun berhasil ditambahkan!');
        } catch (Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('toast_error', 'Terjadi kesalahan saat menyimpan data.');
        }
    }

    public function edit_akun(UpdateAkunRequest $request, ActivityLogger $logger)
    {
        $validated = $request->validated();

        DB::beginTransaction();

        try {
            $user = User::lockForUpdate()->findOrFail($validated['id']);
            $isSelf = (int) $user->id === (int) auth()->id();

            if ($isSelf) {
                if (!empty($validated['status']) && $validated['status'] === 'inactive') {
                    DB::rollBack();
                    return redirect()->back()->with('toast_error', 'Anda tidak dapat menonaktifkan akun Anda sendiri.');
                }
                if (!empty($validated['role']) && (int) $validated['role'] !== (int) $user->role_id) {
                    DB::rollBack();
                    return redirect()->back()->with('toast_error', 'Anda tidak dapat mengubah peran akun Anda sendiri.');
                }
            }

            $before = [
                'name'    => $user->name,
                'email'   => $user->email,
                'status'  => $user->status,
                'role_id' => $user->role_id,
            ];

            $data = [
                'name'  => $validated['name'],
                'email' => $validated['email'],
            ];

            if (!empty($validated['password'])) {
                $data['password'] = Hash::make($validated['password']);
            }

            if (!empty($validated['status'])) {
                $data['status'] = $validated['status'];
                $data['deactivated_at'] = $validated['status'] === 'inactive' ? ($user->deactivated_at ?? now()) : null;
            }

            if (!empty($validated['role'])) {
                $data['role_id'] = $validated['role'];
            }

            $user->update($data);

            $logger->log(
                'akun.ubah',
                $user,
                "Memperbarui akun {$user->name}",
                $before,
                ['name' => $user->name, 'email' => $user->email, 'status' => $user->status, 'role_id' => $user->role_id]
            );

            DB::commit();

            return redirect()->route('admin.akun')
                         ->with('toast_success', 'Data akun berhasil diperbarui!')
                         ->with('activeTab', 'akun');
        } catch (Exception $e) {
            DB::rollBack();
            return redirect()->back()
                         ->with('toast_error', 'Terjadi kesalahan saat menyimpan data.')
                         ->with('activeTab', 'akun');
        }
    }

    public function hapus_akun($id, Request $request, ActivityLogger $logger)
    {
        $user = User::find($id);

        if (!$user) {
            return redirect()->back()->with('toast_error', 'Data tidak ditemukan!');
        }

        if ((int) $user->id === (int) auth()->id()) {
            if ($request->expectsJson()) {
                abort(403, 'Anda tidak dapat menghapus akun Anda sendiri.');
            }
            return redirect()->back()->with('toast_error', 'Anda tidak dapat menghapus akun Anda sendiri.');
        }

        $summary = ['name' => $user->name, 'email' => $user->email, 'role_id' => $user->role_id];
        $logger->log('akun.hapus', $user, "Menghapus akun {$user->name} ({$user->email})", $summary, null);

        $user->delete();
        return redirect()->route('admin.akun')
                         ->with('toast_success', 'Akun berhasil dihapus!');
    }

    public function bulkHapus(Request $request, ActivityLogger $logger)
    {
        $data = $request->validate([
            'selected'   => ['required', 'array', 'min:1'],
            'selected.*' => ['integer', 'exists:users,id'],
        ]);

        $selfId = (int) auth()->id();
        $deleted = 0;

        foreach (User::whereIn('id', $data['selected'])->get() as $user) {
            if ((int) $user->id === $selfId) {
                continue;
            }
            $summary = ['name' => $user->name, 'email' => $user->email, 'role_id' => $user->role_id];
            $logger->log('akun.hapus', $user, "Menghapus akun {$user->name} ({$user->email})", $summary, null);
            $user->delete();
            $deleted++;
        }

        return redirect()->route('admin.akun')
            ->with('toast_success', "{$deleted} akun berhasil dihapus!");
    }
}

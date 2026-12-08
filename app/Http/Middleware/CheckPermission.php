<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CheckPermission
{
    /**
     * Cek apakah user aktif dan memiliki minimal salah satu izin yang diminta (pisahkan dengan | untuk OR).
     */
    public function handle(Request $request, Closure $next, string $permissions)
    {
        if (!Auth::check()) {
            return redirect()->route('halaman_login');
        }

        $user = Auth::user();

        if (!$user->isActiveAccount()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('halaman_login')
                ->with('toast_error', 'Akun Anda telah dinonaktifkan. Hubungi Kepala Perpustakaan.');
        }

        $requiredAny = array_filter(array_map('trim', explode('|', $permissions)));
        foreach ($requiredAny as $perm) {
            if ($user->hasPermission($perm)) {
                return $next($request);
            }
        }

        abort(403, 'Anda tidak memiliki izin untuk melakukan tindakan ini.');
    }
}

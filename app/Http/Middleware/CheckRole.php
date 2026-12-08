<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CheckRole
{
    public function handle(Request $request, Closure $next, ...$roles)
    {
        if (!Auth::check()) {
            return redirect()->route('halaman_login');
        }

        $user = Auth::user();

        if (method_exists($user, 'isActiveAccount') && !$user->isActiveAccount()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('halaman_login')
                ->with('toast_error', 'Akun Anda telah dinonaktifkan. Hubungi Kepala Perpustakaan.');
        }

        $allowedRoleIds = array_map('intval', $roles);
        if (!in_array((int) $user->role_id, $allowedRoleIds, true)) {
            abort(403, 'Anda tidak memiliki akses ke halaman ini.');
        }

        return $next($request);
    }
}

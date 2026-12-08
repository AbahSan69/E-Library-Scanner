<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Auth;

class GlobalDashboardController extends Controller
{
    public function dashboard()
    {
        $roleRoutes = [
            1 => 'admin.dashboard',
            2 => 'petugas.dashboard',
            3 => 'auditor.laporan.index',
        ];

        $userRole = (int) Auth::user()->role_id;

        if ($userRole === 3) {
            return redirect()->route('auditor.laporan.index');
        }

        return isset($roleRoutes[$userRole])
            ? redirect()->route($roleRoutes[$userRole])
            : abort(403, 'Role tidak dikenali!');
    }
}

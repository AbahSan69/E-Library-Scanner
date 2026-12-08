<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;

class AuthController extends Controller
{
    public function index()
    {
        return view('auth.index');
    }

    public function login(Request $request, ActivityLogger $activityLogger)
    {
        $validator = Validator::make($request->all(), [
            'name'     => 'required|string|max:150',
            'password' => 'required|string',
        ], [
            'name.required'     => 'Field Email atau Username wajib diisi.',
            'password.required' => 'Field Password wajib diisi.',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput($request->only('name'));
        }

        $user = User::where(function ($query) use ($request) {
            $query->where('name', $request->name)
                  ->orWhere('email', $request->name);
        })->first();

        if (!$user || !Hash::check($request->password, $user->password)) {
            return redirect('/')->with('toast_error', 'Username atau password salah!');
        }

        if (!$user->isActiveAccount()) {
            return redirect('/')->with('toast_error', 'Akun ini sedang dinonaktifkan.');
        }

        Auth::login($user);
        $request->session()->regenerate();

        if (Schema::hasColumn('users', 'last_login_at')) {
            $user->forceFill(['last_login_at' => now()])->save();
        }

        $activityLogger->log('auth.login', $user, "Login berhasil oleh {$user->name}", null, [
            'role_id' => $user->role_id,
        ], $user->id);

        return redirect()->intended('/dashboard')->with('toast_success', 'Berhasil login!');
    }

    public function logout(Request $request, ActivityLogger $activityLogger)
    {
        if (Auth::check()) {
            $user = Auth::user();
            $activityLogger->log('auth.logout', $user, "Logout oleh {$user->name}", null, null, $user->id);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/')->with('toast_success', 'Berhasil Logout.');
    }
}

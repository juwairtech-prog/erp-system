<?php

namespace App\Modules\Core\Http\Controllers;

use App\Modules\Core\Models\User;
use App\Modules\Core\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;

class AuthController
{
    public function show()
    {
        return User::query()->exists() ? view('auth.login') : redirect()->route('setup');
    }

    public function login(Request $request)
    {
        $data = $request->validate(['username' => ['required', 'string', 'max:50'], 'password' => ['required', 'string', 'max:200']]);

        if (! Auth::attempt($data + ['is_active' => true], $request->boolean('remember'))) {
            return back()->withErrors(['username' => __('اسم المستخدم أو كلمة المرور غير صحيحة.')])->onlyInput('username');
        }

        $request->session()->regenerate();
        AuditLogger::log('login', Auth::user());

        return redirect()->intended(route('home'));
    }

    public function logout(Request $request)
    {
        AuditLogger::log('logout', $request->user());
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    public function editPassword()
    {
        return view('auth.password');
    }

    public function updatePassword(Request $request)
    {
        $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', 'different:current_password', Password::min(8)->letters()->numbers()],
        ]);

        $request->user()->update(['password' => $request->string('password')->value(), 'must_change_password' => false]);
        AuditLogger::log('password_changed', $request->user());
        $request->session()->regenerate();

        return redirect()->route('home')->with('ok', __('تم تغيير كلمة المرور.'));
    }
}

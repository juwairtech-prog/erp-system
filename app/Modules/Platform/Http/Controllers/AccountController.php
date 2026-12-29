<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Modules\Platform\Models\PlatformAdmin;
use App\Modules\Platform\Services\Tenancy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;

/** حساب لوحة الاشتراكات. يُنشئه مدير النظام في الشركة الأساسية وحده. */
class AccountController
{
    public function start(Request $request, Tenancy $tenancy)
    {
        $this->owner($request, $tenancy);

        return view('platform.start', ['admin' => PlatformAdmin::orderBy('id')->first()]);
    }

    public function save(Request $request, Tenancy $tenancy)
    {
        $this->owner($request, $tenancy);
        $data = $request->validate([
            'current_password' => ['required', 'current_password'], 'username' => ['required', 'string', 'alpha_dash:ascii', 'max:50'],
            'password' => ['required', 'confirmed', Password::min(10)->letters()->numbers()],
        ]);
        $admin = PlatformAdmin::orderBy('id')->first() ?? new PlatformAdmin(['name' => $request->user()->name]);
        $admin->fill(['username' => $data['username'], 'password' => $data['password']])->setRememberToken(null);
        $admin->save();

        return redirect()->route('platform.login')->with('ok', __('حُفظ حساب لوحة الاشتراكات. ادخل به الآن.'));
    }

    public function show()
    {
        return view('platform.login');
    }

    public function login(Request $request)
    {
        $data = $request->validate(['username' => ['required', 'string', 'max:50'], 'password' => ['required', 'string', 'max:200']]);
        if (! Auth::guard('platform')->attempt($data)) {
            return back()->withErrors(['username' => __('اسم المستخدم أو كلمة المرور غير صحيحة.')])->onlyInput('username');
        }
        $request->session()->regenerate();

        return redirect()->intended(route('platform.home'));
    }

    public function logout(Request $request)
    {
        Auth::guard('platform')->logout();
        $request->session()->regenerate();

        return redirect()->route('platform.login');
    }

    public function support(Request $request)
    {
        $value = $request->validate(['support' => ['nullable', 'string', 'max:255']])['support'] ?? null;
        DB::connection('platform')->table('platform_settings')->updateOrInsert(['key' => 'support'], ['value' => $value]);

        return back()->with('ok', __('حُفظت بيانات التواصل.'));
    }

    private function owner(Request $request, Tenancy $tenancy): void
    {
        abort_unless($tenancy->company()?->isOwner() && $request->user()->role->is_system, 404);
    }
}

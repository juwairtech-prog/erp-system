<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Modules\Platform\Models\PlatformAdmin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/** حسابات بوابة المزود. منفصلة عن أي شركة، ولا يصل إليها مدير نظام أي شركة. */
class AccountController
{
    /** إنشاء أول حساب، أو استعادته، بمفتاح يعرفه صاحب الخادم وحده. */
    public function setup()
    {
        return view('platform.setup', ['exists' => PlatformAdmin::exists()]);
    }

    public function saveSetup(Request $request)
    {
        $data = $request->validate(['setup_key' => ['required', 'string', 'max:200'], 'username' => ['required', 'string', 'alpha_dash:ascii', 'max:50'], 'password' => $this->password()]);
        $key = (string) config('erp.setup_key');
        if ($key === '' || ! hash_equals($key, trim($data['setup_key']))) {
            throw ValidationException::withMessages(['setup_key' => __('مفتاح الإعداد غير صحيح.')]);
        }
        $admin = PlatformAdmin::orderBy('id')->first() ?? new PlatformAdmin(['name' => 'المزود']);
        $admin->fill(['username' => $data['username'], 'password' => $data['password']])->setRememberToken(null);
        $admin->save();
        // صاحب مفتاح الخادم يستعيد الحساب حتى لو فقد هاتفه
        $admin->clearTwoFactor();

        return redirect()->route('platform.login')->with('ok', __('حُفظ حساب بوابة المزود. ادخل به الآن.'));
    }

    public function show()
    {
        return PlatformAdmin::exists() ? view('platform.login') : redirect()->route('platform.setup');
    }

    public function login(Request $request)
    {
        $data = $request->validate(['username' => ['required', 'string', 'max:50'], 'password' => ['required', 'string', 'max:200']]);
        $guard = Auth::guard('platform');
        if (! $guard->validate($data)) {
            return back()->withErrors(['username' => __('اسم المستخدم أو كلمة المرور غير صحيحة.')])->onlyInput('username');
        }
        $admin = $guard->getLastAttempted();
        if ($admin->hasTwoFactor()) {
            $request->session()->regenerate();
            $request->session()->put('platform_verify', ['id' => $admin->id, 'until' => now()->addMinutes(5)->timestamp]);

            return redirect()->route('platform.verify');
        }
        $guard->login($admin);
        $request->session()->regenerate();

        return redirect()->intended(route('platform.home'));
    }

    public function logout(Request $request)
    {
        Auth::guard('platform')->logout();
        $request->session()->regenerate();

        return redirect()->route('platform.login');
    }

    public function edit(Request $request)
    {
        return view('platform.account', ['admin' => $request->user('platform'), 'settings' => DB::connection('platform')->table('platform_settings')->pluck('value', 'key')]);
    }

    public function update(Request $request)
    {
        $admin = $request->user('platform');
        $data = $request->validate([
            'current_password' => ['required', 'current_password:platform'], 'username' => ['required', 'string', 'alpha_dash:ascii', 'max:50', Rule::unique('platform.platform_admins', 'username')->ignore($admin->id)],
            'password' => ['nullable', 'confirmed', Password::min(10)->letters()->numbers()],
        ]);
        $admin->username = $data['username'];
        if (filled($data['password'] ?? null)) {
            $admin->fill(['password' => $data['password']])->setRememberToken(null);
        }
        $admin->save();

        return back()->with('ok', __('حُفظت بيانات الدخول.'));
    }

    public function support(Request $request)
    {
        foreach ($request->validate(['provider_name' => ['nullable', 'string', 'max:100'], 'support' => ['nullable', 'string', 'max:255']]) as $key => $value) {
            DB::connection('platform')->table('platform_settings')->updateOrInsert(['key' => $key], ['value' => $value]);
        }

        return back()->with('ok', __('حُفظت بيانات التواصل.'));
    }

    private function password(): array
    {
        return ['required', 'confirmed', Password::min(10)->letters()->numbers()];
    }
}

<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Modules\Platform\Models\PlatformAdmin;
use App\Modules\Platform\Services\TwoFactor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;

/** الخطوة الثانية لدخول بوابة المزود، وتفعيلها وإيقافها. */
class TwoFactorController
{
    public function __construct(private TwoFactor $service) {}

    public function show(Request $request)
    {
        return $this->pending($request) ? view('platform.verify') : redirect()->route('platform.login');
    }

    public function verify(Request $request)
    {
        $admin = $this->pending($request);
        if (! $admin) {
            return redirect()->route('platform.login')->withErrors(['username' => __('انتهت المهلة. اكتب اسم المستخدم وكلمة المرور من جديد.')]);
        }
        $this->check($admin, $request);
        $request->session()->forget('platform_verify');
        Auth::guard('platform')->login($admin);
        $request->session()->regenerate();

        return redirect()->intended(route('platform.home'));
    }

    public function start(Request $request)
    {
        $request->validate(['two_factor_password' => ['required', 'current_password:platform']]);
        $admin = $request->user('platform');
        abort_if($admin->hasTwoFactor(), 409);
        $admin->forceFill(['two_factor_secret' => Crypt::encryptString(TwoFactor::secret()), 'two_factor_last' => 0, 'two_factor_recovery' => null])->save();

        return redirect(route('platform.account').'#two-factor');
    }

    public function confirm(Request $request)
    {
        $admin = $request->user('platform');
        abort_if($admin->hasTwoFactor() || ! $admin->twoFactorSecret(), 409);
        $this->check($admin, $request);
        $codes = $this->service->recovery($admin->refresh());
        $admin->forceFill(['two_factor_confirmed_at' => now()])->save();

        return redirect(route('platform.account').'#two-factor')->with('recovery', $codes)->with('ok', __('فُعّل رمز التحقق. احفظ رموز الاستعادة الآن.'));
    }

    public function disable(Request $request)
    {
        $request->validate(['two_factor_password' => ['required', 'current_password:platform']]);
        $admin = $request->user('platform');
        if ($admin->hasTwoFactor()) {
            $this->check($admin, $request);
        }
        $admin->refresh()->clearTwoFactor();

        return back()->with('ok', __('أُوقف رمز التحقق.'));
    }

    private function check(PlatformAdmin $admin, Request $request): void
    {
        if (! $this->service->accept($admin, $request->validate(['code' => ['required', 'string', 'max:20']])['code'])) {
            throw ValidationException::withMessages(['code' => __('الرمز غير صحيح أو استُعمل من قبل. اكتب الرمز الظاهر الآن.')]);
        }
    }

    /** من كتب كلمة المرور الصحيحة خلال آخر 5 دقائق. */
    private function pending(Request $request): ?PlatformAdmin
    {
        $p = $request->session()->get('platform_verify');

        return $p && $p['until'] >= now()->timestamp ? PlatformAdmin::find($p['id']) : null;
    }
}

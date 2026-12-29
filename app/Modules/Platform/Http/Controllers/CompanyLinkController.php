<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Modules\Platform\Http\Middleware\ResolveCompany;
use App\Modules\Platform\Models\Company;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

/** دخول المستخدم إلى شركته: من رابطها الخاص، أو بكتابة رمزها. */
class CompanyLinkController
{
    public function select()
    {
        return view('platform.select');
    }

    public function choose(Request $request)
    {
        $code = $request->validate(['code' => ['required', 'string', 'max:30']])['code'];

        return $this->enter($request, mb_strtolower(trim($code)));
    }

    public function enter(Request $request, string $code)
    {
        $company = Company::where('code', mb_strtolower($code))->where('is_ready', true)->first();
        if (! $company) {
            return redirect()->route('company.select')->withErrors(['code' => __('رمز الشركة غير صحيح. راجع الشركة التي تعمل بها.')]);
        }
        if ((int) $request->session()->get('company') !== $company->id) {
            // جلسة شركة أخرى تُغلق كاملة، ولا ينتقل منها شيء
            $locale = $request->session()->get('locale');
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            $request->session()->put(['company' => $company->id] + ($locale ? ['locale' => $locale] : []));
        }
        Cookie::queue(ResolveCompany::COOKIE, (string) $company->id, 60 * 24 * 365);

        return redirect()->route('login');
    }
}

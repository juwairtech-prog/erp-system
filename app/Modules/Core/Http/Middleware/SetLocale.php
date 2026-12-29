<?php

namespace App\Modules\Core\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** لغة المستخدم المحفوظة في حسابه، وقبل الدخول آخر لغة اختارها على الجهاز. */
class SetLocale
{
    public function handle(Request $request, Closure $next)
    {
        app()->setLocale(($request->is('platform', 'platform/*', 'company', 'c/*') ? null : $request->user()?->locale) ?? $request->session()->get('locale', 'ar'));

        return $next($request);
    }
}

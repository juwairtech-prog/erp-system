<?php

namespace App\Modules\Platform\Http\Middleware;

use App\Modules\Platform\Models\Company;
use App\Modules\Platform\Services\Tenancy;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;

/**
 * يحدد شركة الزائر قبل أي استعلام، ويمنع الدخول إن كان الاشتراك متوقفًا.
 * الجلسة تحمل رقم شركتها، فلا تنتقل جلسة من شركة إلى أخرى.
 */
class ResolveCompany
{
    public const COOKIE = 'erp_company';

    public function __construct(private Tenancy $tenancy) {}

    public function handle(Request $request, Closure $next)
    {
        if ($request->is('platform', 'platform/*', 'company', 'c/*', 'version.json', 'fonts/*')) {
            return $next($request);
        }
        $session = $request->session();
        $bound = $session->get('company');
        $id = $bound ?? $request->cookie(self::COOKIE);
        $company = $id ? Company::where('is_ready', true)->find((int) $id) : null;
        if (! $company && Company::where('is_ready', true)->count() === 1) {
            $company = Company::where('is_ready', true)->first();
        }
        if (! $company) {
            return $request->is('locale') ? $next($request) : redirect()->route('company.select');
        }
        // جلسات قديمة من قبل تعدد الشركات تخص الشركة الأساسية وحدها
        if ($bound === null ? ! $company->isOwner() : (int) $bound !== $company->id) {
            $session->flush();
        }
        $session->put('company', $company->id);
        $this->tenancy->use($company);

        if (! $company->isOpen() && ! $request->is('locale')) {
            return response()->view('platform.stopped', ['company' => $company, 'support' => DB::connection('platform')->table('platform_settings')->where('key', 'support')->value('value')], 403);
        }

        $response = $next($request);
        // الجهاز يتذكر شركته، فلا يُطلب رمزها كل مرة
        if ((int) $request->cookie(self::COOKIE) !== $company->id) {
            Cookie::queue(self::COOKIE, (string) $company->id, 60 * 24 * 365);
        }

        return $response;
    }
}

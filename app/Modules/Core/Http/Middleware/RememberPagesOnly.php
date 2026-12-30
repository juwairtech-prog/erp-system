<?php

namespace App\Modules\Core\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** الصور والملفات والردود الخلفية لا تُحسب «الصفحة السابقة»، وإلا أعاد الرجوع المستخدم إلى صورة بدل صفحته. */
class RememberPagesOnly
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);
        $type = (string) $response->headers->get('Content-Type', 'text/html');
        if ($request->isMethod('GET') && ! str_starts_with($type, 'text/html')) {
            // الجلسة لا تحفظ عنوان طلبات الخلفية (StartSession::storeCurrentUrl)
            $request->headers->set('X-Requested-With', 'XMLHttpRequest');
        }

        return $response;
    }
}

<?php

namespace App\Modules\Core\Http\Middleware;

use Illuminate\Routing\Middleware\ThrottleRequests;

/** عدّاد مستقل لكل مسار. بدونه تُحسب رسائل المحادثة مثلًا من حد إرسال البريد للمستخدم نفسه. */
class ThrottlePerRoute extends ThrottleRequests
{
    protected function resolveRequestSignature($request)
    {
        return sha1(parent::resolveRequestSignature($request).'|'.$request->method().'|'.$request->route()?->uri());
    }
}

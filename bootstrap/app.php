<?php

use App\Modules\Core\Http\Middleware\EnsureAccountReady;
use App\Modules\Core\Http\Middleware\SetLocale;
use App\Modules\Platform\Http\Middleware\ResolveCompany;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: fn () => \Illuminate\Support\Facades\Route::group([], __DIR__.'/../routes/devices.php'),
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // خلف وسيط Railway فقط: يُعرف منه عنوان الزائر واتصال https.
        if (env('RAILWAY_ENVIRONMENT_ID')) {
            $middleware->trustProxies(at: '*');
        }
        // خادم الشركة خلف وسيط https على الجهاز نفسه أو شبكته الداخلية
        if (env('ERP_BEHIND_PROXY')) {
            $middleware->trustProxies(at: ['127.0.0.1', '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16']);
        }
        // يُحدَّد الفرع قبل جلب أي سجل من الرابط، وإلا فُتح سجل فرع آخر.
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: EnsureAccountReady::class);
        // الشركة أولًا: قبل التحقق من المستخدم وقبل أي سجل
        $middleware->web(append: [\App\Modules\Core\Http\Middleware\RememberPagesOnly::class, ResolveCompany::class, SetLocale::class]);
        $middleware->prependToPriorityList(before: \Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests::class, prepend: ResolveCompany::class);
        $middleware->alias(['account' => EnsureAccountReady::class, 'throttle' => \App\Modules\Core\Http\Middleware\ThrottlePerRoute::class]);
        $middleware->redirectGuestsTo(fn ($request) => route($request->is('platform', 'platform/*') ? 'platform.login' : 'login'));
        $middleware->redirectUsersTo(fn ($request) => route($request->is('platform/*') ? 'platform.home' : 'home'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();

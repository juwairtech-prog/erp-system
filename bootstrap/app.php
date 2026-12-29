<?php

use App\Modules\Core\Http\Middleware\EnsureAccountReady;
use App\Modules\Core\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // خلف وسيط Railway فقط: يُعرف منه عنوان الزائر واتصال https.
        if (env('RAILWAY_ENVIRONMENT_ID')) {
            $middleware->trustProxies(at: '*');
        }
        // يُحدَّد الفرع قبل جلب أي سجل من الرابط، وإلا فُتح سجل فرع آخر.
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: EnsureAccountReady::class);
        $middleware->web(append: [SetLocale::class]);
        $middleware->alias(['account' => EnsureAccountReady::class]);
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('home'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();

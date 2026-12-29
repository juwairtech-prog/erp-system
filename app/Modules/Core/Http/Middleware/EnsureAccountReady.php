<?php

namespace App\Modules\Core\Http\Middleware;

use App\Modules\Core\Support\CurrentBranch;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** يتحقق من أن الحساب نشط، ويحدد الفرع الحالي، ويفرض تغيير كلمة المرور المؤقتة. */
class EnsureAccountReady
{
    public function __construct(private CurrentBranch $current) {}

    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        // من انتهت خدمته يتوقف دخوله بعد آخر يوم عمل
        $left = $user->employee?->left_on;
        if (! $user->is_active || ($left && $left->format('Y-m-d') < now()->format('Y-m-d'))) {
            Auth::logout();
            // يبقى الجهاز على شركته بعد الخروج
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['username' => __('هذا الحساب موقوف. راجع مدير النظام.')]);
        }

        $this->current->resolve($user, $request->session()->get('branch_id'));

        if ($user->must_change_password && ! $request->routeIs('password.*', 'logout')) {
            return redirect()->route('password.edit');
        }

        return $next($request);
    }
}

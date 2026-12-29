<?php

namespace App\Providers;

use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Role;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\CurrentBranch;
use App\Modules\Inventory\Models\Warehouse;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(CurrentBranch::class);
        // يقلل تعارض الأقفال عند حفظ مستخدمين كثيرين في اللحظة نفسها.
        config(['database.connections.mysql.isolation_level' => 'READ COMMITTED']);
    }

    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());
        View::share('labels', config('labels') + ['permissions' => array_merge(...array_values(config('erp.permissions')))]);
        Paginator::defaultView('partials.pagination');

        foreach (Role::allPermissions() as $permission) {
            Gate::define($permission, fn (User $user) => $user->hasPermission($permission));
        }

        // لكل فرع جديد مستودع جاهز
        Branch::created(fn (Branch $branch) => Warehouse::create(['branch_id' => $branch->id, 'name' => 'المستودع الرئيسي', 'is_active' => true]));

        Blade::directive('money', fn ($e) => "<?php echo number_format((float) ($e), 2); ?>");
        Blade::directive('qty', fn ($e) => "<?php echo rtrim(rtrim(number_format((float) ($e), 3), '0'), '.'); ?>");

        RateLimiter::for('login', fn (Request $r) => [
            Limit::perMinute(5)->by(mb_strtolower((string) $r->input('username')).'|'.$r->ip()),
            Limit::perMinute(30)->by($r->ip()),
        ]);
    }
}

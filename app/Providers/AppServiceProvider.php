<?php

namespace App\Providers;

use App\Modules\Accounting\Models\TaxRate;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Role;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\CurrentBranch;
use App\Modules\HR\Models\Employee;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Platform\Services\Tenancy;
use App\Modules\Purchasing\Models\Supplier;
use App\Modules\Sales\Models\Customer;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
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
        $this->app->scoped(Tenancy::class);
        $this->app->scoped(\App\Modules\Core\Services\Storage::class);
        // يقلل تعارض الأقفال عند حفظ مستخدمين كثيرين في اللحظة نفسها.
        config(['database.connections.mysql.isolation_level' => 'READ COMMITTED']);
        // الجلسات والذاكرة المؤقتة في القاعدة الأساسية دائمًا، لأنها تُقرأ قبل معرفة الشركة
        config(['session.connection' => 'mysql', 'cache.stores.database.connection' => 'mysql', 'cache.stores.database.lock_connection' => 'mysql']);
        $main = config('database.connections.mysql');
        config(['database.connections.platform' => ['database' => $main['database'].'_platform'] + $main]);
    }

    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());
        View::share('labels', config('labels') + ['permissions' => array_merge(...array_values(config('erp.permissions')))]);
        Paginator::defaultView('partials.pagination');

        foreach (Role::allPermissions() as $permission) {
            Gate::define($permission, fn (User $user) => $user->hasPermission($permission));
        }

        // أمين المستودع يفتح الاستلام والتسليم دون فواتيرهما وأسعارهما
        Gate::define('receipts.see', fn (User $user) => $user->hasPermission('purchases.view') || $user->hasPermission('purchases.receive'));
        // شاشات الموظف الشخصية. مدير النظام ليس موظفًا
        Gate::define('me.see', fn (User $user) => $user->employee !== null);
        Gate::define('work.offline', fn (User $user) => $user->hasPermission('sales.invoice') || $user->hasPermission('stock.count'));
        Gate::define('deliveries.see', fn (User $user) => $user->hasPermission('sales.view') || $user->hasPermission('sales.deliver'));

        // لكل فرع جديد مستودع جاهز ونسبة ضريبة أولى
        Branch::created(function (Branch $branch) {
            Warehouse::create(['branch_id' => $branch->id, 'name' => 'المستودع الرئيسي', 'is_active' => true]);
            TaxRate::create(['branch_id' => $branch->id, 'rate' => $branch->tax_rate, 'effective_date' => '2000-01-01']);
        });
        Relation::morphMap(['supplier' => Supplier::class, 'customer' => Customer::class, 'employee' => Employee::class]);

        Blade::directive('money', fn ($e) => "<?php echo number_format((float) ($e), 2); ?>");
        Blade::directive('qty', fn ($e) => "<?php echo rtrim(rtrim(number_format((float) ($e), 3), '0'), '.'); ?>");

        // بعدد المحاولات على الحساب نفسه، من أي عنوان
        RateLimiter::for('two-factor', fn (Request $r) => [Limit::perMinute(5)->by('2fa|'.$r->session()->get('platform_verify.id')), Limit::perMinute(20)->by($r->ip())]);
        RateLimiter::for('devices', fn (Request $r) => Limit::perMinute(240)->by($r->query('SN').'|'.$r->ip()));
        RateLimiter::for('login', fn (Request $r) => [
            Limit::perMinute(5)->by(mb_strtolower((string) $r->input('username')).'|'.$r->ip()),
            Limit::perMinute(30)->by($r->ip()),
        ]);
    }
}

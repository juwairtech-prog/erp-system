<?php

namespace Tests\Feature;

use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\InitialSetup;
use App\Modules\Platform\Http\Middleware\ResolveCompany;
use App\Modules\Platform\Models\Company;
use App\Modules\Platform\Models\PlatformAdmin;
use App\Modules\Platform\Services\Companies;
use App\Modules\Platform\Services\Tenancy;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** بلا معاملة اختبار، لأن كل شركة على اتصال وقاعدة مستقلين. */
class PlatformTest extends TestCase
{
    use DatabaseMigrations;

    private const BASE = ['business_type' => 'general', 'reporting_currency' => 'SAR', 'country_code' => 'SA', 'branch_name' => 'الأول', 'name' => 'admin', 'username' => 'admin'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-03-01 09:00');
        app(InitialSetup::class)->run(self::BASE + ['company_name' => 'الأساسية', 'password' => 'secret123']);
    }

    protected function tearDown(): void
    {
        DB::setDefaultConnection('mysql');
        foreach (Company::whereNotNull('database')->pluck('database') as $database) {
            $this->assertStringStartsWith('erp_test_c', $database);
            DB::connection('mysql')->getPdo()->exec("DROP DATABASE IF EXISTS `$database`");
        }
        parent::tearDown();
    }

    /** طلب جديد كأنه من متصفح آخر. */
    private function visitor(): static
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');
        $this->app->forgetScopedInstances();
        DB::setDefaultConnection('mysql');
        $this->defaultCookies = [];

        return $this;
    }

    private function platform(): static
    {
        $this->visitor();
        $admin = PlatformAdmin::first() ?? PlatformAdmin::create(['name' => 'p', 'username' => 'owner', 'password' => 'panel-secret-1']);

        return $this->actingAs($admin, 'platform');
    }

    private function make(string $code, array $extra = []): Company
    {
        $this->platform()->post('platform/companies', $extra + self::BASE + ['code' => $code, 'company_name' => "شركة $code", 'password' => 'temp12345', 'grace_days' => '7', 'months' => '12', 'amount' => '1200', 'amount_currency' => 'SAR'])->assertSessionHasNoErrors()->assertRedirectContains('platform/companies/');

        return Company::where('code', $code)->sole();
    }

    private function enter(string $code, string $password = 'temp12345')
    {
        $this->visitor()->get("c/$code")->assertRedirect(route('login'));

        return $this->post('login', ['username' => 'admin', 'password' => $password]);
    }

    public function test_each_company_has_isolated_data(): void
    {
        $x = $this->make('alnoor');
        $y = $this->make('alfajr');
        $this->assertNotSame($x->database, $y->database);
        $this->enter('alnoor')->assertRedirect(route('home'));
        $this->get('/')->assertRedirect(route('password.edit'));
        $this->put('password', ['current_password' => 'temp12345', 'password' => 'mine12345', 'password_confirmation' => 'mine12345'])->assertSessionHasNoErrors();
        $this->put('settings', ['company_name' => 'سر النور', 'business_type' => 'general', 'reporting_currency' => 'SAR'])->assertSessionHasNoErrors();
        $this->post('branches', ['number' => 2, 'name' => 'فرع النور', 'country_code' => 'SA', 'currency_code' => 'SAR', 'tax_rate' => '15', 'is_active' => 1])->assertSessionHasNoErrors();
        $this->get('branches')->assertOk()->assertSee('فرع النور');
        // لوحة الاشتراكات لا تظهر لشركة مشتركة
        $this->get('/')->assertOk()->assertDontSee('اشتراكات الشركات');
        $this->get('subscriptions')->assertNotFound();
        $this->get('platform')->assertRedirect(route('platform.login'));

        $this->enter('alfajr', 'mine12345')->assertSessionHasErrors('username');
        $this->enter('alfajr')->assertRedirect(route('home'));
        $tenancy = app(Tenancy::class);
        $names = fn () => [Setting::get('company_name'), Branch::count(), User::count()];
        $this->assertSame(['سر النور', 2, 1], $tenancy->run($x, $names));
        $this->assertSame(['شركة alfajr', 1, 1], $tenancy->run($y, $names));
        DB::setDefaultConnection('mysql');
        $this->assertSame(['الأساسية', 1, 1], $names());
    }

    public function test_session_never_moves_between_companies(): void
    {
        $this->make('alnoor');
        $this->enter('alnoor');
        $this->assertTrue(auth()->check());
        // رابط شركة أخرى يغلق الجلسة، رغم وجود مستخدم بالرقم نفسه فيها
        $this->get('c/main')->assertRedirect(route('login'));
        $this->app['auth']->forgetGuards();
        $this->get('/')->assertRedirect(route('login'));
        // جلسة قديمة بلا شركة مع كوكي شركة أخرى
        $this->visitor()->actingAs(User::first());
        $id = Company::where('code', 'alnoor')->value('id');
        $this->withSession(['login_web_'.sha1(\Illuminate\Auth\SessionGuard::class) => User::first()->id]);
        $this->app['auth']->forgetGuards();
        $this->withCookie(ResolveCompany::COOKIE, (string) $id)->get('/')->assertRedirect(route('login'));
        $this->visitor()->get('/')->assertRedirect(route('company.select'));
        $this->post('company', ['code' => 'nope'])->assertSessionHasErrors('code');
        $this->post('company', ['code' => ' ALNOOR '])->assertRedirect(route('login'));
    }

    public function test_expiry_grace_stop_and_renewal_open_by_date(): void
    {
        $c = $this->make('alnoor');
        $this->assertSame('2027-02-28', $c->ends_on->format('Y-m-d'));
        $this->enter('alnoor');
        $this->put('password', ['current_password' => 'temp12345', 'password' => 'mine12345', 'password_confirmation' => 'mine12345']);
        $users = fn () => app(Tenancy::class)->run($c, fn () => User::count());
        $see = function (string $date) {
            $this->travelTo("$date 09:00");
            $this->enter('alnoor', 'mine12345');

            return $this->get('/');
        };
        $see('2027-01-01')->assertOk()->assertDontSee('ينتهي اشتراككم');
        $see('2027-02-20')->assertOk()->assertSee('ينتهي اشتراككم');
        $see('2027-02-28')->assertOk();
        $see('2027-03-01')->assertOk()->assertSee('انتهى اشتراككم');
        $see('2027-03-07')->assertOk();
        // تتوقف في منتصف الجلسة أيضًا، بلا تسجيل خروج
        $this->travelTo('2027-03-08 09:00');
        DB::connection('platform')->table('platform_settings')->insert(['key' => 'support', 'value' => 'واتساب 0500']);
        $this->get('/')->assertForbidden()->assertSee('النظام متوقف')->assertSee('واتساب 0500');
        $this->post('login', ['username' => 'admin', 'password' => 'mine12345'])->assertForbidden();
        $this->assertSame(1, $users());

        $this->platform()->post("platform/companies/{$c->id}/renew", ['months' => '12', 'amount' => '1500', 'amount_currency' => 'SAR'])->assertSessionHasNoErrors();
        // مغلقة: تبدأ من يوم التجديد
        $this->assertSame('2028-03-07', $c->fresh()->ends_on->format('Y-m-d'));
        $see('2027-03-08')->assertOk();
        $this->platform()->post("platform/companies/{$c->id}/renew", ['months' => '1']);
        $this->assertSame('2028-04-07', $c->fresh()->ends_on->format('Y-m-d'));
    }

    public function test_suspend_resume_and_password_reset(): void
    {
        $c = $this->make('alnoor');
        $this->platform()->post("platform/companies/{$c->id}/suspend", ['note' => 'x'])->assertSessionHasNoErrors();
        $this->visitor()->get('c/alnoor');
        $this->get('login')->assertForbidden()->assertSee('بياناتكم كاملة');
        $this->platform()->post("platform/companies/{$c->id}/resume");
        $this->enter('alnoor')->assertRedirect(route('home'));
        $this->platform()->post("platform/companies/{$c->id}/password", ['password' => 'again12345'])->assertSessionHasNoErrors();
        $this->enter('alnoor')->assertSessionHasErrors('username');
        $this->enter('alnoor', 'again12345')->assertRedirect(route('home'));
        // تجديد شركة موقوفة يفتحها
        $this->platform()->post("platform/companies/{$c->id}/suspend");
        $this->post("platform/companies/{$c->id}/renew", ['months' => '3']);
        $this->assertTrue($c->fresh()->isOpen());
        // الشركة الأساسية لا توقف
        $main = Company::where('code', 'main')->sole();
        $this->post("platform/companies/{$main->id}/suspend")->assertNotFound();
        $this->get("platform/companies/{$c->id}")->assertOk()->assertSee('1,200.00');
    }

    public function test_plan_limits(): void
    {
        $this->make('alnoor', ['max_users' => '1', 'max_branches' => '1']);
        $this->enter('alnoor');
        $this->put('password', ['current_password' => 'temp12345', 'password' => 'mine12345', 'password_confirmation' => 'mine12345']);
        $branch = ['number' => 2, 'name' => 'ثان', 'country_code' => 'SA', 'currency_code' => 'SAR', 'tax_rate' => '15'];
        $this->post('branches', $branch + ['is_active' => 1])->assertSessionHasErrors('is_active');
        $this->post('branches', $branch)->assertSessionHasNoErrors();
        $user = ['name' => 'n', 'username' => 'second', 'role_id' => 1, 'password' => 'temp12345'];
        $this->post('users', $user + ['is_active' => 1])->assertSessionHasErrors('is_active');
        $this->assertSame(1, User::count());
        $this->post('users', $user)->assertSessionHasNoErrors();
    }

    public function test_failed_creation_leaves_nothing_and_updates_reach_all(): void
    {
        $before = count(DB::select("SHOW DATABASES LIKE 'erp\\_test\\_c%'"));
        $bad = self::BASE + ['code' => 'bad', 'company_name' => 'x', 'password' => 'temp12345', 'grace_days' => 7];
        $by = PlatformAdmin::create(['name' => 'p', 'username' => 'owner', 'password' => 'panel-secret-1']);
        try {
            app(Companies::class)->create($by, ['country_code' => 'ZZ'] + $bad);
            $this->fail();
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            $this->assertSame([$before, 1], [count(DB::select("SHOW DATABASES LIKE 'erp\\_test\\_c%'")), Company::count()]);
        }
        $this->make('alnoor');
        $this->platform()->post('platform/companies', ['code' => 'alnoor'] + $bad)->assertSessionHasErrors('code');
        $this->post('platform/companies', ['code' => 'Bad_Code'] + $bad)->assertSessionHasErrors('code');
        $this->assertSame(['main', 'alnoor'], app(Companies::class)->migrateAll());
    }

    public function test_only_owner_admin_opens_panel_account(): void
    {
        $this->visitor()->actingAs(User::first())->get('subscriptions')->assertOk();
        $data = ['username' => 'owner', 'password' => 'panel-secret-1', 'password_confirmation' => 'panel-secret-1'];
        $this->post('subscriptions', $data + ['current_password' => 'no'])->assertSessionHasErrors('current_password');
        $this->post('subscriptions', $data + ['current_password' => 'secret123'])->assertRedirect(route('platform.login'));
        $this->visitor()->post('platform/login', ['username' => 'owner', 'password' => 'secret123'])->assertSessionHasErrors('username');
        $this->post('platform/login', ['username' => 'owner', 'password' => 'panel-secret-1'])->assertRedirect(route('platform.home'));
        $c = $this->make('alnoor');
        foreach (['ar', 'en'] as $locale) {
            $this->platform()->withSession(['locale' => $locale]);
            foreach (['platform', 'platform/companies/create', "platform/companies/{$c->id}", "platform/companies/{$c->id}/edit", 'company'] as $page) {
                $html = $this->get($page)->assertOk()->getContent();
                if ($locale === 'en') {
                    $text = html_entity_decode(strip_tags(preg_replace('~<script.*?</script>~s', '', $html)));
                    $this->assertDoesNotMatchRegularExpression('/[\x{0621}-\x{064A}]/u', str_replace(['شركة alnoor', 'الأساسية', 'العربية'], '', $text), $page);
                }
            }
        }
    }
}

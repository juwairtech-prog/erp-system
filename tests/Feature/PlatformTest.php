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
use App\Modules\Platform\Services\Offsite;
use App\Modules\Platform\Services\Tenancy;
use App\Modules\Platform\Support\Changelog;
use App\Modules\Platform\Support\Design;
use Illuminate\Http\UploadedFile;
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
        $admin = PlatformAdmin::first() ?? PlatformAdmin::create(['name' => 'p', 'username' => 'owner', 'password' => 'panel-secret-1'])->fresh();

        return $this->actingAs($admin, 'platform');
    }

    private function make(string $code, array $extra = []): Company
    {
        $this->platform()->post('platform/companies', $extra + self::BASE + Design::DEFAULT + ['code' => $code, 'company_name' => "شركة $code", 'password' => 'temp12345', 'grace_days' => '7', 'months' => '12', 'amount' => '1200', 'amount_currency' => 'SAR'])->assertSessionHasNoErrors()->assertRedirectContains('platform/companies/');

        return Company::where('code', $code)->sole();
    }

    /** شركة غيّر مديرها كلمة المرور المؤقتة. */
    private function settled(string $code): Company
    {
        return tap($this->make($code), fn ($c) => app(Tenancy::class)->run($c, fn () => User::query()->update(['must_change_password' => false])));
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
        $by = PlatformAdmin::create(['name' => 'p', 'username' => 'owner', 'password' => 'panel-secret-1'])->fresh();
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

    public function test_portal_is_separate_from_every_company(): void
    {
        // مدير نظام الشركة لا يصل إلى البوابة، ولا رابط لها في نظامه
        $this->visitor()->actingAs(User::first())->get('subscriptions')->assertNotFound();
        $this->get('settings')->assertOk()->assertDontSee('/platform');
        $this->get('platform')->assertRedirect(route('platform.login'));
        $data = ['username' => 'owner', 'password' => 'panel-secret-1', 'password_confirmation' => 'panel-secret-1'];
        config(['erp.setup_key' => null]);
        $this->visitor()->post('platform/setup', $data + ['setup_key' => 'x'])->assertSessionHasErrors('setup_key');
        config(['erp.setup_key' => 'server-key']);
        $this->post('platform/setup', $data + ['setup_key' => 'no'])->assertSessionHasErrors('setup_key');
        $this->post('platform/setup', $data + ['setup_key' => 'server-key'])->assertRedirect(route('platform.login'));
        $this->visitor()->post('platform/login', ['username' => 'owner', 'password' => 'secret123'])->assertSessionHasErrors('username');
        $this->post('platform/login', ['username' => 'owner', 'password' => 'panel-secret-1'])->assertRedirect(route('platform.home'));
        $c = $this->make('alnoor');
        foreach (['ar', 'en'] as $locale) {
            $this->platform()->withSession(['locale' => $locale]);
            foreach (['platform', 'platform/companies/create', "platform/companies/{$c->id}", "platform/companies/{$c->id}/edit", 'platform/requests', 'platform/account', 'platform/setup', 'company'] as $page) {
                $html = $this->get($page)->assertOk()->getContent();
                if ($locale === 'en') {
                    $text = html_entity_decode(strip_tags(preg_replace('~<script.*?</script>~s', '', $html)));
                    $this->assertDoesNotMatchRegularExpression('/[\x{0621}-\x{064A}]/u', str_replace(['شركة alnoor', 'الأساسية', 'العربية'], '', $text), $page);
                }
            }
        }
    }

    public function test_company_asks_provider_and_reads_the_reply(): void
    {
        $x = $this->settled('alnoor');
        $y = $this->settled('alfajr');
        $this->enter('alnoor');
        $this->get('subscription')->assertOk();
        $this->post('subscription', ['type' => 'renew', 'contact' => '0500000000', 'body' => 'نريد التجديد سنة'])->assertSessionHasNoErrors();
        $r = \App\Modules\Platform\Models\CompanyRequest::sole();
        $this->assertSame($x->id, $r->company_id);
        $this->platform()->get('platform/requests')->assertOk()->assertSee('نريد التجديد سنة');
        $this->post("platform/requests/{$r->id}/reply", ['reply' => 'تم التجديد'])->assertSessionHasNoErrors();
        $this->enter('alnoor');
        $this->get('subscription')->assertSee('تم التجديد');
        $this->enter('alfajr');
        $this->get('subscription')->assertOk()->assertDontSee('نريد التجديد سنة');
        $this->assertNotNull($y);
    }

    /** بصمة جهاز شركة تصل إلى قاعدتها وحدها، حتى وهي موقوفة، ولا تأخذ شركة جهاز غيرها. */
    public function test_device_belongs_to_one_company(): void
    {
        $x = $this->settled('alnoor');
        $this->settled('alfajr');
        foreach (['alnoor' => true, 'alfajr' => false] as $code => $ok) {
            $this->enter($code);
            $branch = app(Tenancy::class)->run(Company::where('code', $code)->sole(), fn () => Branch::value('id'));
            $this->post('current-branch', ['branch_id' => $branch]);
            $r = $this->post('attendance/devices', ['branch_id' => $branch, 'name' => 'd', 'serial' => 'SER12345']);
            $ok ? $r->assertSessionHasNoErrors() : $r->assertSessionHasErrors('serial');
        }
        $this->platform()->post("platform/companies/{$x->id}/suspend");
        $this->visitor()->call('POST', 'iclock/cdata?SN=SER12345&table=ATTLOG', [], [], [], ['CONTENT_TYPE' => 'text/plain'], "7\t2026-02-28 08:00:00\t0\n")->assertOk();
        $count = fn ($c) => app(Tenancy::class)->run($c, fn () => DB::table('attendance_punches')->count());
        $this->assertSame([1, 0], [$count($x), $count(Company::where('code', 'alfajr')->sole())]);
    }

    public function test_nightly_backup_covers_each_company_that_chose_it(): void
    {
        $dir = sys_get_temp_dir().'/erp-night-'.bin2hex(random_bytes(4));
        config(['erp.files_path' => $dir]);
        $x = $this->settled('alnoor');
        $this->settled('alfajr');
        app(Tenancy::class)->run($x, fn () => Setting::put('backup_target', 'server'));
        $this->visitor()->artisan('erp:nightly-backup')->assertSuccessful();
        $files = glob("$dir/company-*/backups/*.gz");
        $this->assertCount(1, $files);
        $this->assertStringContainsString("company-{$x->id}/", $files[0]);
        \Illuminate\Support\Facades\File::deleteDirectory($dir);
    }

    public function test_portal_second_step(): void
    {
        $this->assertSame('287082', \App\Modules\Platform\Services\TwoFactor::code('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', 1));
        $this->platform();
        $admin = PlatformAdmin::sole();
        $now = fn () => \App\Modules\Platform\Services\TwoFactor::code($admin->fresh()->twoFactorSecret(), intdiv(now()->timestamp, 30));
        $this->post('platform/two-factor', ['two_factor_password' => 'no'])->assertSessionHasErrors('two_factor_password');
        $this->post('platform/two-factor', ['two_factor_password' => 'panel-secret-1'])->assertSessionHasNoErrors();
        // لا يُطلب الرمز قبل تأكيده، حتى لا يُقفل الحساب على صاحبه
        $this->assertFalse($admin->fresh()->hasTwoFactor());
        $this->get('platform/account')->assertOk()->assertSee('data:image/svg+xml', false);
        $this->put('platform/two-factor', ['code' => '000000'])->assertSessionHasErrors('code');
        $codes = $this->put('platform/two-factor', ['code' => $used = $now()])->assertSessionHasNoErrors()->getSession()->get('recovery');
        $this->assertCount(8, $codes);
        $this->assertTrue($admin->fresh()->hasTwoFactor());

        $login = ['username' => 'owner', 'password' => 'panel-secret-1'];
        $this->visitor()->post('platform/login', $login)->assertRedirect(route('platform.verify'));
        $this->assertGuest('platform');
        $this->get('platform')->assertRedirect(route('platform.login'));
        // الرمز نفسه لا يُقبل مرتين
        $this->post('platform/verify', ['code' => $used])->assertSessionHasErrors('code');
        $this->travel(31)->seconds();
        $this->post('platform/verify', ['code' => $now()])->assertRedirect(route('platform.home'));
        $this->assertAuthenticated('platform');

        foreach ([true, false] as $first) {
            $this->travel(2)->minutes();
            $this->visitor()->post('platform/login', $login);
            $r = $this->post('platform/verify', ['code' => strtolower($codes[0])]);
            $first ? $r->assertRedirect(route('platform.home')) : $r->assertSessionHasErrors('code');
        }
        // المهلة 5 دقائق، والتخمين محدود
        $this->travel(6)->minutes();
        $this->post('platform/verify', ['code' => $now()])->assertRedirect(route('platform.login'));
        $this->visitor()->post('platform/login', $login);
        foreach (range(1, 5) as $i) {
            $this->post('platform/verify', ['code' => '111111']);
        }
        $this->post('platform/verify', ['code' => $now()])->assertTooManyRequests();
        // استعادة صاحب الخادم توقف الرمز
        config(['erp.setup_key' => 'server-key']);
        $this->visitor()->post('platform/setup', ['setup_key' => 'server-key', 'password_confirmation' => 'panel-secret-1'] + $login)->assertSessionHasNoErrors();
        $this->assertFalse($admin->fresh()->hasTwoFactor());
    }

    public function test_login_page_and_app_carry_the_company_identity(): void
    {
        $x = $this->settled('alnoor');
        $this->make('alfajr');
        $this->visitor()->get('c/alnoor');
        // لا رابط لشركات أخرى، لا في الدخول ولا عند التوقف
        $this->get('login')->assertOk()->assertSee('شركة alnoor')->assertDontSee(route('company.select'))->assertDontSee('شركة أخرى');
        $this->get('c/alnoor/app.webmanifest')->assertOk()->assertJsonPath('name', 'شركة alnoor')->assertJsonPath('icons.0.src', '/icons/icon-192.png');
        $this->enter('alnoor');
        $this->put('settings', ['company_name' => 'النور', 'business_type' => 'general', 'reporting_currency' => 'SAR', 'logo' => \Illuminate\Http\UploadedFile::fake()->image('l.png', 400, 100)])->assertSessionHasNoErrors();
        $this->visitor();
        $src = $this->get('c/alnoor/app.webmanifest')->assertJsonPath('name', 'النور')->json('icons');
        foreach ([192, 512, 512] as $i => $size) {
            $png = $this->get($src[$i]['src'])->assertOk()->assertHeader('Content-Type', 'image/png')->getContent();
            $this->assertSame([$size, $size], array_slice(getimagesizefromstring($png), 0, 2));
        }
        $this->get('c/alfajr/icon/192')->assertNotFound();
        $this->get('c/none/app.webmanifest')->assertNotFound();
        $this->platform()->post("platform/companies/{$x->id}/suspend");
        $this->visitor()->get('c/alnoor');
        $this->get('login')->assertForbidden()->assertSee('النور')->assertDontSee(route('company.select'));
    }

    public function test_whole_system_moves_to_another_host(): void
    {
        $dir = sys_get_temp_dir().'/erp-mv-'.bin2hex(random_bytes(4));
        config(['erp.files_path' => "$dir/a"]);
        $c = $this->settled('alnoor');
        mkdir("$dir/a/company-$c->id/files/2026-03", 0770, true);
        file_put_contents("$dir/a/company-$c->id/files/2026-03/abc", 'مرفق');
        app(Tenancy::class)->run($c, fn () => \App\Modules\Core\Support\Secret::put('s3_secret', 'سر'));
        $d = ['current_password' => 'panel-secret-1', 'file_password' => 'long-move-password', 'file_password_confirmation' => 'long-move-password'];
        $this->visitor()->post('platform/offsite/export', $d)->assertRedirect(route('platform.login'));
        $this->platform()->post('platform/offsite/export', ['current_password' => 'x'] + $d)->assertSessionHasErrors('current_password');
        $this->post('platform/offsite/export', ['file_password' => 'short', 'file_password_confirmation' => 'short'] + $d)->assertSessionHasErrors('file_password');
        $file = $this->post('platform/offsite/export', $d)->assertOk()->baseResponse->getFile()->getPathname();
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($file));
        $this->assertFalse($zip->getFromName('manifest.json'));
        $this->assertSame(5, $zip->numFiles);
        $zip->close();

        // على الاستضافة الجديدة: بادئة أخرى ومجلد آخر
        config(['erp.files_path' => "$dir/b", 'erp.company_database_prefix' => 'erp_test_cnew']);
        $transfer = app(\App\Modules\Platform\Services\Transfer::class);
        $this->assertFalse($transfer->isEmpty());
        try {
            $transfer->import($file, 'wrong-password-1');
            $this->fail();
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Wrong password', $e->getMessage());
        }
        $this->assertSame($c->database, $c->fresh()->database);
        $old = $c->database;
        app(Tenancy::class)->run($c, fn () => User::query()->update(['name' => 'تغيّر بعد التنزيل']));
        $r = $transfer->import($file, 'long-move-password');
        DB::connection('mysql')->statement("DROP DATABASE `$old`");
        $this->assertSame([['main', 'alnoor'], 1, config('app.key')], [$r['companies'], $r['files'], $r['key']]);
        $c = $c->fresh();
        $this->assertSame('erp_test_cnew'.$c->id, $c->database);
        $this->assertSame('مرفق', file_get_contents("$dir/b/company-$c->id/files/2026-03/abc"));
        app(Tenancy::class)->run($c, function () {
            $this->assertNotSame('تغيّر بعد التنزيل', User::first()->name);
            $this->assertSame('سر', \App\Modules\Core\Support\Secret::get('s3_secret'));
        });
        $this->enter('alnoor')->assertRedirect();
        $this->assertAuthenticated();
        unlink($file);
        exec('rm -rf '.escapeshellarg($dir));
    }

    public function test_offsite_copy_is_encrypted_and_can_be_restored(): void
    {
        $dir = sys_get_temp_dir().'/erp-off-'.bin2hex(random_bytes(4));
        config(['erp.files_path' => $dir]);
        $this->settled('alnoor');
        $files = [];
        \Illuminate\Support\Facades\Http::fake(function ($r) use (&$files) {
            $path = parse_url($r->url(), PHP_URL_PATH);
            if ($r->method() === 'PUT') {
                $files[$path] = $r->body();
            } elseif ($r->method() === 'DELETE') {
                unset($files[$path]);

                return \Illuminate\Support\Facades\Http::response('', 204);
            } elseif ($r->method() === 'GET') {
                return isset($files[$path]) ? \Illuminate\Support\Facades\Http::response($files[$path]) : \Illuminate\Support\Facades\Http::response('', 404);
            }

            return \Illuminate\Support\Facades\Http::response('', 201);
        });
        $this->visitor()->get('platform/offsite')->assertRedirect(route('platform.login'));
        $this->platform()->get('platform')->assertOk()->assertSee('لا توجد نسخة من بيانات الشركات خارج هذا الخادم.');
        $this->post('platform/offsite/run')->assertNotFound();
        $set = ['disk' => 'webdav', 'webdav_url' => 'https://93.184.216.34/dav', 'webdav_user' => 'u', 'webdav_password' => 'secret-dav', 'keep' => '3'];
        $this->put('platform/offsite', $set + ['password' => 'short', 'password_confirmation' => 'short'])->assertSessionHasErrors('password');
        $this->put('platform/offsite', $set + ['password' => 'long-seal-password', 'password_confirmation' => 'long-seal-password'])->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('long-seal', DB::connection('platform')->table('platform_settings')->where('key', 'offsite_password')->value('value'));
        $this->get('platform/offsite')->assertOk()->assertDontSee('long-seal')->assertDontSee('secret-dav');
        $this->post('platform/offsite/test')->assertSessionHasNoErrors();
        $this->assertSame([], $files);

        mkdir("$dir/company-1/files/2026-03", 0770, true);
        file_put_contents("$dir/company-1/files/2026-03/abc", 'مرفق');
        $this->post('platform/offsite/run')->assertSessionHasNoErrors();
        $names = array_keys($files);
        $this->assertCount(4, $names);
        $main = collect($names)->first(fn ($n) => str_ends_with($n, '/main.sql.gz.enc'));
        $this->assertStringNotContainsString('erp backup', $files[$main]);
        $plain = Offsite::decrypt($files[$main], 'long-seal-password');
        $this->assertStringContainsString('-- end of backup', gzdecode($plain));
        // تُفك بأداة openssl وحدها، كما تقول الصفحة
        file_put_contents("$dir/x.enc", $files[$main]);
        exec('openssl enc -d -aes-256-cbc -pbkdf2 -iter 200000 -md sha256 -pass pass:long-seal-password -in '.escapeshellarg("$dir/x.enc").' -out '.escapeshellarg("$dir/x.gz").' 2>&1', $out, $code);
        $this->assertSame([0, $plain], [$code, file_get_contents("$dir/x.gz")]);

        // المرفق لا يُرفع مرتين، ويعود إن ضاع من الخادم، ولا تبقى إلا آخر ثلاث نسخ
        for ($i = 1; $i <= 3; $i++) {
            $this->travel(1)->days();
            $this->artisan('erp:offsite')->assertSuccessful();
        }
        $this->assertCount(10, $files);
        $this->assertArrayNotHasKey($main, $files);
        unlink("$dir/company-1/files/2026-03/abc");
        $this->artisan('erp:offsite-files')->assertSuccessful();
        $this->assertSame('مرفق', file_get_contents("$dir/company-1/files/2026-03/abc"));
        DB::connection('platform')->table('offsite_runs')->delete();
        DB::connection('platform')->table('offsite_files')->delete();
        \Illuminate\Support\Facades\File::deleteDirectory($dir);
    }

    public function test_version_page_and_update_request_on_own_server(): void
    {
        $dir = sys_get_temp_dir().'/erp-up-'.bin2hex(random_bytes(4));
        mkdir($dir);
        $now = Changelog::current();
        $this->visitor()->getJson('version.json')->assertOk()->assertJsonPath('version', $now);
        $this->enter('main', 'secret123');
        $this->get('updates')->assertOk()->assertSee($now)->assertDontSee('البحث عن تحديث');
        $this->post('updates/check')->assertForbidden();
        $this->post('updates', ['current_password' => 'secret123'])->assertForbidden();

        config(['erp.update_dir' => $dir, 'erp.update_url' => 'https://93.184.216.34/version.json']);
        \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::sequence()->push(['version' => $now, 'notes' => []])->push(['version' => '99.1.0; rm -rf /'])->push(['version' => '99.1.0', 'date' => '2027-01-01', 'notes' => ['<b>x</b>']])->push(['version' => '99.1.0'])->push(['version' => '99.1.0'])]);
        $this->post('updates', ['current_password' => 'no'])->assertSessionHasErrors('current_password');
        $this->post('updates', ['current_password' => 'secret123'])->assertSessionHasErrors('update');
        $this->post('updates', ['current_password' => 'secret123'])->assertSessionHasErrors('update');
        $this->assertFileDoesNotExist("$dir/request");
        $this->from('updates')->followingRedirects()->post('updates/check')->assertOk()->assertSee('99.1.0')->assertDontSee('<b>x</b>', false);
        $this->post('updates', ['current_password' => 'secret123'])->assertSessionHasNoErrors();
        $this->assertSame('99.1.0', file_get_contents("$dir/request"));
        $this->post('updates', ['current_password' => 'secret123'])->assertSessionHasErrors('update');
        unlink("$dir/request");
        foreach (['done', 'rolled_back', 'stopped', 'running'] as $state) {
            file_put_contents("$dir/status.json", json_encode(['state' => $state, 'version' => '99.1.0', 'step' => 'x']));
            $this->get('updates')->assertOk()->assertSee($state === 'running' ? 'التحديث يعمل الآن' : '99.1.0');
        }
        \Illuminate\Support\Facades\File::deleteDirectory($dir);
    }

    public function test_databases_are_copied_before_a_new_version(): void
    {
        $dir = sys_get_temp_dir().'/erp-snap-'.bin2hex(random_bytes(4));
        config(['erp.files_path' => $dir]);
        $this->settled('alnoor');
        DB::connection('platform')->table('platform_settings')->where('key', 'version')->delete();
        $this->visitor()->artisan('erp:before-update')->assertSuccessful();
        $files = collect(glob("$dir/before-update/*/*.gz"))->mapWithKeys(fn ($f) => [basename($f, '.sql.gz') => gzdecode(file_get_contents($f))]);
        $this->assertSame(['alnoor', 'main', 'platform'], $files->keys()->sort()->values()->all());
        $this->assertStringContainsString('INSERT INTO `companies`', $files['platform']);
        app(\App\Modules\Platform\Services\Updates::class)->record();
        $this->artisan('erp:before-update')->assertSuccessful();
        $this->assertCount(1, glob("$dir/before-update/*"));
        \Illuminate\Support\Facades\File::deleteDirectory($dir);
    }

    public function test_each_company_has_its_own_design(): void
    {
        $x = $this->make('alnoor', ['brand' => '#ffd400', 'side' => '#ffffff', 'font' => 'cairo', 'corners' => 'round', 'login' => 'center', 'card' => 'wide'] + Design::DEFAULT);
        $this->visitor()->get('c/alnoor');
        $this->get('login')->assertOk()->assertSee('--color-brand:#ffd400', false)->assertSee('guest-center')->assertSee('font-sans:cairo', false);
        $this->visitor()->get('c/main');
        $this->get('login')->assertOk()->assertSee('--color-brand:#1d379f', false)->assertDontSee('guest-center');

        // خط مرفوع: يُعرف من محتواه، ولا يُحذف وهو مستخدم
        $font = 'wOF2'.str_repeat('x', 500);
        $up = fn ($c, $extra = []) => $this->post('platform/fonts', $extra + ['name' => 'خطنا', 'regular' => UploadedFile::fake()->createWithContent('f.woff2', $c), 'allowed' => 1]);
        $this->platform();
        $up('<script>')->assertSessionHasErrors('regular');
        $up($font, ['allowed' => 0])->assertSessionHasErrors('allowed');
        $up($font)->assertSessionHasNoErrors();
        $id = DB::connection('platform')->table('platform_fonts')->value('id');
        $good = ['font' => "font-$id", 'theme' => 'dark', 'document' => 'color'] + Design::DEFAULT;
        $this->put("platform/companies/{$x->id}/design", ['brand' => 'red;}'] + $good)->assertSessionHasErrors('brand');
        $this->put("platform/companies/{$x->id}/design", ['font' => 'font-999'] + $good)->assertSessionHasErrors('font');
        $this->put("platform/companies/{$x->id}/design", $good + ['save_as' => 'قالبي'])->assertSessionHasNoErrors();
        $this->delete("platform/fonts/$id")->assertSessionHasErrors('font');
        foreach (['platform/designs', "platform/companies/{$x->id}/design", 'platform/companies/create', "platform/companies/{$x->id}"] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('platform/designs')->assertSee('قالبي')->assertSee('خطنا');
        $this->visitor()->get('c/alnoor');
        $this->get('login')->assertSee("url(/fonts/own/$id-regular)", false)->assertSee("t ||= 'dark'", false);
        $this->assertSame($font, $this->get("fonts/own/$id-regular")->assertOk()->assertHeader('Content-Type', 'font/woff2')->getContent());
        $this->get("fonts/own/$id-bold")->assertNotFound();

        $this->visitor()->get('platform/designs')->assertRedirect(route('platform.login'));
        $this->platform()->put("platform/companies/{$x->id}/design", Design::DEFAULT);
        $this->delete("platform/fonts/$id")->assertSessionHasNoErrors();
        DB::connection('platform')->table('platform_designs')->delete();
    }

    public function test_design_colors_stay_readable(): void
    {
        foreach (['#ffd400', '#ffffff', '#000000', '#777777', '#1d379f', '#00ff88'] as $brand) {
            foreach (['#0a1152', '#ffffff', '#888888'] as $side) {
                preg_match_all('/--color-([a-z-]+):(#[0-9a-f]{6})/', Design::css(['brand' => $brand, 'side' => $side] + Design::DEFAULT), $m);
                foreach (array_chunk($m[1], intdiv(count($m[1]), 2)) as $i => $names) {
                    $v = array_combine($names, array_chunk($m[2], count($names))[$i]);
                    $page = $i ? '#172033' : '#f3f5f8';
                    foreach ([['on-brand', $v['brand']], ['accent', $page], ['heading', $page], ['side-text', $v['side']]] as [$name, $on]) {
                        $this->assertGreaterThanOrEqual(4.4, Design::contrast($v[$name], $on), "$brand $side $name $i");
                    }
                }
            }
        }
    }
}

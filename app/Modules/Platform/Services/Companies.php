<?php

namespace App\Modules\Platform\Services;

use App\Modules\Core\Models\User;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Services\InitialSetup;
use App\Modules\Platform\Models\Company;
use App\Modules\Platform\Models\PlatformAdmin;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Throwable;

/** إنشاء الشركات وتجديد اشتراكاتها وإيقافها. */
class Companies
{
    public const PERIODS = ['12' => 'سنة', '6' => '6 أشهر', '3' => '3 أشهر', '1' => 'شهر'];

    public function __construct(private Tenancy $tenancy, private InitialSetup $setup) {}

    /** يجهّز قاعدة المزود ويحدّث جداول كل الشركات. يعمل عند كل نشر. @return list<string> */
    public function migrateAll(): array
    {
        $this->createDatabase(config('database.connections.platform.database'));
        $this->migrate('platform', 'database/platform');
        $this->migrate('mysql');
        if (! Company::whereNull('database')->exists()) {
            $name = Schema::connection('mysql')->hasTable('settings') ? DB::connection('mysql')->table('settings')->where('key', 'company_name')->value('value') : null;
            Company::create(['code' => 'main', 'name' => $name ?: 'الشركة الأساسية', 'database' => null, 'is_ready' => true]);
        }
        $done = ['main'];
        foreach (Company::whereNotNull('database')->where('is_ready', true)->orderBy('id')->get() as $company) {
            $this->tenancy->run($company, fn () => $this->migrate('tenant'));
            $done[] = $company->code;
        }

        return $done;
    }

    public function create(PlatformAdmin $by, array $data): Company
    {
        $company = Company::create(collect($data)->only('code', 'contact_name', 'contact_phone', 'notes', 'grace_days', 'max_users', 'max_branches', 'design')->all() + ['name' => $data['company_name'], 'is_ready' => false]);
        $made = false;
        try {
            [$database, $made] = $this->newDatabase($company->id);
            $company->database = $database;
            $this->tenancy->run($company, function () use ($data) {
                $this->migrate('tenant');
                $this->setup->run($data, mustChangePassword: true);
            });
            $today = CarbonImmutable::today();
            $end = ($data['months'] ?? null) ? $this->end($today, (int) $data['months']) : null;
            $company->fill(['is_ready' => true, 'ends_on' => $end])->save();
            $this->log($company, $by, 'created', ['from_date' => $today, 'to_date' => $end, 'amount' => $data['amount'] ?? null, 'currency_code' => ($data['amount'] ?? null) ? $data['amount_currency'] : null]);

            return $company;
        } catch (Throwable $e) {
            // لا تُحذف إلا قاعدة أُنشئت في هذه المحاولة نفسها
            if ($made) {
                DB::purge('tenant');
                DB::connection('platform')->statement("DROP DATABASE `$database`");
            }
            Company::whereKey($company->id)->delete();
            throw $e;
        }
    }

    /** المدة الجديدة تبدأ بعد نهاية الحالية. وإن كانت الشركة مغلقة، فمن اليوم. التجديد يرفع الإيقاف أيضًا. */
    public function renew(PlatformAdmin $by, Company $company, int $months, ?string $amount, ?string $currency, ?string $note): Company
    {
        return DB::connection('platform')->transaction(function () use ($by, $company, $months, $amount, $currency, $note) {
            $company = Company::query()->lockForUpdate()->findOrFail($company->id);
            $today = CarbonImmutable::today();
            $continues = $company->ends_on !== null && $company->daysLeft() >= -$company->grace_days;
            $start = $continues ? $company->ends_on->addDay() : $today;
            $end = $this->end($start, $months);
            $company->update(['ends_on' => $end, 'suspended_at' => null]);
            $this->log($company, $by, 'renewed', ['from_date' => $start, 'to_date' => $end, 'amount' => $amount, 'currency_code' => $amount ? $currency : null, 'note' => $note]);

            return $company;
        });
    }

    public function suspend(PlatformAdmin $by, Company $company, ?string $note): void
    {
        abort_if($company->isOwner(), 403);
        if (! $company->suspended_at) {
            $company->update(['suspended_at' => now()]);
            $this->log($company, $by, 'suspended', ['note' => $note]);
        }
    }

    public function resume(PlatformAdmin $by, Company $company): void
    {
        if ($company->suspended_at) {
            $company->update(['suspended_at' => null]);
            $this->log($company, $by, 'resumed');
        }
    }

    /** كلمة مرور مؤقتة لأول مدير نظام في الشركة، يغيرها عند الدخول. @return string اسم المستخدم */
    public function resetAdmin(PlatformAdmin $by, Company $company, string $password): string
    {
        $username = $this->tenancy->run($company, function () use ($password) {
            $user = User::whereHas('role', fn ($q) => $q->where('is_system', true))->orderByDesc('is_active')->orderBy('id')->firstOrFail();
            $user->forceFill(['password' => $password, 'must_change_password' => true, 'is_active' => true, 'remember_token' => null])->save();
            AuditLogger::log('password_reset', $user);

            return $user->username;
        });
        $this->log($company, $by, 'password_reset');

        return $username;
    }

    public function log(Company $company, PlatformAdmin $by, string $type, array $extra = []): void
    {
        $company->events()->create(['type' => $type, 'platform_admin_id' => $by->id] + $extra);
    }

    private function end(CarbonImmutable $start, int $months): CarbonImmutable
    {
        return $start->addMonthsNoOverflow($months)->subDay();
    }

    private function migrate(string $connection, ?string $path = null): void
    {
        Artisan::call('migrate', ['--database' => $connection, '--force' => true] + ($path ? ['--path' => $path] : []));
    }

    /**
     * قاعدة لشركة جديدة. في الاستضافات العادية لا يُسمح للنظام بإنشاء القواعد،
     * فيأخذ قاعدة فارغة أنشأها صاحب الاستضافة من لوحته ويبدأ اسمها بالبادئة نفسها.
     *
     * @return array{string, bool} الاسم، وهل أنشأها النظام الآن
     */
    public function newDatabase(int $id): array
    {
        $prefix = config('erp.company_database_prefix');
        try {
            $this->createDatabase($prefix.$id, true);

            return [$prefix.$id, true];
        } catch (QueryException $e) {
            if (! in_array((int) ($e->errorInfo[1] ?? 0), [1044, 1142, 1227], true)) {
                throw $e;
            }
        }
        $used = Company::whereNotNull('database')->pluck('database')->all();
        $ready = collect(DB::connection('mysql')->select('SELECT s.schema_name AS name FROM information_schema.schemata s WHERE LEFT(s.schema_name, ?) = ? AND NOT EXISTS (SELECT 1 FROM information_schema.tables t WHERE t.table_schema = s.schema_name) ORDER BY LENGTH(s.schema_name), s.schema_name', [strlen($prefix), $prefix]))
            ->pluck('name')->first(fn ($n) => ! in_array($n, $used, true));
        if (! $ready) {
            throw ValidationException::withMessages(['code' => __('الاستضافة لا تسمح للنظام بإنشاء قاعدة بيانات. أنشئ من لوحة الاستضافة قاعدة فارغة اسمها :v1 وامنح مستخدم النظام كل الصلاحيات عليها، ثم أعد المحاولة.', ['v1' => $prefix.$id])]);
        }

        return [$ready, false];
    }

    /** الاسم من الإعدادات والرقم فقط، لا من المستخدم. */
    private function createDatabase(string $name, bool $mustBeNew = false): void
    {
        if (! preg_match('/^[A-Za-z0-9_]{1,64}$/', $name)) {
            throw new \InvalidArgumentException('Invalid database name');
        }
        if (! $mustBeNew && DB::connection('mysql')->select('SELECT 1 FROM information_schema.schemata WHERE schema_name = ?', [$name])) {
            return;
        }
        DB::connection('mysql')->statement("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    }
}

<?php

namespace Tests;

use App\Modules\Platform\Models\Company;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

abstract class TestCase extends BaseTestCase
{
    private static bool $platform = false;

    /** قاعدة المزود تُجهز مرة واحدة، ثم تعود قبل كل اختبار إلى الشركة الأساسية وحدها. */
    protected function setUp(): void
    {
        parent::setUp();
        if (! self::$platform) {
            $name = config('database.connections.platform.database');
            DB::connection('mysql')->getPdo()->exec("DROP DATABASE IF EXISTS `$name`");
            DB::connection('mysql')->getPdo()->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            Artisan::call('migrate', ['--database' => 'platform', '--path' => 'database/platform', '--force' => true]);
            self::$platform = true;
        }
        $db = DB::connection('platform');
        $db->table('companies')->delete();
        $db->table('platform_admins')->delete();
        $db->table('platform_settings')->delete();
        Company::create(['code' => 'main', 'name' => 'الأساسية', 'is_ready' => true]);
    }
}

<?php

namespace Tests\Feature;

use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Role;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\Backup;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

/** بلا معاملة اختبار، لأن النسخ يقرأ من اتصال مستقل. */
class BackupTest extends TestCase
{
    use DatabaseMigrations;

    public function test_backup_restores_every_table_exactly(): void
    {
        $role = (new Role)->forceFill(['name' => 'مدير النظام', 'is_system' => true]);
        $role->save();
        $branch = Branch::create(['number' => 1, 'name' => "فرع 'أ'\nسطر \\ ; ثانٍ", 'country_code' => 'SA', 'currency_code' => 'SAR', 'tax_rate' => 15, 'is_active' => true]);
        $admin = User::create(['name' => 'admin', 'username' => 'admin', 'password' => 'secret123', 'role_id' => $role->id, 'all_branches' => true, 'is_active' => true, 'must_change_password' => false]);
        $this->actingAs($admin->fresh())->post('backup', ['current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        $this->post('backup', ['current_password' => 'secret123'])->assertOk()->assertHeader('content-disposition');

        $path = tempnam(sys_get_temp_dir(), 'b');
        app(Backup::class)->write($path);
        $sums = fn () => collect(DB::select('SHOW TABLES'))->map(fn ($t) => array_values((array) $t)[0])->reject(fn ($t) => $t === 'sessions')->mapWithKeys(fn ($t) => [$t => DB::select("CHECKSUM TABLE `$t` EXTENDED")[0]->Checksum])->all();
        $before = $sums();
        $branch->update(['name' => 'تغير']);
        DB::table('units')->insert(['name' => 'زائد']);
        $this->assertNotSame($before, $sums());
        app(Backup::class)->restore($path);
        $this->assertSame($before, $sums());

        // ملف ناقص لا يمس البيانات
        file_put_contents($path, gzencode(substr(gzdecode(file_get_contents($path)), 0, -40)));
        try {
            app(Backup::class)->restore($path);
            $this->fail();
        } catch (RuntimeException) {
            $this->assertSame($before, $sums());
        }
        unlink($path);
    }
}

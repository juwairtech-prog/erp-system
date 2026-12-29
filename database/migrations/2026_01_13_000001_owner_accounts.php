<?php

use App\Modules\Core\Support\DefaultRoles;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const KEYS = ['3101' => 'capital', '3102' => 'owner_current'];

    public function up(): void
    {
        foreach (self::KEYS as $code => $key) {
            $free = ! DB::table('accounts')->where('system_key', $key)->exists();
            $done = $free ? DB::table('accounts')->where('code', $code)->where('type', 'equity')->where('is_group', false)->whereNull('system_key')->update(['system_key' => $key, 'is_active' => true]) : 1;
            if (! $done) {
                // غيّرت الشركة دليلها: يُضاف حساب جديد برقم غير مستخدم
                for ($n = 3190; DB::table('accounts')->where('code', (string) $n)->exists(); $n++);
                DB::table('accounts')->insert(['code' => (string) $n, 'name' => $key === 'capital' ? 'رأس المال' : 'جاري المالك', 'parent_id' => DB::table('accounts')->where('type', 'equity')->where('is_group', true)->orderBy('id')->value('id'), 'type' => 'equity', 'is_group' => false, 'is_active' => true, 'system_key' => $key, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        // دور المالك للشركات القائمة، ويُضاف للجديدة عند إعدادها
        if (DB::table('roles')->exists()) {
            DefaultRoles::install();
        }
    }

    public function down(): void
    {
        DB::table('accounts')->whereIn('system_key', self::KEYS)->update(['system_key' => null]);
    }
};

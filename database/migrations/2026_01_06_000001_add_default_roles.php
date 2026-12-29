<?php

use App\Modules\Core\Models\Role;
use App\Modules\Core\Support\DefaultRoles;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /** للأنظمة التي اكتمل إعدادها من قبل. النظام الجديد يضيفها في الإعداد الأول. */
    public function up(): void
    {
        if (Role::where('is_system', true)->exists()) {
            DefaultRoles::install();
        }
    }

    public function down(): void {}
};

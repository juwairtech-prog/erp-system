<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'platform';

    public function up(): void
    {
        Schema::connection('platform')->table('platform_admins', function (Blueprint $t) {
            $t->text('two_factor_secret')->nullable();
            $t->timestamp('two_factor_confirmed_at')->nullable();
            $t->json('two_factor_recovery')->nullable();
            // آخر فترة قُبل رمزها، فلا يُستعمل الرمز مرتين
            $t->unsignedBigInteger('two_factor_last')->default(0);
        });
    }

    public function down(): void
    {
        Schema::connection('platform')->table('platform_admins', fn (Blueprint $t) => $t->dropColumn(['two_factor_secret', 'two_factor_confirmed_at', 'two_factor_recovery', 'two_factor_last']));
    }
};

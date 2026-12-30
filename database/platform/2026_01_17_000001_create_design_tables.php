<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $s = Schema::connection('platform');
        $s->table('companies', fn (Blueprint $t) => $t->json('design')->nullable());
        // قوالب حفظها المزود من تصميم شركة
        $s->create('platform_designs', function (Blueprint $t) {
            $t->id();
            $t->string('name', 60)->unique();
            $t->json('settings');
        });
        // الخط داخل القاعدة، فيُنسخ ويُستعاد معها
        $s->create('platform_fonts', function (Blueprint $t) {
            $t->id();
            $t->string('name', 60)->unique();
            $t->string('type', 5);
            $t->longText('regular');
            $t->string('bold_type', 5)->nullable();
            $t->longText('bold')->nullable();
            $t->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        $s = Schema::connection('platform');
        $s->dropIfExists('platform_fonts');
        $s->dropIfExists('platform_designs');
        $s->table('companies', fn (Blueprint $t) => $t->dropColumn('design'));
    }
};

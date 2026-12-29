<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $s = Schema::connection('platform');
        $s->table('platform_settings', fn (Blueprint $t) => $t->text('value')->nullable()->change());
        $s->create('offsite_runs', function (Blueprint $t) {
            $t->id();
            // مسارات النسخ التي حُفظت في هذه الليلة
            $t->json('paths');
            $t->unsignedBigInteger('size')->default(0);
            $t->string('error', 300)->nullable();
            $t->timestamp('created_at')->useCurrent();
        });
        // مرفقات مجلد الخادم: يُرفع كل ملف مرة واحدة
        $s->create('offsite_files', function (Blueprint $t) {
            $t->id();
            $t->string('path', 190)->unique();
            $t->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::connection('platform')->dropIfExists('offsite_files');
        Schema::connection('platform')->dropIfExists('offsite_runs');
    }
};

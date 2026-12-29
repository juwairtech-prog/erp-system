<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'platform';

    public function up(): void
    {
        $s = Schema::connection('platform');
        // طلبات الشركات من مزود النظام: تجديد أو ترقية أو دعم
        $s->create('company_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('type', 10);
            $t->string('body', 2000);
            $t->string('contact', 150);
            $t->string('status', 10)->default('open');
            $t->string('reply', 2000)->nullable();
            $t->timestamps();
            $t->index(['status', 'id']);
        });
        // جهاز البصمة لا يعرف إلا رقمه التسلسلي، ومنه تُعرف شركته
        $s->create('devices', function (Blueprint $t) {
            $t->string('serial', 50)->primary();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::connection('platform')->dropIfExists('devices');
        Schema::connection('platform')->dropIfExists('company_requests');
    }
};

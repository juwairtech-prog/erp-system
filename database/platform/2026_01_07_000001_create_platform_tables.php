<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** قاعدة مزود النظام: الشركات المشتركة واشتراكاتها. لا تحوي أي بيانات من داخل الشركات. */
return new class extends Migration
{
    protected $connection = 'platform';

    public function up(): void
    {
        $s = Schema::connection('platform');
        $s->create('companies', function (Blueprint $t) {
            $t->id();
            $t->string('code', 30)->unique();
            $t->string('name', 150);
            // null تعني قاعدة البيانات الأساسية، وهي شركة مالك النظام
            $t->string('database', 64)->nullable()->unique();
            $t->string('contact_name', 100)->nullable();
            $t->string('contact_phone', 30)->nullable();
            $t->string('notes')->nullable();
            // آخر يوم في الاشتراك. null تعني بلا انتهاء
            $t->date('ends_on')->nullable();
            $t->unsignedTinyInteger('grace_days')->default(7);
            // حدود الباقة. الفارغ بلا حد
            $t->unsignedSmallInteger('max_users')->nullable();
            $t->unsignedSmallInteger('max_branches')->nullable();
            $t->timestamp('suspended_at')->nullable();
            $t->boolean('is_ready')->default(false);
            $t->timestamps();
        });
        $s->create('platform_admins', function (Blueprint $t) {
            $t->id();
            $t->string('name', 100);
            $t->string('username', 50)->unique();
            $t->string('password');
            $t->rememberToken();
            $t->timestamps();
        });
        $s->create('company_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('platform_admin_id')->nullable()->constrained()->nullOnDelete();
            $t->string('type', 20);
            $t->date('from_date')->nullable();
            $t->date('to_date')->nullable();
            $t->decimal('amount', 18, 2)->nullable();
            $t->char('currency_code', 3)->nullable();
            $t->string('note')->nullable();
            $t->timestamp('created_at')->useCurrent();
        });
        $s->create('platform_settings', function (Blueprint $t) {
            $t->string('key', 50)->primary();
            $t->string('value')->nullable();
        });
    }

    public function down(): void
    {
        foreach (['company_events', 'platform_admins', 'platform_settings', 'companies'] as $t) {
            Schema::connection('platform')->dropIfExists($t);
        }
    }
};

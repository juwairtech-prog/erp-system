<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('currencies', function (Blueprint $t) {
            $t->char('code', 3)->primary();
            $t->string('name', 60);
            $t->unsignedTinyInteger('decimals')->default(2);
        });

        Schema::create('countries', function (Blueprint $t) {
            $t->char('code', 2)->primary();
            $t->string('name', 60);
            $t->char('currency_code', 3);
            $t->decimal('default_tax_rate', 5, 2)->default(0);
            $t->foreign('currency_code')->references('code')->on('currencies');
        });

        Schema::create('settings', function (Blueprint $t) {
            $t->string('key', 60)->primary();
            $t->text('value')->nullable();
        });

        Schema::create('branches', function (Blueprint $t) {
            $t->id();
            $t->unsignedSmallInteger('number')->unique();
            $t->string('name', 100);
            $t->char('country_code', 2);
            $t->char('currency_code', 3);
            $t->decimal('tax_rate', 5, 2)->default(0);
            $t->string('tax_number', 30)->nullable();
            $t->string('phone', 30)->nullable();
            $t->string('address')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->foreign('country_code')->references('code')->on('countries');
            $t->foreign('currency_code')->references('code')->on('currencies');
        });

        Schema::create('roles', function (Blueprint $t) {
            $t->id();
            $t->string('name', 60)->unique();
            $t->boolean('is_system')->default(false);
            $t->timestamps();
        });

        Schema::create('role_permissions', function (Blueprint $t) {
            $t->foreignId('role_id')->constrained()->cascadeOnDelete();
            $t->string('permission', 60);
            $t->primary(['role_id', 'permission']);
        });

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('name', 100);
            $t->string('username', 50)->unique();
            $t->string('password');
            $t->foreignId('role_id')->constrained()->restrictOnDelete();
            $t->boolean('all_branches')->default(false);
            $t->boolean('is_active')->default(true);
            $t->boolean('must_change_password')->default(false);
            $t->rememberToken();
            $t->timestamps();
        });

        Schema::create('branch_user', function (Blueprint $t) {
            $t->foreignId('branch_id')->constrained()->restrictOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->primary(['branch_id', 'user_id']);
        });

        Schema::create('document_sequences', function (Blueprint $t) {
            $t->foreignId('branch_id')->constrained()->restrictOnDelete();
            $t->string('type', 40);
            $t->unsignedSmallInteger('year');
            $t->unsignedBigInteger('last_number')->default(0);
            $t->primary(['branch_id', 'type', 'year']);
        });

        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('branch_id')->nullable()->constrained()->restrictOnDelete();
            $t->string('action', 30);
            $t->string('subject_type', 60)->nullable();
            $t->unsignedBigInteger('subject_id')->nullable();
            $t->string('subject_label')->nullable();
            $t->json('changes')->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['branch_id', 'id']);
            $t->index(['subject_type', 'subject_id']);
        });

        DB::table('currencies')->insert([
            ['code' => 'SAR', 'name' => 'ريال سعودي', 'decimals' => 2],
            ['code' => 'YER', 'name' => 'ريال يمني', 'decimals' => 2],
            ['code' => 'USD', 'name' => 'دولار أمريكي', 'decimals' => 2],
        ]);
        // نسب ابتدائية مقترحة، وتُعدَّل لكل فرع من شاشته.
        DB::table('countries')->insert([
            ['code' => 'SA', 'name' => 'السعودية', 'currency_code' => 'SAR', 'default_tax_rate' => 15],
            ['code' => 'YE', 'name' => 'اليمن', 'currency_code' => 'YER', 'default_tax_rate' => 5],
        ]);
    }

    public function down(): void
    {
        foreach (['audit_logs', 'document_sequences', 'branch_user', 'users', 'role_permissions', 'roles', 'branches', 'settings', 'countries', 'currencies'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};

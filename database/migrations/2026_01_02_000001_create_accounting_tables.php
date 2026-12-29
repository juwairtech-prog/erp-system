<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // كل ما تاريخه حتى هذا اليوم مقفل في الفرع
        Schema::table('branches', fn (Blueprint $t) => $t->date('closed_through')->nullable());

        Schema::create('accounts', function (Blueprint $t) {
            $t->id();
            $t->string('code', 20)->unique();
            $t->string('name', 120);
            $t->foreignId('parent_id')->nullable()->constrained('accounts')->restrictOnDelete();
            $t->string('type', 20);
            $t->boolean('is_group')->default(false);
            $t->boolean('is_active')->default(true);
            $t->string('system_key', 40)->nullable()->unique();
            $t->timestamps();
        });

        Schema::create('exchange_rates', function (Blueprint $t) {
            $t->id();
            $t->foreignId('branch_id')->constrained()->restrictOnDelete();
            $t->char('currency_code', 3);
            $t->date('effective_date');
            $t->decimal('rate', 18, 8);
            $t->timestamps();
            $t->unique(['branch_id', 'currency_code', 'effective_date']);
            $t->foreign('currency_code')->references('code')->on('currencies');
        });

        Schema::create('journal_entries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('branch_id')->constrained()->restrictOnDelete();
            $t->string('number', 30)->nullable();
            $t->date('date');
            $t->string('description');
            $t->string('status', 10)->default('draft');
            $t->string('source_type', 40)->nullable();
            $t->unsignedBigInteger('source_id')->nullable();
            $t->foreignId('reversal_of_id')->nullable()->unique()->constrained('journal_entries')->restrictOnDelete();
            $t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->foreignId('posted_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('posted_at')->nullable();
            $t->timestamps();
            $t->unique(['branch_id', 'number']);
            $t->index(['branch_id', 'status', 'date']);
            $t->index(['source_type', 'source_id']);
        });

        Schema::create('journal_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('journal_entry_id')->constrained()->cascadeOnDelete();
            $t->foreignId('branch_id')->constrained()->restrictOnDelete();
            $t->foreignId('account_id')->constrained()->restrictOnDelete();
            $t->string('description')->nullable();
            $t->char('currency_code', 3);
            $t->decimal('exchange_rate', 18, 8)->default(1);
            // المبلغ بعملته الأصلية، ثم قيمته بعملة الفرع
            $t->decimal('foreign_debit', 18, 2)->default(0);
            $t->decimal('foreign_credit', 18, 2)->default(0);
            $t->decimal('debit', 18, 2)->default(0);
            $t->decimal('credit', 18, 2)->default(0);
            $t->foreign('currency_code')->references('code')->on('currencies');
            $t->index(['account_id', 'branch_id']);
        });

        $this->seedAccounts();
    }

    private function seedAccounts(): void
    {
        $chart = [
            ['1', 'الأصول', 'asset', true],
            ['11', 'الأصول المتداولة', 'asset', true],
            ['1101', 'الصندوق', 'asset', false, 'cash'],
            ['1102', 'البنك', 'asset', false, 'bank'],
            ['1103', 'العملاء', 'asset', false, 'receivable'],
            ['1104', 'المخزون', 'asset', false, 'inventory'],
            ['1105', 'ضريبة المدخلات', 'asset', false, 'vat_input'],
            ['1106', 'عهد وسلف الموظفين', 'asset'],
            ['1107', 'مصروفات مدفوعة مقدمًا', 'asset'],
            ['12', 'الأصول الثابتة', 'asset', true],
            ['1201', 'الأثاث والمعدات', 'asset'],
            ['1202', 'السيارات', 'asset'],
            ['1203', 'مجمع الإهلاك', 'asset'],
            ['13', 'الحسابات الجارية بين الفروع', 'asset', true],
            ['1301', 'جاري الفروع', 'asset', false, 'interbranch'],
            ['2', 'الالتزامات', 'liability', true],
            ['21', 'الالتزامات المتداولة', 'liability', true],
            ['2101', 'الموردون', 'liability', false, 'payable'],
            ['2102', 'بضاعة مستلمة غير مفوترة', 'liability', false, 'goods_received'],
            ['2103', 'ضريبة المخرجات', 'liability', false, 'vat_output'],
            ['2104', 'رواتب مستحقة', 'liability'],
            ['2105', 'مصروفات مستحقة', 'liability'],
            ['22', 'الالتزامات طويلة الأجل', 'liability', true],
            ['2201', 'القروض', 'liability'],
            ['3', 'حقوق الملكية', 'equity', true],
            ['3101', 'رأس المال', 'equity'],
            ['3102', 'جاري المالك', 'equity'],
            ['3103', 'الأرباح المبقاة', 'equity', false, 'retained_earnings'],
            ['3104', 'الأرصدة الافتتاحية', 'equity', false, 'opening_balance'],
            ['4', 'الإيرادات', 'revenue', true],
            ['4101', 'المبيعات', 'revenue', false, 'sales'],
            ['4102', 'مردودات المبيعات', 'revenue', false, 'sales_returns'],
            ['4103', 'الخصم المسموح به', 'revenue', false, 'sales_discount'],
            ['4201', 'إيرادات أخرى', 'revenue'],
            ['5', 'المصروفات', 'expense', true],
            ['51', 'تكلفة المبيعات', 'expense', true],
            ['5101', 'تكلفة البضاعة المباعة', 'expense', false, 'cogs'],
            ['5102', 'فروقات المخزون', 'expense', false, 'inventory_difference'],
            ['52', 'المصروفات التشغيلية', 'expense', true],
            ['5201', 'الرواتب والأجور', 'expense'],
            ['5202', 'الإيجار', 'expense'],
            ['5203', 'الكهرباء والماء والاتصالات', 'expense'],
            ['5204', 'النقل والشحن', 'expense'],
            ['5205', 'الصيانة', 'expense'],
            ['5206', 'الإهلاك', 'expense'],
            ['5207', 'المصروفات البنكية', 'expense'],
            ['5208', 'فروقات العملة', 'expense', false, 'exchange_difference'],
            ['5299', 'مصروفات متنوعة', 'expense'],
        ];
        $ids = [];
        foreach ($chart as $row) {
            [$code, $name, $type] = $row;
            $parent = null;
            for ($n = strlen($code) - 1; $n > 0 && ! $parent; $n--) {
                $parent = $ids[substr($code, 0, $n)] ?? null;
            }
            $ids[$code] = DB::table('accounts')->insertGetId([
                'code' => $code, 'name' => $name, 'type' => $type, 'parent_id' => $parent,
                'is_group' => $row[3] ?? false, 'system_key' => $row[4] ?? null, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        foreach (['journal_lines', 'journal_entries', 'exchange_rates', 'accounts'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('branches', fn (Blueprint $t) => $t->dropColumn('closed_through'));
    }
};

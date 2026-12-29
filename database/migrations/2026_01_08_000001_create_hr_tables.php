<?php

use App\Modules\Core\Models\Role;
use App\Modules\Core\Support\DefaultRoles;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employees', function (Blueprint $t) {
            $t->id();
            $t->foreignId('branch_id')->constrained()->restrictOnDelete();
            $t->string('number', 20)->unique();
            $t->string('name', 100);
            $t->string('job_title', 80)->nullable();
            $t->string('department', 80)->nullable();
            $t->string('phone', 30)->nullable();
            $t->string('nationality', 60)->nullable();
            $t->string('id_number', 40)->nullable();
            $t->date('hired_on');
            $t->date('left_on')->nullable();
            // الراتب الشهري بعملة الفرع
            foreach (['basic', 'housing', 'transport', 'other'] as $c) {
                $t->decimal($c, 18, 2)->default(0);
            }
            // نسبتا التأمينات من الأساسي والسكن
            $t->decimal('insurance_employee', 5, 2)->default(0);
            $t->decimal('insurance_employer', 5, 2)->default(0);
            $t->decimal('annual_leave', 5, 1)->default(21);
            $t->decimal('opening_leave', 6, 1)->default(0);
            $t->string('notes')->nullable();
            $t->timestamps();
        });

        // يُحفظ ما خرج عن المعتاد فقط: غياب أو تأخير أو عمل إضافي
        Schema::create('attendance_records', function (Blueprint $t) {
            $t->id();
            $t->foreignId('branch_id')->constrained()->restrictOnDelete();
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->date('date');
            $t->boolean('absent')->default(false);
            $t->unsignedSmallInteger('late_minutes')->default(0);
            $t->decimal('overtime_hours', 4, 2)->default(0);
            $t->string('notes')->nullable();
            $t->timestamps();
            $t->unique(['employee_id', 'date']);
            $t->index(['branch_id', 'date']);
        });

        Schema::create('leaves', function (Blueprint $t) {
            $t->id();
            $t->foreignId('branch_id')->constrained()->restrictOnDelete();
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->string('type', 10);
            $t->date('from_date');
            $t->date('to_date');
            $t->unsignedSmallInteger('days');
            $t->string('status', 10)->default('pending');
            $t->string('notes')->nullable();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamps();
            $t->index(['employee_id', 'from_date']);
        });

        Schema::create('salary_advances', function (Blueprint $t) {
            $t->id();
            $t->foreignId('branch_id')->constrained()->restrictOnDelete();
            $t->foreignId('employee_id')->constrained()->restrictOnDelete();
            $t->string('number', 30);
            $t->date('date');
            $t->decimal('amount', 18, 2);
            $t->decimal('monthly', 18, 2);
            $t->decimal('repaid', 18, 2)->default(0);
            $t->foreignId('account_id')->constrained()->restrictOnDelete();
            $t->string('status', 10)->default('posted');
            $t->string('notes')->nullable();
            $t->foreignId('journal_entry_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->timestamps();
            $t->unique(['branch_id', 'number']);
        });

        Schema::create('payrolls', function (Blueprint $t) {
            $t->id();
            $t->foreignId('branch_id')->constrained()->restrictOnDelete();
            $t->date('month');
            $t->string('status', 10)->default('draft');
            $t->decimal('net', 18, 2)->default(0);
            $t->foreignId('journal_entry_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('payment_entry_id')->nullable()->constrained('journal_entries')->restrictOnDelete();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->timestamps();
            $t->unique(['branch_id', 'month']);
        });
        Schema::create('payroll_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('payroll_id')->constrained()->cascadeOnDelete();
            $t->foreignId('employee_id')->constrained()->restrictOnDelete();
            $t->decimal('days', 4, 1);
            $t->decimal('absent_days', 4, 1)->default(0);
            $t->unsignedInteger('late_minutes')->default(0);
            $t->decimal('overtime_hours', 6, 2)->default(0);
            foreach (['basic', 'housing', 'transport', 'other', 'overtime', 'bonus', 'absence', 'lateness', 'deduction', 'insurance', 'insurance_employer', 'advance', 'net'] as $c) {
                $t->decimal($c, 18, 2)->default(0);
            }
            $t->unique(['payroll_id', 'employee_id']);
        });
        Schema::create('advance_repayments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('salary_advance_id')->constrained()->restrictOnDelete();
            $t->foreignId('payroll_line_id')->nullable()->constrained()->cascadeOnDelete();
            $t->date('date');
            $t->decimal('amount', 18, 2);
            $t->foreignId('journal_entry_id')->nullable()->constrained()->restrictOnDelete();
        });

        $this->accounts();
        $this->permissions();
    }

    /** يربط حسابات الرواتب الموجودة، ويضيف حسابي التأمينات. */
    private function accounts(): void
    {
        foreach ([['1106', 'employee_advances', 'عهد وسلف الموظفين', 'asset', '11'], ['2104', 'salaries_payable', 'رواتب مستحقة', 'liability', '21'], ['5201', 'salaries_expense', 'الرواتب والأجور', 'expense', '52'],
            ['2106', 'insurance_payable', 'تأمينات اجتماعية مستحقة', 'liability', '21'], ['5210', 'insurance_expense', 'التأمينات الاجتماعية', 'expense', '52']] as [$code, $key, $name, $type, $parent]) {
            // اسم الحساب شرط أيضًا، فقد يكون المستخدم استعمل الرمز لحساب آخر
            $found = DB::table('accounts')->where('code', $code)->where('name', $name)->where('type', $type)->where('is_group', false)->whereNull('system_key')->first();
            if ($found) {
                DB::table('accounts')->where('id', $found->id)->update(['system_key' => $key, 'is_active' => true]);

                continue;
            }
            $free = (int) $code;
            while (DB::table('accounts')->where('code', (string) $free)->exists()) {
                $free++;
            }
            DB::table('accounts')->insert(['code' => (string) $free, 'name' => $name, 'type' => $type, 'system_key' => $key, 'is_group' => false, 'is_active' => true,
                'parent_id' => DB::table('accounts')->where('code', $parent)->where('is_group', true)->value('id'), 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    /** صلاحيات القسم الجديد للأدوار الجاهزة التي لم تُحذف أو يتغير اسمها، ودور جديد للموارد البشرية. */
    private function permissions(): void
    {
        if (! Role::where('is_system', true)->exists()) {
            return;
        }
        DefaultRoles::install();
        foreach (DefaultRoles::all() as $name => $r) {
            $hr = array_filter($r['permissions'], fn ($p) => str_starts_with($p, 'hr.'));
            $role = Role::where('name', $name)->where('is_system', false)->first();
            if ($hr && $role) {
                $role->syncPermissions([...$role->permissions(), ...$hr]);
            }
        }
    }

    public function down(): void
    {
        foreach (['advance_repayments', 'payroll_lines', 'payrolls', 'salary_advances', 'leaves', 'attendance_records', 'employees'] as $t) {
            Schema::dropIfExists($t);
        }
        DB::table('accounts')->whereIn('system_key', ['employee_advances', 'salaries_payable', 'salaries_expense', 'insurance_payable', 'insurance_expense'])->update(['system_key' => null]);
    }
};

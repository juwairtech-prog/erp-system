<?php

namespace Tests\Feature;

use App\Modules\Accounting\Models\Account;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Role;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\DefaultRoles;
use App\Modules\HR\Models\AttendanceRecord;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\Leave;
use App\Modules\HR\Models\Payroll;
use App\Modules\HR\Models\PayrollLine;
use App\Modules\HR\Models\SalaryAdvance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HrTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Branch $a;
    private Branch $b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-31 10:00');
        $role = (new Role)->forceFill(['name' => 'مدير النظام', 'is_system' => true]);
        $role->save();
        $this->a = Branch::create(['number' => 1, 'name' => 'جدة', 'country_code' => 'SA', 'currency_code' => 'SAR', 'tax_rate' => 15, 'is_active' => true]);
        $this->b = Branch::create(['number' => 2, 'name' => 'عدن', 'country_code' => 'YE', 'currency_code' => 'YER', 'tax_rate' => 0, 'is_active' => true]);
        $this->admin = User::create(['name' => 'admin', 'username' => 'admin', 'password' => 'secret123', 'role_id' => $role->id, 'all_branches' => true, 'is_active' => true, 'must_change_password' => false])->fresh();
        $this->actingAs($this->admin)->post('current-branch', ['branch_id' => $this->a->id]);
    }

    private function employee(array $extra = []): Employee
    {
        $n = (string) (Employee::withoutGlobalScopes()->count() + 1);
        $this->post('employees', $extra + ['branch_id' => $this->a->id, 'number' => $n, 'name' => "Emp$n", 'hired_on' => '2025-12-31', 'annual_leave' => '21', 'basic' => '3000', 'housing' => '750', 'transport' => '300'])->assertSessionHasNoErrors();

        return Employee::withoutGlobalScopes()->where('number', $extra['number'] ?? $n)->sole();
    }

    private function ledger(string $key): float
    {
        return round((float) DB::table('journal_lines as l')->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')->where('e.status', 'posted')->where('l.account_id', Account::system($key)->id)->sum(DB::raw('l.debit - l.credit')), 2);
    }

    private function prepare(string $month = '2026-11'): Payroll
    {
        $this->post('payrolls', ['month' => $month])->assertSessionHasNoErrors();

        return Payroll::latest('id')->first();
    }

    public function test_payroll_calculation_posting_payment_and_undo(): void
    {
        $e = $this->employee(['insurance_employee' => '9.75', 'insurance_employer' => '11.75']);
        $cash = Account::system('cash')->id;
        $this->post('attendance', ['branch_id' => $this->a->id, 'date' => '2026-11-03', 'rows' => [$e->id => ['absent' => '1', 'late_minutes' => '30']]])->assertSessionHasNoErrors();
        $this->post('attendance', ['branch_id' => $this->a->id, 'date' => '2026-11-04', 'rows' => [$e->id => ['absent' => '0', 'late_minutes' => '40', 'overtime_hours' => '4']]])->assertSessionHasNoErrors();
        $this->post('advances', ['employee_id' => $e->id, 'date' => '2026-11-01', 'amount' => '700', 'monthly' => '500', 'account_id' => $cash])->assertSessionHasNoErrors();
        $this->assertSame([700.0, -700.0], [$this->ledger('employee_advances'), $this->ledger('cash')]);

        $p = $this->prepare();
        $l = $p->lines()->sole();
        // اليوم 135، والدقيقة 4050/14400، والإضافي 4 × (4050 + 1500) / 240
        $this->assertSame(['135.00', '11.25', '92.50', '365.63', '440.63', '500.00'], [$l->absence, $l->lateness, $l->overtime, $l->insurance, $l->insurance_employer, $l->advance]);
        $this->assertSame('3130.62', $l->net);
        $this->put("payrolls/{$p->id}", ['rows' => [$l->id => ['bonus' => '100', 'deduction' => '50', 'advance' => '701']]])->assertSessionHasErrors('hr');
        $this->put("payrolls/{$p->id}", ['rows' => [$l->id => ['bonus' => '100', 'deduction' => '50', 'advance' => '600']]])->assertSessionHasNoErrors();
        $this->assertSame('3080.62', $p->fresh()->net);
        $this->post("payrolls/{$p->id}/pay", ['date' => '2026-11-30', 'account_id' => $cash])->assertSessionHasErrors('hr');
        $this->post("payrolls/{$p->id}/post", ['date' => '2026-11-30'])->assertSessionHasNoErrors();
        $this->assertSame([100.0, -3080.62, -806.26, 440.63], [$this->ledger('employee_advances'), $this->ledger('salaries_payable'), $this->ledger('insurance_payable'), $this->ledger('insurance_expense')]);
        // المصروف = الراتب والإضافي والمكافأة - الغياب والتأخير والخصم
        $this->assertSame(4046.25, $this->ledger('salaries_expense'));
        $this->assertSame('600.00', SalaryAdvance::sole()->repaid);
        $this->put("payrolls/{$p->id}", ['rows' => [$l->id => ['bonus' => '1']]])->assertSessionHasErrors('hr');
        $this->post('attendance', ['branch_id' => $this->a->id, 'date' => '2026-11-05', 'rows' => [$e->id => ['absent' => '1']]])->assertSessionHasErrors('date');
        $this->post("payrolls/{$p->id}/pay", ['date' => '2026-12-01', 'account_id' => $cash])->assertSessionHasNoErrors();
        $this->assertSame([0.0, -3780.62], [$this->ledger('salaries_payable'), $this->ledger('cash')]);
        $this->delete("payrolls/{$p->id}")->assertSessionHasErrors('hr');

        $this->post("payrolls/{$p->id}/undo", ['date' => '2026-12-02'])->assertSessionHasNoErrors();
        $this->post("payrolls/{$p->id}/undo", ['date' => '2026-12-02'])->assertSessionHasNoErrors();
        $this->post("payrolls/{$p->id}/undo", ['date' => '2026-12-02'])->assertSessionHasErrors('hr');
        $this->assertSame([0.0, 0.0, 0.0, 700.0, -700.0], [$this->ledger('salaries_payable'), $this->ledger('salaries_expense'), $this->ledger('insurance_payable'), $this->ledger('employee_advances'), $this->ledger('cash')]);
        $this->assertSame(['draft', '0.00', 0], [$p->fresh()->status, SalaryAdvance::sole()->repaid, DB::table('advance_repayments')->count()]);
        // إعادة الحساب تحفظ المكافأة، ثم الترحيل مرة أخرى
        $this->post("payrolls/{$p->id}/refresh");
        $this->assertSame(['100.00', '500.00'], [$l->fresh()->bonus, $l->fresh()->advance]);
        $this->post("payrolls/{$p->id}/post", ['date' => '2026-12-03'])->assertSessionHasNoErrors();
        $this->assertEquals(0, DB::table('journal_lines')->sum(DB::raw('debit - credit')));
        $this->post('payrolls', ['month' => '2026-11'])->assertSessionHasErrors('hr');
        $this->post('payrolls', ['month' => '2027-01'])->assertSessionHasErrors('month');
    }

    public function test_partial_month_unpaid_leave_and_full_absence(): void
    {
        $new = $this->employee(['hired_on' => '2026-11-21']);
        $left = $this->employee(['left_on' => '2026-11-10']);
        $leave = $this->employee();
        $gone = $this->employee();
        $this->employee(['left_on' => '2026-10-31']);
        foreach ([[$leave, 'unpaid', '2026-10-25', '2026-11-05'], [$leave, 'annual', '2026-11-10', '2026-11-12'], [$gone, 'unpaid', '2026-11-01', '2026-11-30']] as [$e, $type, $from, $to]) {
            $this->post('leaves', ['employee_id' => $e->id, 'type' => $type, 'from_date' => $from, 'to_date' => $to])->assertSessionHasNoErrors();
        }
        $this->post('leaves', ['employee_id' => $leave->id, 'type' => 'sick', 'from_date' => '2026-11-12', 'to_date' => '2026-11-13'])->assertSessionHasErrors('from_date');
        foreach (Leave::pluck('id') as $id) {
            $this->post("leaves/$id/decide", ['status' => 'approved'])->assertSessionHasNoErrors();
        }
        // غياب داخل إجازة مقبولة لا يُخصم
        AttendanceRecord::create(['branch_id' => $this->a->id, 'employee_id' => $leave->id, 'date' => '2026-11-11', 'absent' => true]);
        $lines = $this->prepare()->lines()->get()->keyBy('employee_id');
        $this->assertCount(4, $lines);
        $this->assertSame(['10.0', '1350.00'], [$lines[$new->id]->days, $lines[$new->id]->net]);
        $this->assertSame(['10.0', '1350.00'], [$lines[$left->id]->days, $lines[$left->id]->net]);
        $this->assertSame(['5.0', '3375.00'], [$lines[$leave->id]->absent_days, $lines[$leave->id]->net]);
        $this->assertSame('0.00', $lines[$gone->id]->net);
        // سنة كاملة 21 يومًا - 3 مأخوذة
        $this->assertSame(18.0, $leave->fresh()->leaveBalance());
    }

    public function test_advance_repay_cancel_and_branch_move(): void
    {
        $e = $this->employee();
        $cash = Account::system('cash')->id;
        $give = fn ($x) => $this->post('advances', $x + ['employee_id' => $e->id, 'date' => '2026-12-01', 'amount' => '300', 'monthly' => '100', 'account_id' => $cash]);
        $give(['monthly' => '301'])->assertSessionHasErrors('monthly');
        $give(['account_id' => Account::system('employee_advances')->id])->assertSessionHasErrors('account_id');
        $give([])->assertSessionHasNoErrors();
        $a = SalaryAdvance::sole();
        $move = ['branch_id' => $this->b->id, 'number' => '1', 'name' => 'x', 'hired_on' => '2026-01-01', 'annual_leave' => '21'];
        $this->put("employees/{$e->id}", $move)->assertSessionHasErrors('branch_id');
        $this->post("advances/{$a->id}/repay", ['date' => '2026-12-02', 'amount' => '301', 'account_id' => $cash])->assertSessionHasErrors('hr');
        $this->post("advances/{$a->id}/repay", ['date' => '2026-12-02', 'amount' => '300', 'account_id' => $cash])->assertSessionHasNoErrors();
        $this->post("advances/{$a->id}/cancel", ['date' => '2026-12-02'])->assertSessionHasErrors('hr');
        $this->assertSame([0.0, 0.0], [$this->ledger('employee_advances'), $this->ledger('cash')]);
        $give([]);
        $this->post('advances/'.SalaryAdvance::max('id').'/cancel', ['date' => '2026-12-03'])->assertSessionHasNoErrors();
        $this->assertSame(0.0, $this->ledger('employee_advances'));
        $this->put("employees/{$e->id}", $move)->assertSessionHasNoErrors();
    }

    public function test_salaries_are_hidden_and_branches_isolated(): void
    {
        DefaultRoles::install();
        $e = $this->employee();
        $p = $this->prepare();
        $line = PayrollLine::sole()->id;
        $login = function (string $role, Branch $branch) {
            $u = User::create(['name' => 'u', 'username' => uniqid('u'), 'password' => 'secret123', 'role_id' => Role::where('name', $role)->value('id'), 'all_branches' => false, 'is_active' => true, 'must_change_password' => false]);
            $u->branches()->sync([$branch->id]);
            $this->actingAs($u->fresh());
            $this->app->forgetScopedInstances();
        };
        $login('مدير فرع', $this->a);
        foreach (['employees', "employees/{$e->id}"] as $page) {
            $this->get($page)->assertOk()->assertSee('Emp1')->assertDontSee('4,050.00');
        }
        $this->get('payrolls')->assertForbidden();
        $this->get("payslips/$line")->assertForbidden();
        $login('موظف موارد بشرية', $this->a);
        $this->get("payrolls/{$p->id}")->assertOk()->assertSee('4,050.00');
        $this->post("payrolls/{$p->id}/post", ['date' => '2026-11-30'])->assertForbidden();
        $this->get('journal')->assertForbidden();
        $login('محاسب', $this->b);
        foreach (["payrolls/{$p->id}", "payslips/$line", "employees/{$e->id}"] as $page) {
            $this->get($page)->assertNotFound();
        }
        $this->post("payrolls/{$p->id}/post", ['date' => '2026-11-30'])->assertNotFound();
    }

    public function test_pages_open_in_both_languages(): void
    {
        $e = $this->employee(['insurance_employee' => '9', 'insurance_employer' => '11', 'job_title' => 'Clerk', 'department' => 'Ops', 'nationality' => 'SA', 'phone' => '1', 'id_number' => '2']);
        $this->post('leaves', ['employee_id' => $e->id, 'type' => 'annual', 'from_date' => '2026-12-31', 'to_date' => '2026-12-31']);
        $this->post('leaves/'.Leave::sole()->id.'/decide', ['status' => 'approved']);
        $this->post('advances', ['employee_id' => $e->id, 'date' => '2026-11-01', 'amount' => '700', 'monthly' => '500', 'account_id' => Account::system('cash')->id]);
        $p = $this->prepare();
        $this->prepare('2026-10');
        $this->post("payrolls/{$p->id}/post", ['date' => '2026-11-30']);
        $pages = ['employees', 'employees/create', "employees/{$e->id}", "employees/{$e->id}/edit", 'attendance', 'leaves', 'advances', 'advances/'.SalaryAdvance::sole()->id, 'payrolls', "payrolls/{$p->id}", 'payrolls/'.Payroll::max('id'), 'payslips/'.$p->lines()->value('id'), 'roles/create', 'audit', 'attendance/setup', 'attendance/summary'];
        foreach (['ar', 'en'] as $locale) {
            $this->post('locale', ['locale' => $locale]);
            $this->actingAs($this->admin->fresh());
            foreach ($pages as $page) {
                $html = $this->get($page)->assertOk()->getContent();
                if ($locale === 'en') {
                    $text = html_entity_decode(strip_tags(preg_replace('~<script.*?</script>~s', '', $html)));
                    $this->assertDoesNotMatchRegularExpression('/[\x{0621}-\x{064A}]/u', str_replace(['جدة', 'عدن', 'العربية'], '', $text), $page);
                }
            }
        }
    }
}

<?php

namespace App\Modules\HR\Services;

use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Services\Amounts;
use App\Modules\Accounting\Services\Journal;
use App\Modules\Accounting\Services\PostsDocuments;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Services\DocumentNumber;
use App\Modules\Core\Support\CurrentBranch;
use App\Modules\HR\Models\AttendanceRecord;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\Leave;
use App\Modules\HR\Models\Payroll;
use App\Modules\HR\Models\PayrollLine;
use App\Modules\HR\Models\SalaryAdvance;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * الرواتب والسلف وقيودها.
 * الشهر 30 يومًا، واليوم 8 ساعات. ساعة الإضافي = ساعة من إجمالي الراتب + نصف ساعة من الأساسي.
 */
class PayrollService
{
    use PostsDocuments;

    private const ERROR_KEY = 'hr';

    public function __construct(private Journal $journal, private DocumentNumber $numbers, private CurrentBranch $current) {}

    public function prepare(User $user, Branch $branch, string $month): Payroll
    {
        return $this->run(function () use ($user, $branch, $month) {
            $this->begin($branch->id);
            $this->ensure(Payroll::where('branch_id', $branch->id)->where('month', $month)->doesntExist(), __('مسير هذا الشهر موجود من قبل.'));
            $payroll = Payroll::create(['branch_id' => $branch->id, 'month' => $month, 'status' => 'draft', 'user_id' => $user->id]);
            $this->fill($payroll);
            $this->ensure($payroll->lines()->exists(), __('لا يوجد موظفون برواتب في هذا الفرع خلال الشهر.'));
            AuditLogger::log('created', $payroll, [], $branch->id);

            return $payroll;
        });
    }

    /** يعيد الحساب من بيانات الموظفين والحضور، ويحفظ ما أُدخل يدويًا من مكافآت وخصومات. */
    public function refresh(Payroll $payroll): void
    {
        $this->run(fn () => $this->fill($this->locked($payroll, 'draft')));
    }

    /** @param array<int, array{bonus?: ?string, deduction?: ?string, advance?: ?string}> $rows */
    public function edit(Payroll $payroll, array $rows): void
    {
        $this->run(function () use ($payroll, $rows) {
            $payroll = $this->locked($payroll, 'draft');
            foreach ($payroll->lines()->with('employee')->get() as $line) {
                $row = $rows[$line->id] ?? [];
                $line->fill(array_map(fn ($v) => $v ?? 0, array_intersect_key($row, ['bonus' => 1, 'deduction' => 1, 'advance' => 1])));
                $this->ensure(BigDecimal::of($line->advance)->isLessThanOrEqualTo($this->outstanding($payroll->branch_id, $line->employee_id)), __('خصم سلفة :v1 أكبر من المتبقي عليه.', ['v1' => $line->employee->name]));
                $this->settle($line);
            }
            $this->total($payroll);
        });
    }

    private function fill(Payroll $payroll): void
    {
        [$start, $end] = [$payroll->month, $payroll->month->endOfMonth()->startOfDay()];
        $employees = Employee::where('branch_id', $payroll->branch_id)->where('hired_on', '<=', $end->format('Y-m-d'))
            ->where(fn ($q) => $q->whereNull('left_on')->orWhere('left_on', '>=', $start->format('Y-m-d')))->orderBy('number')->get()->filter(fn ($e) => $e->salary() > 0);
        $old = $payroll->lines()->get()->keyBy('employee_id');
        $payroll->lines()->whereNotIn('employee_id', $employees->modelKeys())->delete();
        $range = [$start->format('Y-m-d'), $end->format('Y-m-d')];
        $attendance = AttendanceRecord::whereIn('employee_id', $employees->modelKeys())->whereBetween('date', $range)->get()->groupBy('employee_id');
        $leaves = Leave::whereIn('employee_id', $employees->modelKeys())->where('status', 'approved')->where('from_date', '<=', $range[1])->where('to_date', '>=', $range[0])->get()->groupBy('employee_id');

        foreach ($employees as $e) {
            $line = $this->line($e, $payroll->month, $attendance->get($e->id, collect()), $leaves->get($e->id, collect()), $old[$e->id] ?? new PayrollLine(['payroll_id' => $payroll->id, 'employee_id' => $e->id, 'bonus' => 0, 'deduction' => 0]));
            $line->advance = 0;
            // القسط الشهري لا يجعل الصافي سالبًا
            $due = $this->installment($payroll->branch_id, $e->id);
            $room = BigDecimal::of((string) $line->gross())->minus((string) $line->deductions());
            $line->advance = (string) BigDecimal::max(0, BigDecimal::min($due, $room));
            $this->settle($line, false);
        }
        $this->total($payroll);
    }

    /** استحقاق موظف واحد عن شهر، دون حفظ. */
    private function line(Employee $e, CarbonImmutable $start, $records, $off, PayrollLine $line): PayrollLine
    {
        $end = $start->endOfMonth()->startOfDay();
        [$from, $to] = [max($start, $e->hired_on), min($end, $e->left_on ?? $end)];
        // الشهر الكامل 30 يومًا، والناقص بعدد أيامه الفعلية
        $days = $from->equalTo($start) && $to->equalTo($end) ? 30 : min(30, (int) $from->diffInDays($to) + 1);
        $records = $records->filter(fn ($a) => $a->date->betweenIncluded($from, $to));
        $absent = $records->filter(fn ($a) => $a->absent && ! $a->excused && ! $off->contains(fn ($l) => $a->date->betweenIncluded($l->from_date, $l->to_date)))->count();
        foreach ($off->where('type', 'unpaid') as $l) {
            [$a, $b] = [max($from, $l->from_date), min($to, $l->to_date)];
            $absent += $a->lessThanOrEqualTo($b) ? (int) $a->diffInDays($b) + 1 : 0;
        }
        $absent = min($absent, $days);
        $late = (int) $records->sum('late_minutes');
        $extra = (string) $records->sum('overtime_hours');

        $salary = BigDecimal::of($e->basic)->plus($e->housing)->plus($e->transport)->plus($e->other);
        $insured = BigDecimal::of($e->basic)->plus($e->housing)->multipliedBy($days);
        $div = fn ($v, $by) => BigDecimal::of($v)->dividedBy($by, 2, RoundingMode::HalfUp);
        $line->fill(['days' => $days, 'absent_days' => $absent, 'late_minutes' => $late, 'overtime_hours' => $extra]);
        foreach (['basic', 'housing', 'transport', 'other'] as $part) {
            $line->$part = (string) $div(BigDecimal::of($e->$part)->multipliedBy($days), 30);
        }
        $line->overtime = (string) $div(BigDecimal::of($salary)->multipliedBy(2)->plus($e->basic)->multipliedBy($extra), 480);
        // غياب كل الأيام يخصم الراتب كاملًا بلا كسور
        $line->absence = $absent >= $days ? (string) Amounts::sum(array_map(BigDecimal::of(...), $line->only('basic', 'housing', 'transport', 'other'))) : (string) $div($salary->multipliedBy($absent), 30);
        $line->lateness = (string) $div($salary->multipliedBy($late), 14400);
        $line->insurance = (string) $div($insured->multipliedBy($e->insurance_employee), 3000);
        $line->insurance_employer = (string) $div($insured->multipliedBy($e->insurance_employer), 3000);

        return $line;
    }

    /** ما يستحقه الموظف عن شهر جارٍ حتى الآن، ليراه في حسابه. لا يُحفظ شيء. */
    public function estimate(Employee $e, CarbonImmutable $month): ?PayrollLine
    {
        $end = $month->endOfMonth()->startOfDay();
        if ($e->salary() <= 0 || $e->hired_on > $end || ($e->left_on && $e->left_on < $month)) {
            return null;
        }
        $range = [$month->format('Y-m-d'), $end->format('Y-m-d')];
        $line = $this->line($e, $month, AttendanceRecord::withoutGlobalScopes()->where('employee_id', $e->id)->whereBetween('date', $range)->get(),
            Leave::withoutGlobalScopes()->where('employee_id', $e->id)->where('status', 'approved')->where('from_date', '<=', $range[1])->where('to_date', '>=', $range[0])->get(), new PayrollLine(['employee_id' => $e->id, 'bonus' => 0, 'deduction' => 0, 'advance' => 0]));
        $line->advance = (string) BigDecimal::max(0, BigDecimal::min($this->current->asSystem(fn () => $this->installment($e->branch_id, $e->id)), BigDecimal::of((string) $line->gross())->minus((string) $line->deductions())));
        $line->net = round($line->gross() - $line->deductions(), 2);

        return $line;
    }

    private function settle(PayrollLine $line, bool $strict = true): void
    {
        $net = BigDecimal::of((string) $line->gross())->minus((string) $line->deductions());
        $this->ensure(! $strict || ! $net->isNegative(), __('خصومات :v1 أكبر من مستحقاته.', ['v1' => $strict ? $line->employee->name : '']));
        $line->net = (string) $net->toScale(2);
        $line->save();
    }

    private function total(Payroll $payroll): void
    {
        $payroll->update(['net' => $payroll->lines()->sum('net')]);
    }

    public function post(User $user, Payroll $payroll, string $date): void
    {
        $this->run(function () use ($user, $payroll, $date) {
            $payroll = $this->locked($payroll, 'draft');
            $this->ensure($date >= $payroll->month->format('Y-m-d'), __('تاريخ القيد يجب ألا يسبق بداية الشهر.'));
            $lines = $payroll->lines()->with('employee')->get();
            $sum = fn ($f) => Amounts::sum($lines->map(fn ($l) => BigDecimal::of((string) $l->$f)));
            $sides = [];
            foreach ($lines as $line) {
                $this->ensure($line->net >= 0, __('خصومات :v1 أكبر من مستحقاته.', ['v1' => $line->employee->name]));
                $left = BigDecimal::of((string) $line->advance);
                foreach ($left->isZero() ? [] : SalaryAdvance::where('branch_id', $payroll->branch_id)->where('employee_id', $line->employee_id)->where('status', 'posted')->whereColumn('repaid', '<', 'amount')->orderBy('id')->lockForUpdate()->get() as $advance) {
                    $part = BigDecimal::min($left, (string) $advance->left());
                    if ($part->isZero()) {
                        break;
                    }
                    $advance->update(['repaid' => (string) $part->plus($advance->repaid)]);
                    $advance->repayments()->create(['payroll_line_id' => $line->id, 'date' => $date, 'amount' => (string) $part]);
                    $left = $left->minus($part);
                }
                $this->ensure($left->isZero(), __('خصم سلفة :v1 أكبر من المتبقي عليه.', ['v1' => $line->employee->name]));
                $sides[] = $this->employeeSide($line->employee_id, BigDecimal::of((string) $line->advance)->negated());
            }
            [$net, $insurance, $employer] = [$sum('net'), $sum('insurance'), $sum('insurance_employer')];
            $entry = $this->record($user, $payroll->branch, $date, 'رواتب شهر '.$payroll->month->format('Y-m'), $payroll, [
                $this->side('salaries_expense', $net->plus($insurance)->plus($sum('advance'))), $this->side('insurance_expense', $employer),
                $this->side('insurance_payable', $insurance->plus($employer)->negated()), $this->side('salaries_payable', $net->negated()), ...$sides,
            ]);
            $this->ensure($entry !== null, __('المسير بلا مبالغ، فلا يُرحّل.'));
            $payroll->update(['status' => 'posted', 'journal_entry_id' => $entry]);
            AuditLogger::log('posted', $payroll, [], $payroll->branch_id);
        });
    }

    public function pay(User $user, Payroll $payroll, string $date, int $accountId): void
    {
        $this->run(function () use ($user, $payroll, $date, $accountId) {
            $payroll = $this->locked($payroll, 'posted');
            $this->ensure($date >= $payroll->entry->date->format('Y-m-d'), __('تاريخ الصرف يجب ألا يسبق تاريخ قيد الرواتب.'));
            $net = BigDecimal::of($payroll->net);
            $entry = $this->record($user, $payroll->branch, $date, 'صرف رواتب شهر '.$payroll->month->format('Y-m'), $payroll, [
                $this->side('salaries_payable', $net), ['account_id' => $accountId, 'amount' => $net->negated()],
            ]);
            $payroll->update(['status' => 'paid', 'payment_entry_id' => $entry]);
            AuditLogger::log('paid', $payroll, [], $payroll->branch_id);
        });
    }

    /** خطوة إلى الوراء: المصروف يعود مرحّلًا، والمرحّل يعود مسودة. */
    public function undo(User $user, Payroll $payroll, string $date): void
    {
        $this->run(function () use ($user, $payroll, $date) {
            $payroll = $this->locked($payroll);
            if ($payroll->status === 'paid') {
                $payroll->payment && $this->journal->reverse($payroll->payment, $user, $date);
                $payroll->update(['status' => 'posted', 'payment_entry_id' => null]);
            } else {
                $this->ensure($payroll->status === 'posted', __('حالة المسير لا تسمح بهذا الإجراء.'));
                $this->journal->reverse($payroll->entry, $user, $date);
                foreach (\App\Modules\HR\Models\AdvanceRepayment::whereIn('payroll_line_id', $payroll->lines()->pluck('id'))->get() as $r) {
                    $advance = SalaryAdvance::query()->lockForUpdate()->findOrFail($r->salary_advance_id);
                    $advance->update(['repaid' => (string) BigDecimal::of($advance->repaid)->minus($r->amount)]);
                    $r->delete();
                }
                $payroll->update(['status' => 'draft', 'journal_entry_id' => null]);
            }
            AuditLogger::log('reversed', $payroll, [], $payroll->branch_id);
        });
    }

    public function delete(Payroll $payroll): void
    {
        $this->run(function () use ($payroll) {
            $payroll = $this->locked($payroll, 'draft');
            AuditLogger::log('deleted', $payroll, [], $payroll->branch_id);
            $payroll->delete();
        });
    }

    public function advance(User $user, Employee $employee, array $data): SalaryAdvance
    {
        return $this->run(function () use ($user, $employee, $data) {
            $this->begin($employee->branch_id);
            $branch = $employee->branch;
            $this->journal->ensureOpen($branch, $data['date']);
            $doc = SalaryAdvance::create($data + ['branch_id' => $branch->id, 'employee_id' => $employee->id, 'user_id' => $user->id, 'number' => $this->numbers->next($branch, 'salary_advance', (int) substr($data['date'], 0, 4))]);
            $amount = BigDecimal::of($data['amount']);
            $doc->update(['journal_entry_id' => $this->record($user, $branch, $data['date'], "سلفة {$doc->number} للموظف {$employee->name}", $doc, [
                $this->employeeSide($employee->id, $amount), ['account_id' => $data['account_id'], 'amount' => $amount->negated()],
            ])]);
            AuditLogger::log('posted', $doc, [], $branch->id);

            return $doc;
        });
    }

    /** سداد نقدي من الموظف خارج الراتب. */
    public function repay(User $user, SalaryAdvance $advance, string $date, string $amount, int $accountId): void
    {
        $this->run(function () use ($user, $advance, $date, $amount, $accountId) {
            $advance = $this->openAdvance($advance, $date);
            $value = BigDecimal::of($amount);
            $this->ensure($value->isLessThanOrEqualTo((string) $advance->left()), __('المبلغ أكبر من المتبقي على السلفة.'));
            $entry = $this->record($user, $advance->branch, $date, "سداد السلفة {$advance->number}", $advance, [['account_id' => $accountId, 'amount' => $value], $this->employeeSide($advance->employee_id, $value->negated())]);
            $advance->repayments()->create(['date' => $date, 'amount' => $amount, 'journal_entry_id' => $entry]);
            $advance->update(['repaid' => (string) $value->plus($advance->repaid)]);
            AuditLogger::log('repaid', $advance, [], $advance->branch_id);
        });
    }

    public function cancelAdvance(User $user, SalaryAdvance $advance, string $date): void
    {
        $this->run(function () use ($user, $advance, $date) {
            $advance = $this->openAdvance($advance, $date);
            $this->ensure((float) $advance->repaid === 0.0, __('سُدد جزء من السلفة، فلا يمكن إلغاؤها.'));
            $this->journal->reverse($advance->entry, $user, $date);
            $advance->update(['status' => 'cancelled']);
            AuditLogger::log('cancelled', $advance, [], $advance->branch_id);
        });
    }

    public function outstanding(int $branchId, int $employeeId): string
    {
        return (string) SalaryAdvance::where('branch_id', $branchId)->where('employee_id', $employeeId)->where('status', 'posted')->selectRaw('COALESCE(SUM(amount - repaid), 0) as total')->toBase()->value('total');
    }

    private function installment(int $branchId, int $employeeId): string
    {
        return (string) SalaryAdvance::where('branch_id', $branchId)->where('employee_id', $employeeId)->where('status', 'posted')->selectRaw('COALESCE(SUM(LEAST(monthly, amount - repaid)), 0) as total')->toBase()->value('total');
    }

    private function openAdvance(SalaryAdvance $advance, string $date): SalaryAdvance
    {
        $this->begin($advance->branch_id);
        $advance = SalaryAdvance::query()->lockForUpdate()->with('branch', 'entry')->findOrFail($advance->id);
        $this->ensure($advance->status === 'posted', __('السند ملغى من قبل.'));
        $this->ensure($date >= $advance->date->format('Y-m-d'), __('التاريخ يجب ألا يسبق تاريخ السند.'));

        return $advance;
    }

    private function locked(Payroll $payroll, ?string $status = null): Payroll
    {
        $this->begin($payroll->branch_id);
        $payroll = Payroll::query()->lockForUpdate()->with('branch', 'entry', 'payment')->findOrFail($payroll->id);
        $this->ensure($status === null || $payroll->status === $status, __('حالة المسير لا تسمح بهذا الإجراء.'));

        return $payroll;
    }

    private function employeeSide(int $employeeId, BigDecimal $amount): array
    {
        return $this->side('employee_advances', $amount) + ['party_type' => 'employee', 'party_id' => $employeeId];
    }
}

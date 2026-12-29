<?php

namespace App\Modules\HR\Http\Controllers;

use App\Modules\Core\Models\User;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\Leave;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class LeaveController
{
    public function index(Request $request)
    {
        $f = $request->validate(['status' => ['nullable', Rule::in(array_keys(Leave::STATUSES))]]);

        return view('hr.leaves', [
            'leaves' => Leave::with('employee')->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v))->latest('from_date')->latest('id')->paginate(25)->withQueryString(),
            'employees' => Employee::working()->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'employee_id' => ['required', 'integer'], 'type' => ['required', Rule::in(array_keys(Leave::TYPES))],
            'from_date' => ['required', 'date_format:Y-m-d'], 'to_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:from_date'], 'notes' => ['nullable', 'string', 'max:255'],
        ]);
        $employee = Employee::findOrFail($data['employee_id']);
        $leave = self::record($employee, $data, $request->user());

        return redirect()->route('leaves.index')->with('ok', __('سُجل طلب إجازة :v1، ومدتها :v2 يوم.', ['v1' => $employee->name, 'v2' => $leave->days]));
    }

    /** @param array{type: string, from_date: string, to_date: string, notes?: ?string} $data */
    public static function record(Employee $employee, array $data, User $user, ?User $approver = null): Leave
    {
        $days = (int) CarbonImmutable::parse($data['from_date'])->diffInDays(CarbonImmutable::parse($data['to_date'])) + 1;
        if ($days > 366) {
            throw ValidationException::withMessages(['to_date' => __('مدة الإجازة أكبر من سنة.')]);
        }

        return DB::transaction(function () use ($user, $approver, $employee, $data, $days) {
            Employee::withoutGlobalScopes()->lockForUpdate()->find($employee->id);
            if ($employee->leaves()->withoutGlobalScopes()->where('status', '!=', 'rejected')->where('from_date', '<=', $data['to_date'])->where('to_date', '>=', $data['from_date'])->exists()) {
                throw ValidationException::withMessages(['from_date' => __('للموظف إجازة أخرى في هذه المدة.')]);
            }
            $leave = Leave::create(['employee_id' => $employee->id, 'branch_id' => $employee->branch_id] + $data + [ 'days' => $days, 'status' => $approver ? 'approved' : 'pending', 'decided_by' => $approver?->id, 'user_id' => $user->id])->setRelation('employee', $employee);
            AuditLogger::log('created', $leave, [], $employee->branch_id);

            return $leave;
        });
    }

    public function decide(Request $request, Leave $leave)
    {
        $status = $request->validate(['status' => ['required', Rule::in(['approved', 'rejected'])]])['status'];
        // المقبولة يمكن إلغاؤها، والمرفوضة نهائية
        if (! in_array($status, ['pending' => ['approved', 'rejected'], 'approved' => ['rejected']][$leave->status] ?? [], true)) {
            throw ValidationException::withMessages(['status' => __('سبق البت في هذه الإجازة.')]);
        }
        $leave->update(['status' => $status, 'decided_by' => $request->user()->id]);
        AuditLogger::log($status, $leave->load('employee'), [], $leave->branch_id);

        return back()->with('ok', $status === 'approved' ? __('قُبلت الإجازة.') : __('رُفضت الإجازة.'));
    }
}

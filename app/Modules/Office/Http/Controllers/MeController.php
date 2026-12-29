<?php

namespace App\Modules\Office\Http\Controllers;

use App\Modules\Core\Models\Branch;
use App\Modules\HR\Models\AttendanceRecord;
use App\Modules\HR\Models\Payroll;
use App\Modules\HR\Models\PayrollLine;
use App\Modules\HR\Services\PayrollService;
use App\Modules\Office\Models\EmployeeRequest;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/** حساب الموظف: راتبه وخصمياته وحضوره ورصيده. لا يرى فيه إلا بياناته. */
class MeController
{
    public function show(Request $request, PayrollService $payroll)
    {
        $e = $request->user()->employee;
        if (! $e) {
            return view('office.me-none');
        }
        $month = CarbonImmutable::today()->startOfMonth();
        $lines = PayrollLine::where('employee_id', $e->id)->with(['payroll' => fn ($q) => $q->withoutGlobalScopes()])->latest('id')->get()->filter(fn ($l) => $l->payroll->status !== 'draft')->values();
        $done = $lines->contains(fn ($l) => $l->payroll->month->equalTo($month));
        $owed = round((float) $lines->filter(fn ($l) => $l->payroll->status === 'posted')->sum('net'), 2);
        $debt = round($e->advances()->withoutGlobalScopes()->where('status', 'posted')->get()->sum(fn ($a) => $a->left()), 2);

        return view('office.me', [
            'e' => $e->load(['branch', 'shift']), 'month' => $month, 'line' => $done ? null : $payroll->estimate($e, $month), 'slips' => $lines->take(12), 'owed' => $owed, 'debt' => $debt,
            'advances' => $e->advances()->withoutGlobalScopes()->where('status', 'posted')->latest('id')->limit(10)->get(), 'leaves' => $e->leaves()->withoutGlobalScopes()->latest('from_date')->limit(8)->get(),
            'days' => AttendanceRecord::withoutGlobalScopes()->where('employee_id', $e->id)->where('date', '>=', $month->subMonth()->format('Y-m-d'))->orderByDesc('date')->limit(40)->get()->filter(fn ($d) => $d->absent || $d->late_minutes || (float) $d->overtime_hours)->values(),
            'bankPending' => EmployeeRequest::withoutGlobalScopes()->where('employee_id', $e->id)->where('type', 'bank')->where('status', 'pending')->exists(),
        ]);
    }

    public function update(Request $request)
    {
        $e = $request->user()->employee ?? abort(404);
        $e->update($request->validate(['phone' => ['nullable', 'string', 'max:30'], 'email' => ['nullable', 'email:rfc', 'max:150']]));

        return back()->with('ok', __('حُفظت بياناتك.'));
    }

    public function slip(Request $request, PayrollLine $line)
    {
        $e = $request->user()->employee;
        abort_unless($e && $line->employee_id === $e->id, 404);
        $payroll = Payroll::withoutGlobalScopes()->where('status', '!=', 'draft')->findOrFail($line->payroll_id);

        return view('hr.slip', ['line' => $line->setRelation('employee', $e), 'payroll' => $payroll->setRelation('branch', Branch::findOrFail($payroll->branch_id))]);
    }
}

<?php

namespace App\Modules\HR\Http\Controllers;

use App\Modules\HR\Models\AttendanceRecord;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\Leave;
use App\Modules\HR\Models\Payroll;
use App\Modules\Purchasing\Http\PurchaseForm;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** ورقة حضور يومية للفرع. الأصل الحضور، ويُسجل ما خالفه فقط. */
class AttendanceController
{
    public function index(Request $request)
    {
        $branch = PurchaseForm::branch();
        $date = $request->validate(['date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today']])['date'] ?? now()->format('Y-m-d');

        return view('hr.attendance', [
            'branch' => $branch, 'date' => $date, 'employees' => $employees = $this->employees($branch->id, $date)->get(), 'locked' => $this->locked($branch->id, $date),
            'records' => AttendanceRecord::where('date', $date)->whereIn('employee_id', $employees->modelKeys())->get()->keyBy('employee_id'),
            'leaves' => Leave::where('status', 'approved')->where('from_date', '<=', $date)->where('to_date', '>=', $date)->pluck('type', 'employee_id'),
        ]);
    }

    public function store(Request $request)
    {
        $branch = PurchaseForm::posted($request);
        $data = $request->validate([
            'date' => PurchaseForm::DATE, 'rows' => ['required', 'array', 'max:1000'], 'rows.*.absent' => ['nullable', 'boolean'], 'rows.*.excused' => ['nullable', 'boolean'],
            'rows.*.late_minutes' => ['nullable', 'integer', 'between:0,600'], 'rows.*.overtime_hours' => ['nullable', 'numeric', 'decimal:0,2', 'between:0,16'], 'rows.*.notes' => ['nullable', 'string', 'max:255'],
        ]);
        if ($this->locked($branch->id, $data['date'])) {
            throw ValidationException::withMessages(['date' => __('رواتب هذا الشهر مرحّلة، فلا يتغير حضوره.')]);
        }
        DB::transaction(function () use ($branch, $data) {
            foreach ($this->employees($branch->id, $data['date'])->whereIn('id', array_keys($data['rows']))->pluck('id') as $id) {
                $r = $data['rows'][$id];
                $absent = (bool) ($r['absent'] ?? false);
                $row = ['absent' => $absent, 'excused' => $absent && ($r['excused'] ?? false), 'late_minutes' => (int) ($r['late_minutes'] ?? 0), 'overtime_hours' => $r['overtime_hours'] ?? 0, 'notes' => $r['notes'] ?? null];
                // الغائب لا تأخير له ولا إضافي
                $row = $row['absent'] ? ['late_minutes' => 0, 'overtime_hours' => 0] + $row : $row;
                $key = ['employee_id' => $id, 'date' => $data['date']];
                $old = AttendanceRecord::where($key)->first();
                if ($old?->source === 'device') {
                    // تصحيح ما حسبه الجهاز يثبت، ولا يغيره الاحتساب مرة أخرى
                    $old->fill($row)->isDirty() && $old->fill(['source' => 'manual'])->save();

                    continue;
                }
                array_filter($row, fn ($v) => (bool) $v && $v !== '0.00' && $v !== '0.0') ? AttendanceRecord::updateOrCreate($key, $row + ['branch_id' => $branch->id]) : AttendanceRecord::where($key)->delete();
            }
        });

        return redirect()->route('attendance.index', ['date' => $data['date']])->with('ok', __('حُفظ حضور يوم :v1.', ['v1' => $data['date']]));
    }

    private function employees(int $branchId, string $date)
    {
        return Employee::where('branch_id', $branchId)->where('hired_on', '<=', $date)->where(fn ($q) => $q->whereNull('left_on')->orWhere('left_on', '>=', $date))->orderBy('number');
    }

    private function locked(int $branchId, string $date): bool
    {
        return Payroll::where('branch_id', $branchId)->where('month', substr($date, 0, 7).'-01')->where('status', '!=', 'draft')->exists();
    }
}

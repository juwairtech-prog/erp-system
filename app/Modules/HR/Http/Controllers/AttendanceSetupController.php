<?php

namespace App\Modules\HR\Http\Controllers;

use App\Modules\Core\Services\AuditLogger;
use App\Modules\HR\Models\AttendanceDevice;
use App\Modules\HR\Models\AttendanceRecord;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\Holiday;
use App\Modules\HR\Models\Shift;
use App\Modules\HR\Services\Punches;
use App\Modules\Platform\Services\Tenancy;
use App\Modules\Purchasing\Http\PurchaseForm;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** أوقات الدوام والعطل وأجهزة البصمة، واحتساب الحضور منها. */
class AttendanceSetupController
{
    public function show()
    {
        $branch = PurchaseForm::branch();

        return view('hr.attendance-setup', [
            'branch' => $branch, 'shifts' => Shift::orderBy('id')->get(), 'holidays' => Holiday::where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $branch->id))->where('to_date', '>=', now()->subMonths(6))->orderBy('from_date')->get(),
            'devices' => AttendanceDevice::orderBy('id')->get(), 'employees' => Employee::working()->orderBy('number')->get(),
            'unknown' => DB::table('attendance_punches')->where('branch_id', $branch->id)->where('punched_at', '>=', now()->subDays(60))->whereNotIn('code', Employee::where('branch_id', $branch->id)->whereNotNull('device_code')->pluck('device_code'))->distinct()->orderBy('code')->limit(50)->pluck('code'),
        ]);
    }

    public function calculate(Request $request, Punches $punches)
    {
        $branch = PurchaseForm::posted($request);
        $d = $request->validate(['from' => PurchaseForm::DATE, 'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from', 'before_or_equal:today']]);
        if (now()->parse($d['from'])->diffInDays($d['to']) > 62) {
            throw ValidationException::withMessages(['to' => __('احسب شهرين على الأكثر في المرة الواحدة.')]);
        }
        $r = $punches->calculate($branch, $d['from'], $d['to']);
        AuditLogger::log('attendance_calculated', null, ['new' => ['from_date' => $d['from'], 'to_date' => $d['to']]], $branch->id);

        return back()->with('ok', __('حُسب :v1 يوم: :v2 غياب و:v3 تأخير.', ['v1' => $r['days'], 'v2' => $r['absent'], 'v3' => $r['late']]).($r['skipped'] ? ' '.__('أيام بلا أي بصمة لم تُحسب: :v1', ['v1' => implode('، ', array_slice($r['skipped'], 0, 10))]) : ''));
    }

    public function import(Request $request, Punches $punches)
    {
        $branch = PurchaseForm::posted($request);
        $file = $request->validate(['file' => ['required', 'file', 'max:5120', 'extensions:dat,txt,csv']])['file'];
        $count = $punches->store($branch->id, null, $file->getContent());
        if (! $count) {
            throw ValidationException::withMessages(['file' => __('لا توجد بصمات مقروءة في الملف. كل سطر يبدأ برقم الموظف ثم التاريخ والوقت.')]);
        }

        return back()->with('ok', __('قُرئت :v1 بصمة. احتسب الحضور الآن.', ['v1' => $count]));
    }

    public function shift(Request $request)
    {
        $d = $request->validate(['shift_id' => ['nullable', 'exists:shifts,id'], 'name' => ['required', 'string', 'max:60'], 'starts_at' => ['required', 'date_format:H:i'], 'ends_at' => ['required', 'date_format:H:i', 'different:starts_at'],
            'grace_minutes' => ['required', 'integer', 'between:0,120'], 'off_days' => ['array'], 'off_days.*' => ['integer', 'between:0,6']]);
        $shift = Shift::findOr($d['shift_id'] ?? 0, fn () => new Shift);
        $shift->fill(['name' => $d['name'], 'starts_at' => $d['starts_at'], 'ends_at' => $d['ends_at'], 'grace_minutes' => $d['grace_minutes'], 'off_days' => implode(',', $d['off_days'] ?? []), 'counts_overtime' => $request->boolean('counts_overtime')])->save();

        return back()->with('ok', __('حُفظ الدوام :v1.', ['v1' => $shift->name]));
    }

    public function deleteShift(Shift $shift)
    {
        if (Employee::withoutGlobalScopes()->where('shift_id', $shift->id)->exists()) {
            throw ValidationException::withMessages(['shift' => __('الدوام مرتبط بموظفين. انقلهم إلى دوام آخر أولًا.')]);
        }
        $shift->delete();

        return back()->with('ok', __('حُذف الدوام.'));
    }

    public function holiday(Request $request)
    {
        $d = $request->validate(['name' => ['required', 'string', 'max:80'], 'from_date' => ['required', 'date_format:Y-m-d'], 'to_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:from_date']]);
        $all = $request->boolean('all') && $request->user()->all_branches;
        Holiday::create($d + ['branch_id' => $all ? null : PurchaseForm::branch()->id]);

        return back()->with('ok', __('أُضيفت العطلة.'));
    }

    public function deleteHoliday(Request $request, Holiday $holiday)
    {
        abort_unless($holiday->branch_id ? $request->user()->accessibleBranches()->whereKey($holiday->branch_id)->exists() : $request->user()->all_branches, 403);
        $holiday->delete();

        return back()->with('ok', __('حُذفت العطلة.'));
    }

    public function device(Request $request, Tenancy $tenancy)
    {
        $branch = PurchaseForm::posted($request);
        $d = $request->validate(['name' => ['required', 'string', 'max:80'], 'serial' => ['required', 'string', 'regex:/^[\w-]{4,50}$/', Rule::unique('attendance_devices')]]);
        $platform = DB::connection('platform')->table('devices');
        if ($tenancy->company() && ! $platform->insertOrIgnore(['serial' => $d['serial'], 'company_id' => $tenancy->company()->id]) && $platform->where('serial', $d['serial'])->value('company_id') !== $tenancy->company()->id) {
            throw ValidationException::withMessages(['serial' => __('هذا الجهاز مسجل عند شركة أخرى. راجع مزود النظام.')]);
        }
        AttendanceDevice::create($d + ['branch_id' => $branch->id]);

        return back()->with('ok', __('أُضيف الجهاز. أدخل عنوان النظام في إعداداته ليبدأ الإرسال.'));
    }

    public function deleteDevice(AttendanceDevice $device)
    {
        DB::connection('platform')->table('devices')->where('serial', $device->serial)->delete();
        $device->delete();

        return back()->with('ok', __('حُذف الجهاز، وبقيت بصماته السابقة.'));
    }

    /** رقم كل موظف في الجهاز ودوامه. */
    public function people(Request $request)
    {
        $rows = $request->validate(['people' => ['required', 'array', 'max:1000'], 'people.*.device_code' => ['nullable', 'string', 'regex:/^[\w-]{1,24}$/'], 'people.*.shift_id' => ['nullable', 'exists:shifts,id']])['people'];
        DB::transaction(function () use ($rows) {
            foreach (Employee::whereIn('id', array_keys($rows))->get() as $e) {
                $e->update(['device_code' => $rows[$e->id]['device_code'] ?? null, 'shift_id' => $rows[$e->id]['shift_id'] ?? null]);
            }
            $twice = Employee::withoutGlobalScopes()->working()->whereNotNull('device_code')->groupBy('branch_id', 'device_code')->havingRaw('COUNT(*) > 1')->value('device_code');
            if ($twice !== null) {
                throw ValidationException::withMessages(['people' => __('رقم الجهاز :v1 مكرر عند موظفين في الفرع نفسه.', ['v1' => $twice])]);
            }
        });

        return back()->with('ok', __('حُفظت أرقام الموظفين ودوامهم.'));
    }

    public function summary(Request $request)
    {
        $branch = PurchaseForm::branch();
        $month = $request->validate(['month' => ['nullable', 'date_format:Y-m']])['month'] ?? now()->format('Y-m');
        $end = now()->parse("$month-01")->endOfMonth()->format('Y-m-d');
        $employees = Employee::where('branch_id', $branch->id)->where('hired_on', '<=', $end)->where(fn ($q) => $q->whereNull('left_on')->orWhere('left_on', '>=', "$month-01"))->orderBy('number')->get();

        return view('hr.attendance-summary', ['branch' => $branch, 'month' => $month, 'employees' => $employees, 'totals' => AttendanceRecord::whereIn('employee_id', $employees->modelKeys())->whereBetween('date', ["$month-01", $end])->groupBy('employee_id')
            ->selectRaw('employee_id, SUM(absent = 1 AND excused = 0) as unexcused, SUM(absent = 1 AND excused = 1) as excused, SUM(late_minutes) as late, SUM(overtime_hours) as overtime')->toBase()->get()->keyBy('employee_id')]);
    }
}

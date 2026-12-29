<?php

namespace App\Modules\HR\Services;

use App\Modules\Core\Models\Branch;
use App\Modules\HR\Models\AttendanceRecord;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\Holiday;
use App\Modules\HR\Models\Leave;
use App\Modules\HR\Models\Payroll;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** البصمات: استقبالها من الجهاز أو من ملفه، ثم تحويلها إلى غياب وتأخير وإضافي. */
class Punches
{
    /** سطور الجهاز: رقم الموظف ثم الوقت، بينهما مسافة جدولة أو فاصلة. @return int عدد السطور المقروءة */
    public function store(int $branchId, ?int $deviceId, string $text): int
    {
        $rows = [];
        $read = 0;
        foreach (preg_split('/\R/', $text) as $line) {
            if (! preg_match('/^\s*"?([\w-]{1,24})"?\s*[\t,;]\s*"?(\d{4})[-\/](\d{2})[-\/](\d{2})[ T](\d{2}):(\d{2})(?::(\d{2}))?/', $line, $m) || ! checkdate((int) $m[3], (int) $m[4], (int) $m[2]) || $m[5] > 23 || $m[6] > 59) {
                continue;
            }
            $at = "$m[2]-$m[3]-$m[4] $m[5]:$m[6]:".min(59, (int) ($m[7] ?? 0));
            // ساعة جهاز خاطئة لا تدخل بصمات من المستقبل
            if ($at <= now()->addDay()->format('Y-m-d H:i:s')) {
                $rows[] = ['branch_id' => $branchId, 'attendance_device_id' => $deviceId, 'code' => $m[1], 'punched_at' => $at];
            }
            $read++;
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('attendance_punches')->insertOrIgnore($chunk);
        }

        return $read;
    }

    /**
     * يحسب أيام الفرع من البصمات. لا يلمس يومًا سجّله الموظف المختص بيده، ولا شهرًا رُحّلت رواتبه.
     * اليوم الذي لم تصل فيه أي بصمة للفرع كله يُتجاوز، فقد يكون الجهاز متوقفًا.
     *
     * @return array{days: int, absent: int, late: int, skipped: list<string>}
     */
    public function calculate(Branch $branch, string $from, string $to): array
    {
        $result = ['days' => 0, 'absent' => 0, 'late' => 0, 'skipped' => []];
        [$start, $end] = [CarbonImmutable::parse($from), min(CarbonImmutable::parse($to), CarbonImmutable::today())];
        $employees = Employee::withoutGlobalScopes()->where('branch_id', $branch->id)->whereNotNull('device_code')->whereNotNull('shift_id')->with('shift')->get();
        $punches = DB::table('attendance_punches')->where('branch_id', $branch->id)->whereBetween('punched_at', [$start->subDay(), $end->addDays(2)])->orderBy('punched_at')->get(['code', 'punched_at'])
            ->map(fn ($p) => [$p->code, CarbonImmutable::parse($p->punched_at)]);
        $byCode = $punches->groupBy(0);
        $worked = $punches->countBy(fn ($p) => $p[1]->format('Y-m-d'));
        $leaves = Leave::withoutGlobalScopes()->whereIn('employee_id', $employees->modelKeys())->where('status', 'approved')->where('from_date', '<=', $end->format('Y-m-d'))->where('to_date', '>=', $start->format('Y-m-d'))->get()->groupBy('employee_id');
        $holidays = Holiday::where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $branch->id))->where('from_date', '<=', $end->format('Y-m-d'))->where('to_date', '>=', $start->format('Y-m-d'))->get();
        $locked = Payroll::withoutGlobalScopes()->where('branch_id', $branch->id)->where('status', '!=', 'draft')->get()->map(fn ($p) => $p->month->format('Y-m'))->all();

        DB::transaction(function () use ($branch, $start, $end, $employees, $byCode, $worked, $leaves, $holidays, $locked, &$result) {
            for ($day = $start; $day <= $end; $day = $day->addDay()) {
                $date = $day->format('Y-m-d');
                if (in_array(substr($date, 0, 7), $locked, true) || $holidays->contains(fn ($h) => $day->betweenIncluded($h->from_date, $h->to_date))) {
                    continue;
                }
                if (! $worked->get($date)) {
                    $result['skipped'][] = $date;

                    continue;
                }
                $result['days']++;
                foreach ($employees as $e) {
                    if ($day < $e->hired_on || ($e->left_on && $day > $e->left_on)) {
                        continue;
                    }
                    $row = $this->day($e, $day, $byCode->get($e->device_code, collect()), (bool) $leaves->get($e->id)?->contains(fn ($l) => $day->betweenIncluded($l->from_date, $l->to_date)));
                    if ($row === false) {
                        continue;
                    }
                    $old = AttendanceRecord::withoutGlobalScopes()->where('employee_id', $e->id)->where('date', $date)->lockForUpdate()->first();
                    if ($old && ($old->source === 'manual' || $old->excused)) {
                        continue;
                    }
                    if ($row === null) {
                        $old?->delete();

                        continue;
                    }
                    $row += ['branch_id' => $branch->id, 'source' => 'device'];
                    $old ? $old->update($row) : AttendanceRecord::create($row + ['employee_id' => $e->id, 'date' => $date]);
                    $result['absent'] += $row['absent'] ? 1 : 0;
                    $result['late'] += $row['late_minutes'] > 0 ? 1 : 0;
                }
            }
        });

        return $result;
    }

    /** نتيجة يوم واحد لموظف: null لا شيء يُسجل، false لم ينته دوامه بعد. */
    private function day(Employee $e, CarbonImmutable $day, $punches, bool $onLeave): array|false|null
    {
        $shift = $e->shift;
        $in = $day->setTimeFromTimeString($shift->starts_at);
        $out = $day->setTimeFromTimeString($shift->ends_at);
        // دوام ليلي ينتهي في اليوم التالي
        $out = $out <= $in ? $out->addDay() : $out;
        if ($out->isFuture()) {
            return false;
        }
        $windowEnd = $in->subHours(4)->addDay();
        $mine = $punches->filter(fn ($p) => $p[1] >= $in->subHours(4) && $p[1] < $windowEnd)->pluck(1)->values();
        $off = in_array($day->dayOfWeek, $shift->off(), true) || $onLeave;
        if ($mine->isEmpty()) {
            return $off ? null : ['absent' => true, 'late_minutes' => 0, 'overtime_hours' => 0, 'notes' => 'لا توجد بصمة'];
        }
        [$first, $last] = [$mine->first(), $mine->last()];
        $note = $first->format('H:i').($mine->count() > 1 ? ' - '.$last->format('H:i') : ' بصمة واحدة');
        $late = $overtime = 0;
        if (! $off) {
            $late = max(0, (int) $in->diffInMinutes($first));
            $late = $late > $shift->grace_minutes ? $late : 0;
            // الخروج المبكر يُحسب مع التأخير
            $early = $mine->count() > 1 ? max(0, (int) $last->diffInMinutes($out)) : 0;
            $late += $early > $shift->grace_minutes ? $early : 0;
        }
        if ($shift->counts_overtime && $mine->count() > 1) {
            // بأرباع الساعة الكاملة. وفي يوم الراحة كل المدة إضافي
            $minutes = $off ? $first->diffInMinutes($last) : max(0, $out->diffInMinutes($last));
            $overtime = min(16, floor($minutes / 15) / 4);
        }

        return $late || $overtime ? ['absent' => false, 'late_minutes' => min(600, $late), 'overtime_hours' => $overtime, 'notes' => $note] : null;
    }
}

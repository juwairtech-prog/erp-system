<?php

namespace App\Modules\Office\Services;

use App\Modules\Core\Models\Setting;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\Leave;
use Carbon\CarbonImmutable;

/** يملأ القالب ببيانات الموظف والشركة والطلب. */
class LetterText
{
    /** الكلمات التي يستبدلها النظام في القوالب، وشرح كل منها. */
    public const WORDS = ['company' => 'اسم الشركة', 'employee' => 'اسم الموظف', 'number' => 'الرقم الوظيفي', 'job' => 'الوظيفة', 'department' => 'القسم', 'branch' => 'الفرع', 'hired_on' => 'تاريخ التعيين', 'date' => 'تاريخ اليوم', 'salary' => 'إجمالي الراتب', 'basic' => 'الراتب الأساسي', 'currency' => 'العملة',
        'leave_type' => 'نوع الإجازة', 'from' => 'من تاريخ', 'to' => 'إلى تاريخ', 'days' => 'عدد الأيام', 'amount' => 'المبلغ', 'monthly' => 'القسط الشهري', 'last_day' => 'آخر يوم عمل', 'purpose' => 'الجهة أو الغرض'];

    /** @return array<string, string> */
    public static function person(?Employee $e): array
    {
        $words = ['company' => Setting::get('company_name', ''), 'date' => now()->format('Y-m-d')];

        return $e === null ? $words : $words + [
            'employee' => $e->name, 'number' => $e->number, 'job' => $e->job_title ?: '........', 'department' => $e->department ?: '........', 'branch' => $e->branch->name, 'hired_on' => $e->hired_on->format('Y-m-d'),
            'salary' => number_format($e->salary(), 2), 'basic' => number_format((float) $e->basic, 2), 'currency' => $e->branch->currency->name,
        ];
    }

    /** @return array<string, string> */
    public static function details(array $d): array
    {
        $out = [];
        foreach (['amount', 'monthly'] as $k) {
            isset($d[$k]) && $out[$k] = number_format((float) $d[$k], 2);
        }
        isset($d['leave_type']) && $out['leave_type'] = Leave::TYPES[$d['leave_type']];
        foreach (['from_date' => 'from', 'to_date' => 'to', 'last_day' => 'last_day', 'purpose' => 'purpose'] as $k => $word) {
            isset($d[$k]) && $out[$word] = $d[$k];
        }
        if (isset($d['from_date'], $d['to_date'])) {
            $out['days'] = (string) ((int) CarbonImmutable::parse($d['from_date'])->diffInDays(CarbonImmutable::parse($d['to_date'])) + 1);
        }

        return $out;
    }

    /** @param array<string, string> $words */
    public static function fill(string $text, array $words): string
    {
        return preg_replace_callback('/\{([a-z_]+)\}/', fn ($m) => $words[$m[1]] ?? (isset(self::WORDS[$m[1]]) ? '........' : $m[0]), $text);
    }
}

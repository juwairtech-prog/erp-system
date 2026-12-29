<?php

namespace App\Modules\Office\Support;

use Illuminate\Support\Facades\DB;

/** قوالب جاهزة للطلبات والخطابات. يعدلها مدير الشركة أو يضيف غيرها. */
class DefaultTemplates
{
    public static function install(): void
    {
        foreach (self::all() as [$type, $name, $body]) {
            if (! DB::table('letter_templates')->where('type', $type)->where('name', $name)->exists()) {
                DB::table('letter_templates')->insert(['type' => $type, 'name' => $name, 'body' => $body, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    /** @return list<array{string, string, string}> */
    private static function all(): array
    {
        $hello = "السلام عليكم ورحمة الله وبركاته،\n\n";
        $bye = "\n\nوتفضلوا بقبول التحية والتقدير.";

        return [
            ['leave', 'طلب إجازة', $hello.'أتقدم إليكم بطلب إجازة ({leave_type}) مدتها {days} يوم، من تاريخ {from} إلى تاريخ {to}. وسأسلّم الأعمال التي لدي قبل بداية الإجازة.'.$bye],
            ['advance', 'طلب سلفة', $hello.'أرجو الموافقة على صرف سلفة لي بمبلغ {amount} {currency}، على أن تُخصم من راتبي بقسط شهري قدره {monthly} {currency} حتى السداد.'.$bye],
            ['raise', 'طلب زيادة راتب', $hello."أعمل في {company} بوظيفة {job} منذ {hired_on}. وأرجو النظر في زيادة راتبي بمبلغ {amount} {currency} شهريًا، تقديرًا لما أنجزته خلال هذه المدة ولما أتحمله من مهام.\n\nوأنا مستعد لمناقشة الطلب في الوقت الذي يناسبكم.".$bye],
            ['resignation', 'طلب استقالة', $hello."أتقدم إليكم باستقالتي من وظيفة {job} في {company}، على أن يكون آخر يوم عمل لي {last_day}.\n\nوأشكركم على مدة عملي معكم، وسأتعاون في تسليم مهامي كاملة قبل ذلك التاريخ.".$bye],
            ['certificate', 'خطاب تعريف', "تشهد {company} بأن {employee}، ورقمه الوظيفي {number}، يعمل لديها بوظيفة {job} منذ {hired_on} حتى تاريخه.\n\nوقد أُعطي هذا الخطاب بناءً على طلبه لتقديمه إلى {purpose}، دون أدنى مسؤولية على الشركة تجاه حقوق الغير."],
            ['certificate', 'خطاب تعريف بالراتب', "تشهد {company} بأن {employee}، ورقمه الوظيفي {number}، يعمل لديها بوظيفة {job} منذ {hired_on} حتى تاريخه، ويتقاضى راتبًا شهريًا إجماليًا قدره {salary} {currency}.\n\nوقد أُعطي هذا الخطاب بناءً على طلبه لتقديمه إلى {purpose}، دون أدنى مسؤولية على الشركة تجاه حقوق الغير."],
            ['other', 'طلب عام', $hello.'أرجو التكرم بـ'.$bye],
            ['letter', 'خطاب رسمي', $hello.'بالإشارة إلى الموضوع أعلاه، '.$bye],
        ];
    }
}

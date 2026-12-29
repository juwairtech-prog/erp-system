<?php

namespace App\Modules\Core\Services;

use App\Modules\Core\Models\Branch;
use Illuminate\Support\Facades\DB;
use LogicException;

/** رقم المستند: رقم الفرع - السنة - التسلسل، مثل 13-26-00001. */
class DocumentNumber
{
    public function next(Branch $branch, string $type, int $year): string
    {
        // داخل معاملة حفظ المستند نفسها، فإن فشل الحفظ لا يضيع رقم.
        if (DB::transactionLevel() === 0) {
            throw new LogicException('يُطلب رقم المستند داخل معاملة قاعدة بيانات.');
        }

        $key = ['branch_id' => $branch->id, 'type' => $type, 'year' => $year];
        // زيادة ذرية تقفل الصف قفلًا كاملًا من أول أمر، فلا يتكرر رقم ولا تتعارض عمليتان متزامنتان.
        DB::table('document_sequences')->upsert($key + ['last_number' => 1], array_keys($key), ['last_number' => DB::raw('last_number + 1')]);
        $number = DB::table('document_sequences')->where($key)->value('last_number');

        return sprintf('%d-%02d-%05d', $branch->number, $year % 100, $number);
    }
}

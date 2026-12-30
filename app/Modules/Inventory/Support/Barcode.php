<?php

namespace App\Modules\Inventory\Support;

use App\Modules\Core\Models\Setting;
use Illuminate\Support\Facades\DB;

/** باركود داخلي بصيغة EAN-13 يبدأ بـ 28، وهو نطاق مخصص لاستعمال المتاجر، فلا يطابق باركود مصنع. */
class Barcode
{
    private const PREFIX = '28';

    /** يحجز أرقامًا متتالية لا تتكرر، ولو نُزّل قالبان في الوقت نفسه. @return list<string> */
    public static function reserve(int $count): array
    {
        return DB::transaction(function () use ($count) {
            DB::table('settings')->insertOrIgnore(['key' => 'barcode_next', 'value' => '1']);
            $next = (int) DB::table('settings')->where('key', 'barcode_next')->lockForUpdate()->value('value');
            $codes = [];
            while (count($codes) < $count) {
                $some = array_map(self::make(...), range($next, $next + $count - count($codes) - 1));
                $next += count($some);
                $codes = [...$codes, ...array_diff($some, DB::table('items')->whereIn('barcode', $some)->pluck('barcode')->all())];
            }
            Setting::put('barcode_next', (string) $next);

            return $codes;
        });
    }

    public static function make(int $number): string
    {
        $base = self::PREFIX.str_pad((string) $number, 10, '0', STR_PAD_LEFT);

        return $base.self::check($base);
    }

    /** خانة التحقق: يقرؤها الماسح ليكتشف الخطأ. */
    public static function check(string $twelve): int
    {
        $sum = 0;
        foreach (str_split($twelve) as $i => $d) {
            $sum += (int) $d * ($i % 2 ? 3 : 1);
        }

        return (10 - $sum % 10) % 10;
    }
}

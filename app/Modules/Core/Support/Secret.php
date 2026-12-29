<?php

namespace App\Modules\Core\Support;

use App\Modules\Core\Models\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/** أسرار التكاملات: تُحفظ مشفرة، ولا تُعرض بعد حفظها. */
class Secret
{
    public static function put(string $key, ?string $value): void
    {
        Setting::put($key, filled($value) ? Crypt::encryptString($value) : null);
    }

    public static function get(string $key): ?string
    {
        try {
            return ($v = Setting::get($key)) ? Crypt::decryptString($v) : null;
        } catch (DecryptException) {
            return null;
        }
    }
}

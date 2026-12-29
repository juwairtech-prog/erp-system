<?php

namespace App\Modules\Platform\Services;

use App\Modules\Platform\Models\PlatformAdmin;
use Com\Tecnick\Barcode\Barcode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** رمز التحقق من تطبيق المصادقة (RFC 6238): 6 أرقام تتغير كل 30 ثانية. */
class TwoFactor
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function secret(): string
    {
        return implode('', array_map(fn () => self::ALPHABET[random_int(0, 31)], range(1, 32)));
    }

    public static function code(string $secret, int $step): string
    {
        $bits = '';
        foreach (str_split($secret) as $c) {
            $bits .= str_pad(decbin(strpos(self::ALPHABET, $c)), 5, '0', STR_PAD_LEFT);
        }
        $key = implode('', array_map(fn ($b) => chr(bindec($b)), array_filter(str_split($bits, 8), fn ($b) => strlen($b) === 8)));
        $hash = hash_hmac('sha1', pack('J', $step), $key, true);
        $offset = ord($hash[19]) & 15;

        return str_pad((string) ((unpack('N', substr($hash, $offset, 4))[1] & 0x7FFFFFFF) % 1000000), 6, '0', STR_PAD_LEFT);
    }

    /** يقبل الرمز مرة واحدة، مع فرق 30 ثانية في ساعة الجهاز، أو رمز استعادة لم يُستعمل. */
    public function accept(PlatformAdmin $admin, string $input): bool
    {
        $input = strtr(preg_replace('/\s+/u', '', $input), array_combine(['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'], array_map('strval', range(0, 9))));

        return DB::connection('platform')->transaction(function () use ($admin, $input) {
            $admin = PlatformAdmin::query()->lockForUpdate()->findOrFail($admin->id);
            $secret = $admin->twoFactorSecret();
            $now = intdiv(now()->timestamp, 30);
            foreach ($secret && preg_match('/^\d{6}$/', $input) ? [$now, $now - 1, $now + 1] : [] as $step) {
                if ($step > $admin->two_factor_last && hash_equals(self::code($secret, $step), $input)) {
                    $admin->forceFill(['two_factor_last' => $step])->save();

                    return true;
                }
            }
            $hash = hash('sha256', mb_strtoupper(str_replace('-', '', $input)));
            $codes = $admin->two_factor_recovery ?? [];
            if (in_array($hash, $codes, true)) {
                $admin->forceFill(['two_factor_recovery' => array_values(array_diff($codes, [$hash]))])->save();

                return true;
            }

            return false;
        });
    }

    /** @return list<string> رموز استعادة تُعرض مرة واحدة، ويُحفظ أثرها فقط */
    public function recovery(PlatformAdmin $admin): array
    {
        $codes = array_map(fn () => strtoupper(Str::random(5).'-'.Str::random(5)), range(1, 8));
        $admin->forceFill(['two_factor_recovery' => array_map(fn ($c) => hash('sha256', str_replace('-', '', $c)), $codes)])->save();

        return $codes;
    }

    public static function qr(PlatformAdmin $admin, string $secret): string
    {
        $uri = 'otpauth://totp/'.rawurlencode('Jwertech:'.$admin->username).'?'.http_build_query(['secret' => $secret, 'issuer' => 'Jwertech'], '', '&', PHP_QUERY_RFC3986);
        $svg = (new Barcode)->getBarcodeObj('QRCODE,M', $uri, -4, -4, 'black', [-4, -4, -4, -4])->setBackgroundColor('white')->getSvgCode();

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}

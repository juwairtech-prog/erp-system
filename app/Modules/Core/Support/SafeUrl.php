<?php

namespace App\Modules\Core\Support;

use Illuminate\Validation\ValidationException;

/**
 * عناوين تكتبها الشركات ويتصل بها الخادم. على خادم مشترك يُرفض أي عنوان داخلي،
 * وإلا وصلت شركة إلى خدمات الخادم نفسه.
 */
class SafeUrl
{
    /** @return list<string> العناوين الرقمية المسموحة للمضيف */
    public static function resolve(string $host): array
    {
        $host = trim($host, '[]');
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);
        if (config('erp.allow_private_hosts')) {
            return $ips;
        }
        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE)) {
                return [];
            }
        }

        return $ips;
    }

    public static function check(string $host, string $field): void
    {
        if (self::resolve($host) === []) {
            throw ValidationException::withMessages([$field => __('العنوان غير معروف أو غير مسموح به: :v1', ['v1' => $host])]);
        }
    }

    /** خيارات اتصال تثبّت العنوان الذي فُحص، وبلا تحويل إلى غيره. */
    public static function options(string $url): array
    {
        $p = parse_url($url);
        $ips = self::resolve($p['host'] ?? '');
        if ($ips === []) {
            throw new \RuntimeException('Host not allowed: '.($p['host'] ?? ''));
        }
        $port = $p['port'] ?? (($p['scheme'] ?? '') === 'http' ? 80 : 443);

        return ['allow_redirects' => false, 'curl' => [CURLOPT_RESOLVE => [trim($p['host'], '[]').":$port:$ips[0]"]]];
    }
}

<?php

namespace App\Modules\Core\Http\Controllers;

use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\StoredFile;
use App\Modules\Core\Services\Storage;
use App\Modules\Platform\Models\Company;
use App\Modules\Platform\Services\Tenancy;
use App\Modules\Platform\Support\Design;

/** اسم التطبيق المثبت وأيقونته: من هوية الشركة، ومن لم ترفع شعارًا تظهر لها أيقونة جويرتك. */
class AppIdentityController
{
    public function __construct(private Tenancy $tenancy) {}

    public function manifest(string $code)
    {
        $company = $this->company($code);
        [$name, $logo] = $this->tenancy->run($company, fn () => [Setting::get('company_name'), Setting::get('logo_file')]);
        $name = $name ?: 'جويرتك';
        $src = fn (string $kind, string $default) => $logo ? route('company.icon', [$company->code, $kind], false)."?v=$logo" : "/icons/$default.png";

        return response()->json([
            'name' => $name, 'short_name' => mb_strimwidth($name, 0, 24, '…'), 'id' => '/c/'.$company->code, 'start_url' => '/c/'.$company->code, 'scope' => '/', 'display' => 'standalone',
            'dir' => 'rtl', 'lang' => 'ar', 'background_color' => '#ffffff', 'theme_color' => Design::of($company)['side'],
            'icons' => [['src' => $src('192', 'icon-192'), 'sizes' => '192x192', 'type' => 'image/png'], ['src' => $src('512', 'icon-512'), 'sizes' => '512x512', 'type' => 'image/png'], ['src' => $src('maskable', 'icon-maskable'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable']],
        ], 200, ['Content-Type' => 'application/manifest+json'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function icon(Storage $storage, string $code, string $kind)
    {
        return $this->tenancy->run($this->company($code), function () use ($storage, $kind) {
            $file = StoredFile::findOrFail((int) Setting::get('logo_file'));
            if ($kind === 'logo') {
                return $storage->response($file, true)->header('Cache-Control', 'public, max-age=604800');
            }
            $size = $kind === 'maskable' ? 512 : (int) $kind;
            $png = $this->square($storage->content($file), $size, $kind === 'maskable' ? 0.62 : 0.84);
            abort_if($png === null, 404);

            return response($png, 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'public, max-age=604800']);
        });
    }

    /** الشعار كاملًا في وسط مربع أبيض، بلا قص ولا مط. */
    private function square(string $content, int $size, float $fill): ?string
    {
        $logo = @imagecreatefromstring($content);
        if (! $logo) {
            return null;
        }
        [$w, $h] = [imagesx($logo), imagesy($logo)];
        $scale = $size * $fill / max($w, $h);
        [$nw, $nh] = [max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale))];
        $out = imagecreatetruecolor($size, $size);
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        imagecopyresampled($out, $logo, intdiv($size - $nw, 2), intdiv($size - $nh, 2), 0, 0, $nw, $nh, $w, $h);
        ob_start();
        imagepng($out, null, 8);

        return ob_get_clean();
    }

    private function company(string $code): Company
    {
        return Company::where('code', mb_strtolower($code))->where('is_ready', true)->firstOrFail();
    }
}

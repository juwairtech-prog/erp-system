<?php

namespace App\Modules\Core\Http\Controllers;

use App\Modules\Core\Models\Setting;
use App\Modules\Platform\Services\Tenancy;

/** بيانات التثبيت: يفتح التطبيق المثبت شركته مباشرة. */
class ManifestController
{
    public function __invoke(Tenancy $tenancy)
    {
        $name = Setting::get('company_name') ?: __('نظام ERP');

        return response()->json([
            'name' => $name, 'short_name' => mb_strimwidth($name, 0, 24, '…'), 'id' => '/c/'.$tenancy->company()->code, 'start_url' => '/c/'.$tenancy->company()->code, 'scope' => '/', 'display' => 'standalone',
            'dir' => app()->getLocale() === 'ar' ? 'rtl' : 'ltr', 'lang' => app()->getLocale(), 'background_color' => '#f3f5f8', 'theme_color' => '#16324f',
            'icons' => [['src' => '/icons/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png'], ['src' => '/icons/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png'], ['src' => '/icons/icon-maskable.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable']],
        ], 200, ['Content-Type' => 'application/manifest+json'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}

@php($company = request()->is('platform', 'platform/*') ? null : app(App\Modules\Platform\Services\Tenancy::class)->company())
@php($app = $company ? rescue(fn () => App\Modules\Core\Models\Setting::whereIn('key', ['company_name', 'logo_file'])->pluck('value', 'key')->all(), [], false) : [])
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
@if (request()->hasSession())<meta name="csrf-token" content="{{ csrf_token() }}">@endif
@if (config('erp.staging'))<meta name="robots" content="noindex">@endif
<title>@yield('title') | {{ ($app['company_name'] ?? null) ?: __('جويرتك') }}</title>
<link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">
@if ($app['logo_file'] ?? null)
<link rel="icon" href="{{ route('company.icon', [$company->code, '192'], false) }}?v={{ $app['logo_file'] }}" type="image/png">
<link rel="apple-touch-icon" href="{{ route('company.icon', [$company->code, '180'], false) }}?v={{ $app['logo_file'] }}">
@else
<link rel="icon" href="/icons/favicon.png" type="image/png">
<link rel="apple-touch-icon" href="/icons/apple-touch-icon.png">
@endif
<meta name="apple-mobile-web-app-title" content="{{ ($app['company_name'] ?? null) ?: __('جويرتك') }}">
<meta name="theme-color" content="#000360">
@if ($company)<link rel="manifest" href="{{ route('company.manifest', $company->code, false) }}">
@elseif (request()->is('platform', 'platform/*'))<link rel="manifest" href="/platform.webmanifest">@endif

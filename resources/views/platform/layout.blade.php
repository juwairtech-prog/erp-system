<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
@include('partials.head')
</head>
<body class="min-h-screen">
<header class="bg-ink text-white"><div class="mx-auto max-w-6xl px-4 lg:px-8 py-3 flex flex-wrap items-center gap-x-6 gap-y-2">
    <img src="/brand/wordmark-white.png" width="840" height="303" alt="{{ __('جويرتك') }}" class="h-10 w-auto">
    <p class="text-lg font-bold">{{ DB::connection('platform')->table('platform_settings')->where('key', 'provider_name')->value('value') ?: __('بوابة مزود النظام') }}</p>
    @php($open = App\Modules\Platform\Models\CompanyRequest::where('status', 'open')->count())
    <nav class="flex flex-wrap gap-1" aria-label="{{ __('القائمة الرئيسية') }}">
        <a class="nav" href="{{ route('platform.home') }}" @if (request()->routeIs('platform.home', 'platform.companies.*') && ! request()->routeIs('platform.companies.design*')) aria-current="page" @endif>{{ __('الشركات') }}</a>
        <a class="nav" href="{{ route('platform.requests') }}" @if (request()->routeIs('platform.requests')) aria-current="page" @endif>{{ __('طلبات الشركات') }}@if ($open) <span class="badge">{{ $open }}</span>@endif</a>
        <a class="nav" href="{{ route('platform.designs') }}" @if (request()->routeIs('platform.designs', 'platform.companies.design*')) aria-current="page" @endif>{{ __('التصاميم والخطوط') }}</a>
        <a class="nav" href="{{ route('platform.offsite') }}" @if (request()->routeIs('platform.offsite')) aria-current="page" @endif>{{ __('النسخ خارج الخادم') }}</a>
        <a class="nav" href="{{ route('platform.account') }}" @if (request()->routeIs('platform.account')) aria-current="page" @endif>{{ __('حسابي وبيانات التواصل') }}</a>
    </nav>
    <div class="ms-auto flex items-center gap-5"><div class="flex items-center gap-4 [&_button]:text-white!">@include('partials.theme')@include('partials.locale')</div><form method="post" action="{{ route('platform.logout') }}">@csrf<button class="cursor-pointer min-h-11">{{ __('خروج') }}</button></form></div>
</div></header>
@include('partials.staging')
<main class="mx-auto max-w-6xl p-4 lg:p-8">
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3"><h1>@yield('title')</h1>@yield('actions')</div>
    @include('partials.errors')
    @yield('content')
</main>
</body>
</html>

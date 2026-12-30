{{-- صفحات ما قبل الدخول والأخطاء. تعمل حتى لو تعذر الوصول إلى قاعدة البيانات --}}
@php($platform = request()->is('platform', 'platform/*'))
@php($tenant = $platform ? null : app(App\Modules\Platform\Services\Tenancy::class)->company())
@php($identity = $tenant ? rescue(fn () => App\Modules\Core\Models\Setting::whereIn('key', ['company_name', 'logo_file'])->pluck('value', 'key')->all(), [], false) : [])
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
@include('partials.head')
</head>
<body class="min-h-screen {{ $tenant && App\Modules\Platform\Support\Design::of($tenant)['login'] === 'center' ? 'guest-center' : 'bg-surface lg:grid lg:grid-cols-[minmax(0,1fr)_minmax(0,44%)]' }}">
<main class="flex flex-col px-5 sm:px-10 pb-10 lg:min-h-screen lg:py-8">
    <div class="order-1 flex justify-end items-center gap-4 min-h-11">@include('partials.theme')@if (Route::has('locale') && request()->hasSession())@include('partials.locale')@endif</div>
    <div class="order-2 guest-box m-auto w-full @yield('width', 'max-w-sm') pt-4 lg:py-8">
        @if ($identity['company_name'] ?? null)
        <div class="mb-7 flex items-center gap-4">
            @if ($identity['logo_file'] ?? null)<img src="{{ route('company.icon', [$tenant->code, 'logo'], false) }}?v={{ $identity['logo_file'] }}" alt="" class="logo h-16 max-w-36 object-contain">@endif
            <p class="text-lg font-bold leading-snug text-heading">{{ $identity['company_name'] }}</p>
        </div>
        @endif
        @include('partials.staging')
        <h1 class="mb-6">@yield('title')</h1>
        @include('partials.errors')
        @yield('content')
    </div>
</main>
<aside class="guest-brand"><img src="/brand/lockup-navy.png" width="960" height="759" alt="{{ __('جويرتك، حلول رقمية متكاملة') }}" class="hidden lg:block w-[72%] max-w-md h-auto"><img src="/brand/wordmark-white.png" width="840" height="303" alt="{{ __('جويرتك') }}" class="lg:hidden h-14 w-auto"></aside>
</body>
</html>

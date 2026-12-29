<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
@include('partials.head')
</head>
<body class="min-h-screen">
<main class="mx-auto px-4 py-10 sm:py-16 @yield('width', 'max-w-md')">
    <div class="mb-2 flex items-center justify-between"><p class="font-semibold text-brand">{{ __('نظام ERP') }}</p>@if (Route::has('locale') && request()->hasSession())@include('partials.locale')@endif</div>
    <h1 class="mb-6">@yield('title')</h1>
    @include('partials.errors')
    @yield('content')
</main>
</body>
</html>

<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
@include('partials.head')
</head>
<body class="min-h-screen">
<header class="bg-ink text-white"><div class="mx-auto max-w-6xl px-4 lg:px-8 py-4 flex flex-wrap items-center gap-x-6 gap-y-2">
    <a class="text-lg font-bold" href="{{ route('platform.home') }}">{{ __('لوحة الاشتراكات') }}</a>
    <a class="text-slate-200 hover:text-white" href="{{ route('home') }}">{{ __('الرجوع إلى نظام شركتي') }}</a>
    <div class="ms-auto flex items-center gap-5"><div class="[&_button]:text-white!">@include('partials.locale')</div><form method="post" action="{{ route('platform.logout') }}">@csrf<button class="cursor-pointer min-h-11">{{ __('خروج') }}</button></form></div>
</div></header>
<main class="mx-auto max-w-6xl p-4 lg:p-8">
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3"><h1>@yield('title')</h1>@yield('actions')</div>
    @include('partials.errors')
    @yield('content')
</main>
</body>
</html>

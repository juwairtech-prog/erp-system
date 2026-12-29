<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
@include('partials.head')
</head>
<body class="min-h-screen">
<main class="mx-auto px-4 py-10 sm:py-16 @yield('width', 'max-w-md')">
    <p class="mb-2 font-semibold text-brand">نظام ERP</p>
    <h1 class="mb-6">@yield('title')</h1>
    @include('partials.errors')
    @yield('content')
</main>
</body>
</html>

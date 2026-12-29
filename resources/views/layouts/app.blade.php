<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
@include('partials.head')
</head>
<body class="min-h-screen lg:grid lg:grid-cols-[16rem_1fr] print:block! print:bg-white">
@inject('current', 'App\Modules\Core\Support\CurrentBranch')
@php($company = App\Modules\Core\Models\Setting::get('company_name', 'نظام ERP'))
<aside class="hidden lg:block print:hidden! bg-ink text-white p-4">
    <p class="px-4 py-3 mb-3 text-lg font-bold leading-snug">{{ $company }}</p>
    <nav class="space-y-1" aria-label="القائمة الرئيسية">@include('partials.nav')</nav>
</aside>
<div class="min-w-0">
    <header class="print:hidden bg-white border-b border-line px-4 lg:px-8 py-3 flex flex-wrap items-center gap-3">
        <details class="lg:hidden relative">
            <summary class="btn-quiet list-none">القائمة</summary>
            <nav class="absolute z-10 start-0 mt-2 w-64 rounded-lg bg-ink p-2 shadow-lg max-h-[80vh] overflow-y-auto" aria-label="القائمة الرئيسية">@include('partials.nav')</nav>
        </details>
        <form method="post" action="{{ route('branches.switch') }}" class="flex items-center gap-2">
            @csrf
            <label for="current-branch" class="text-sm text-muted">الفرع</label>
            <select id="current-branch" name="branch_id" class="field !w-auto max-w-44" onchange="this.form.submit()">
                @if (auth()->user()->all_branches)<option value="">كل الفروع</option>@endif
                @foreach ($current->available() as $b)
                    <option value="{{ $b->id }}" @selected($current->id() === $b->id)>{{ $b->number }} - {{ $b->name }}</option>
                @endforeach
            </select>
            <noscript><button class="btn-quiet">عرض</button></noscript>
        </form>
        <div class="ms-auto flex items-center gap-4">
            <a class="link" href="{{ route('password.edit') }}">{{ auth()->user()->name }}</a>
            <form method="post" action="{{ route('logout') }}">@csrf<button class="cursor-pointer text-muted hover:text-ink min-h-11">خروج</button></form>
        </div>
    </header>
    <main class="p-4 lg:p-8 max-w-6xl">
        <p class="hidden print:block mb-2 font-semibold">{{ $company }}</p>
        <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
            <h1>@yield('title')</h1>
            @yield('actions')
        </div>
        @include('partials.errors')
        @yield('content')
    </main>
</div>
</body>
</html>

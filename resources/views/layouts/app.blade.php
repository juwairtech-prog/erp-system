<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
@include('partials.head')
</head>
<body class="min-h-screen md:grid md:grid-cols-[14rem_minmax(0,1fr)] xl:grid-cols-[16rem_minmax(0,1fr)] print:block! print:bg-white">
@inject('current', 'App\Modules\Core\Support\CurrentBranch')
@php($company = App\Modules\Core\Models\Setting::get('company_name', __('نظام ERP')))
<aside class="hidden md:flex flex-col sticky top-0 h-screen bg-ink text-white print:hidden!">
    <p class="px-6 py-4 text-lg font-bold leading-snug border-b border-ink-soft">{{ $company }}</p>
    <nav id="sidebar" class="grow overflow-y-auto p-3 space-y-0.5" aria-label="{{ __('القائمة الرئيسية') }}">@include('partials.nav')</nav>
</aside>
<div class="min-w-0">
    <header class="print:hidden sticky top-0 z-20 bg-white border-b border-line px-4 lg:px-8 py-3 flex flex-wrap items-center gap-3">
        <details class="md:hidden">
            <summary class="btn-quiet list-none">{{ __('القائمة') }}</summary>
            <nav class="fixed inset-x-0 top-0 bottom-0 z-30 bg-ink p-4 overflow-y-auto" aria-label="{{ __('القائمة الرئيسية') }}">
                <button type="button" class="mb-2 min-h-11 px-4 text-white font-semibold cursor-pointer" onclick="this.closest('details').open = false">{{ __('إغلاق القائمة') }}</button>
                @include('partials.nav')
            </nav>
        </details>
        <form method="post" action="{{ route('branches.switch') }}" class="flex items-center gap-2">
            @csrf
            <label for="current-branch" class="text-sm text-muted">{{ __('الفرع') }}</label>
            <select id="current-branch" name="branch_id" class="field !w-auto max-w-44" onchange="this.form.submit()">
                @if (auth()->user()->all_branches)<option value="">{{ __('كل الفروع') }}</option>@endif
                @foreach ($current->available() as $b)
                    <option value="{{ $b->id }}" @selected($current->id() === $b->id)>{{ $b->number }} - {{ $b->name }}</option>
                @endforeach
            </select>
            <noscript><button class="btn-quiet">{{ __('عرض') }}</button></noscript>
        </form>
        <div class="ms-auto flex items-center gap-4">
            @include('partials.locale')
            <a class="link" href="{{ route('password.edit') }}">{{ auth()->user()->name }}</a>
            <form method="post" action="{{ route('logout') }}">@csrf<button class="cursor-pointer text-muted hover:text-ink min-h-11">{{ __('خروج') }}</button></form>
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
<script>
    // يبقى موضع القائمة كما تركه المستخدم عند الانتقال بين الصفحات
    // النقر المزدوج لا يرسل المستند مرتين
    document.addEventListener('submit', (e) => { if (e.defaultPrevented || e.target.method !== 'post') return; if (e.target.dataset.sent) return e.preventDefault(); e.target.dataset.sent = 1; });
    addEventListener('pageshow', () => document.querySelectorAll('form[data-sent]').forEach(f => delete f.dataset.sent));
    const side = document.getElementById('sidebar');
    // كل الأقسام مفتوحة، ومن يطوي قسمًا يبقى مطويًا على جهازه
    side.querySelector('[aria-current]')?.scrollIntoView({ block: 'nearest' });
    let folded = []; try { folded = JSON.parse(localStorage.getItem('folded') || '[]'); } catch {}
    side.querySelectorAll('details').forEach(d => {
        if (folded.includes(d.dataset.group) && ! d.querySelector('[aria-current]')) d.open = false;
        d.addEventListener('toggle', () => { folded = folded.filter(g => g !== d.dataset.group).concat(d.open ? [] : [d.dataset.group]); try { localStorage.setItem('folded', JSON.stringify(folded)); } catch {} });
    });
    try { side.scrollTop = sessionStorage.getItem('side') || 0; } catch {}
    side.querySelector('[aria-current]')?.scrollIntoView({ block: 'nearest' });
    addEventListener('pagehide', () => { try { sessionStorage.setItem('side', side.scrollTop); } catch {} });
</script>
</body>
</html>

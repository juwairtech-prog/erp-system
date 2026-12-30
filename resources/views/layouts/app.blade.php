@php($tenant = app(App\Modules\Platform\Services\Tenancy::class)->company())
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
@include('partials.head')
<script src="/js/app.js?v={{ filemtime(public_path('js/app.js')) }}" defer></script>
@can('work.offline')<script src="/js/work.js?v={{ filemtime(public_path('js/work.js')) }}" defer></script>@endcan
</head>
<body class="min-h-screen md:grid md:grid-cols-[14rem_minmax(0,1fr)] xl:grid-cols-[16rem_minmax(0,1fr)] print:block! print:bg-white" @can('backup.manage') data-backup="{{ $tenant?->id }}-{{ auth()->id() }}" @endcan>
@inject('current', 'App\Modules\Core\Support\CurrentBranch')
@php($company = App\Modules\Core\Models\Setting::get('company_name', __('نظام ERP')))
@php($logo = App\Modules\Core\Models\Setting::get('logo_file'))
@php($unread = App\Modules\Office\Services\Messenger::unread(auth()->user()))
@php($unreadChat = array_sum(app(App\Modules\Office\Services\Chat::class)->unreadByRoom(auth()->user())))
@php($help = App\Modules\Office\Support\ScreenHelp::for(Route::currentRouteName(), auth()->user()))
<aside class="hidden md:flex flex-col sticky top-0 h-screen bg-side text-side-text print:hidden!">
    <a href="{{ route('home') }}" class="px-5 py-4 flex items-center gap-3 text-lg font-bold leading-snug border-b border-side-soft">@if ($logo)<img src="{{ route('brand', 'logo') }}?v={{ $logo }}" alt="" class="size-11 shrink-0 rounded-md bg-white object-contain p-1">@endif<span>{{ $company }}</span></a>
    <nav id="sidebar" class="grow overflow-y-auto p-3 space-y-0.5" aria-label="{{ __('القائمة الرئيسية') }}">@include('partials.nav')</nav>
</aside>
<div class="min-w-0">
    <header class="print:hidden sticky top-0 z-20 bg-surface border-b border-line px-4 lg:px-8 py-3 flex flex-wrap items-center gap-3">
        <details class="md:hidden">
            <summary class="btn-quiet list-none">{{ __('القائمة') }}</summary>
            <nav class="fixed inset-x-0 top-0 bottom-0 z-30 bg-side text-side-text p-4 overflow-y-auto" aria-label="{{ __('القائمة الرئيسية') }}">
                <button type="button" class="mb-2 min-h-11 px-4 font-semibold cursor-pointer" onclick="this.closest('details').open = false">{{ __('إغلاق القائمة') }}</button>
                @include('partials.nav', ['menu' => 'menu-mobile'])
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
        <div class="ms-auto max-sm:w-full flex flex-wrap items-center gap-4 max-sm:gap-x-2 max-sm:justify-between">
            @include('partials.theme')
            @include('partials.locale')
            @if ($help)<button type="button" id="help-open" class="min-h-11 cursor-pointer font-semibold text-accent underline underline-offset-4">{{ __('ساعدني') }}</button>@endif
            <a class="relative inline-flex items-center min-h-11 text-heading" href="{{ route('chat.index') }}" aria-label="{{ __('المحادثات') }}"><svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true"><path d="M4 5h16v11H11l-4.500 4V16H4z"/></svg><span class="badge absolute top-0 -end-2" data-unread="chat" @unless ($unreadChat) hidden @endunless>{{ $unreadChat }}</span></a>
            <a class="relative inline-flex items-center min-h-11 text-heading" href="{{ route('messages.index') }}" aria-label="{{ __('الرسائل') }} {{ $unread ?: '' }}"><svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M4 7l8 6 8-6"/></svg><span class="badge absolute top-0 -end-2" data-unread="messages" @unless ($unread) hidden @endunless>{{ $unread }}</span></a>
            <a class="link flex items-center gap-2" href="{{ route('password.edit') }}"><x-avatar :user="auth()->user()" /><span class="max-sm:sr-only">{{ auth()->user()->name }}</span></a>
            <form method="post" action="{{ route('logout') }}">@csrf<button class="cursor-pointer text-muted hover:text-heading min-h-11">{{ __('خروج') }}</button></form>
        </div>
    </header>
    @include('partials.staging')
    <main class="p-4 lg:p-8 max-w-6xl">
        <div class="print-head hidden print:flex items-center gap-4 mb-4 pb-3 border-b border-line">@if ($logo)<img src="{{ route('brand', 'logo') }}?v={{ $logo }}" alt="" class="h-14 max-w-40 object-contain">@endif<p class="text-lg font-bold">{{ $company }}</p></div>
        <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
            <h1>@yield('title')</h1>
            @yield('actions')
        </div>
        <div id="install" hidden class="mb-5 rounded-md border border-line bg-surface px-4 py-3 flex flex-wrap items-center gap-3 print:hidden"><p class="grow">{{ __('ثبّت النظام كتطبيق على جهازك ليفتح مباشرة.') }} <span data-ios hidden>{{ __('اضغط زر المشاركة ثم «إضافة إلى الشاشة الرئيسية».') }}</span></p><button type="button" class="btn" data-yes>{{ __('تثبيت') }}</button><button type="button" class="btn-quiet" data-no>{{ __('لاحقًا') }}</button></div>
        <div id="backup-due" hidden class="mb-5 rounded-md border border-amber-300 bg-amber-50 text-amber-900 px-4 py-3 flex flex-wrap items-center gap-3 print:hidden"><span class="grow">{{ __('نسخة اليوم لم تُحفظ بعد. المتصفح يحتاج إلى إذنك لفتح المجلد.') }}</span><button type="button" class="btn-quiet">{{ __('حفظ النسخة') }}</button></div>
        @php($subscription = $tenant)
        @if (auth()->user()->role->is_system && $subscription?->daysLeft() !== null && $subscription->daysLeft() <= 14)
        <p class="mb-5 rounded-md border border-amber-300 bg-amber-50 px-4 py-3 text-amber-900 print:hidden">{{ $subscription->state() === 'grace' ? __('انتهى اشتراككم. سيتوقف النظام بعد :v1 يوم إن لم يُجدد.', ['v1' => $subscription->graceLeft() + 1]) : __('ينتهي اشتراككم في :v1. جددوه ليستمر العمل دون توقف.', ['v1' => $subscription->ends_on->format('Y-m-d')]) }} {{ DB::connection('platform')->table('platform_settings')->where('key', 'support')->value('value') }}</p>
        @endif
        @include('partials.errors')
        @yield('content')
    </main>
</div>
@includeWhen($help, 'partials.help')
<script>
    // يبقى موضع القائمة كما تركه المستخدم عند الانتقال بين الصفحات
    // النقر المزدوج لا يرسل المستند مرتين
    document.addEventListener('submit', (e) => { if (e.defaultPrevented || e.target.method !== 'post' || 'download' in e.target.dataset) return; if (e.target.dataset.sent) return e.preventDefault(); e.target.dataset.sent = 1; });
    addEventListener('pageshow', () => document.querySelectorAll('form[data-sent]').forEach(f => delete f.dataset.sent));
    const side = document.getElementById('sidebar');
    try { side.scrollTop = sessionStorage.getItem('side') || 0; } catch {}
    side.querySelector('[aria-current]')?.scrollIntoView({ block: 'nearest' });
    addEventListener('pagehide', () => { try { sessionStorage.setItem('side', side.scrollTop); } catch {} });
</script>
</body>
</html>

@php($groups = [
    '' => [['home', 'الرئيسية', null, 'home']],
    'المحاسبة' => [
        ['journal.index', 'القيود اليومية', 'journal.view', 'journal.*'],
        ['reports.trial-balance', 'ميزان المراجعة', 'reports.view', 'reports.trial-balance'],
        ['reports.statement', 'كشف حساب', 'reports.view', 'reports.statement'],
        ['accounts.index', 'دليل الحسابات', 'accounts.view', 'accounts.*'],
        ['rates.index', 'أسعار الصرف', 'rates.manage', 'rates.*'],
        ['periods.index', 'إقفال الفترات', 'periods.manage', 'periods.*'],
    ],
    'الإدارة' => [
        ['branches.index', 'الفروع', 'branches.view', 'branches.*'],
        ['users.index', 'المستخدمون', 'users.view', 'users.*'],
        ['roles.index', 'الأدوار والصلاحيات', 'roles.manage', 'roles.*'],
        ['settings.edit', 'إعدادات الشركة', 'settings.manage', 'settings.*'],
        ['audit.index', 'سجل العمليات', 'audit.view', 'audit.*'],
    ],
])
@foreach ($groups as $title => $items)
    @php($items = array_filter($items, fn ($i) => ! $i[2] || auth()->user()->can($i[2])))
    @if ($items && $title)<p class="px-4 pt-4 pb-1 text-sm text-slate-400">{{ $title }}</p>@endif
    @foreach ($items as [$route, $label, $permission, $pattern])
        <a class="nav" href="{{ route($route) }}" @if (request()->routeIs($pattern)) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
@endforeach

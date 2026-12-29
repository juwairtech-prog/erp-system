@php($groups = [
    '' => [['home', __('الرئيسية'), null, 'home']],
    __('المخزون') => [
        ['items.index', __('الأصناف'), 'inventory.view', 'items.*'],
        ['stock.index', __('أرصدة المخزون'), 'inventory.view', 'stock.*'],
        ['adjustments.index', __('إدخال وإخراج'), 'stock.adjust', 'adjustments.*'],
        ['transfers.index', __('التحويلات'), 'stock.transfer', 'transfers.*'],
        ['counts.index', __('الجرد'), 'stock.count', 'counts.*'],
        ['warehouses.index', __('المستودعات'), 'warehouses.manage', 'warehouses.*'],
    ],
    __('المحاسبة') => [
        ['journal.index', __('القيود اليومية'), 'journal.view', 'journal.*'],
        ['reports.trial-balance', __('ميزان المراجعة'), 'reports.view', 'reports.trial-balance'],
        ['reports.statement', __('كشف حساب'), 'reports.view', 'reports.statement'],
        ['accounts.index', __('دليل الحسابات'), 'accounts.view', 'accounts.*'],
        ['rates.index', __('أسعار الصرف'), 'rates.manage', 'rates.*'],
        ['periods.index', __('إقفال الفترات'), 'periods.manage', 'periods.*'],
    ],
    __('الإدارة') => [
        ['branches.index', __('الفروع'), 'branches.view', 'branches.*'],
        ['users.index', __('المستخدمون'), 'users.view', 'users.*'],
        ['roles.index', __('الأدوار والصلاحيات'), 'roles.manage', 'roles.*'],
        ['settings.edit', __('إعدادات الشركة'), 'settings.manage', 'settings.*'],
        ['audit.index', __('سجل العمليات'), 'audit.view', 'audit.*'],
    ],
])
@foreach ($groups as $title => $items)
    @php($items = array_filter($items, fn ($i) => ! $i[2] || auth()->user()->can($i[2])))
    @if ($items && $title)<p class="nav-title">{{ $title }}</p>@endif
    @foreach ($items as [$route, $label, $permission, $pattern])
        <a class="nav" href="{{ route($route) }}" @if (request()->routeIs($pattern)) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
@endforeach

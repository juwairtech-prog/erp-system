@php($items = [
    ['home', 'الرئيسية', null, 'home'],
    ['branches.index', 'الفروع', 'branches.view', 'branches.*'],
    ['users.index', 'المستخدمون', 'users.view', 'users.*'],
    ['roles.index', 'الأدوار والصلاحيات', 'roles.manage', 'roles.*'],
    ['settings.edit', 'إعدادات الشركة', 'settings.manage', 'settings.*'],
    ['audit.index', 'سجل العمليات', 'audit.view', 'audit.*'],
])
@foreach ($items as [$route, $label, $permission, $pattern])
    @if (! $permission || auth()->user()->can($permission))
        <a class="nav" href="{{ route($route) }}" @if (request()->routeIs($pattern)) aria-current="page" @endif>{{ $label }}</a>
    @endif
@endforeach

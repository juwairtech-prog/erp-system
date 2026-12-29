<a class="nav-main" href="{{ route('home') }}" @if (request()->routeIs('home')) aria-current="page" @endif>{{ __('الرئيسية') }}</a>
@foreach (App\Modules\Core\Support\Menu::groups() as $title => $items)
@php($open = collect($items)->contains(fn ($i) => request()->routeIs($i[3])))
<details name="{{ $menu ?? 'menu' }}" class="group" @if ($open) open @endif>
    <summary class="nav-main {{ $open ? 'text-white font-semibold' : '' }}">{{ $title }}<svg class="size-4 shrink-0 transition-transform group-open:rotate-180" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M5 8l5 5 5-5"/></svg></summary>
    <div class="ms-4 my-1 border-s border-ink-soft ps-2 space-y-0.5">
    @foreach ($items as $i)<a class="nav" href="{{ route(...(array) $i[0]) }}" @if (request()->routeIs($i[3]) && ($i[3] !== 'dashboards.show' || url()->current() === route(...$i[0]))) aria-current="page" @endif>{{ $i[1] }}</a>@endforeach
    </div>
</details>
@endforeach
<a class="nav mt-3 text-sm text-slate-300!" href="{{ route('updates') }}" @if (request()->routeIs('updates')) aria-current="page" @endif>{{ __('الإصدار') }} <bdi dir="ltr" class="num">{{ App\Modules\Platform\Support\Changelog::current() }}</bdi></a>

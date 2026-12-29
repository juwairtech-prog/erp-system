@foreach (App\Modules\Core\Support\Menu::sidebar() as $title => $items)
    @if ($title)<p class="nav-title">{{ $title }}</p>@endif
    @foreach ($items as $i)
        <a class="nav" href="{{ route(...(array) $i[0]) }}" @if (request()->routeIs($i[3])) aria-current="page" @endif>{{ $i[1] }}</a>
    @endforeach
@endforeach

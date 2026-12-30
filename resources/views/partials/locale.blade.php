<form method="post" action="{{ route('locale') }}">@csrf
    @if (app()->getLocale() === 'ar')<button name="locale" value="en" lang="en" class="cursor-pointer min-h-11 text-accent font-semibold">English</button>
    @else<button name="locale" value="ar" lang="ar" class="cursor-pointer min-h-11 text-accent font-semibold">&#1575;&#1604;&#1593;&#1585;&#1576;&#1610;&#1577;</button>@endif
</form>

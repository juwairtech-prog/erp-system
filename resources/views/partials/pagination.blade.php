@if ($paginator->hasPages())
    <nav class="mt-5 flex items-center gap-3" aria-label="{{ __('الصفحات') }}">
        @if (! $paginator->onFirstPage())<a class="btn-quiet" href="{{ $paginator->previousPageUrl() }}">{{ __('السابق') }}</a>@endif
        <span class="text-muted">{{ __('صفحة') }} <span class="num">{{ $paginator->currentPage() }}</span> {{ __('من') }} <span class="num">{{ $paginator->lastPage() }}</span></span>
        @if ($paginator->hasMorePages())<a class="btn-quiet" href="{{ $paginator->nextPageUrl() }}">{{ __('التالي') }}</a>@endif
    </nav>
@endif

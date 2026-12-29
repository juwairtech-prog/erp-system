@if ($paginator->hasPages())
    <nav class="mt-5 flex items-center gap-3" aria-label="الصفحات">
        @if (! $paginator->onFirstPage())<a class="btn-quiet" href="{{ $paginator->previousPageUrl() }}">السابق</a>@endif
        <span class="text-muted">صفحة <span class="num">{{ $paginator->currentPage() }}</span> من <span class="num">{{ $paginator->lastPage() }}</span></span>
        @if ($paginator->hasMorePages())<a class="btn-quiet" href="{{ $paginator->nextPageUrl() }}">التالي</a>@endif
    </nav>
@endif

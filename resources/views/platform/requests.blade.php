@extends('platform.layout')
@section('title', __('طلبات الشركات'))
@section('content')
<div class="space-y-4 max-w-4xl">
@forelse ($requests as $r)
<article class="card p-5">
    <div class="flex flex-wrap items-baseline justify-between gap-3"><h2><a class="link" href="{{ route('platform.companies.show', $r->company) }}">{{ $r->company->name }}</a>، {{ __(App\Modules\Platform\Models\CompanyRequest::TYPES[$r->type]) }}</h2><p class="text-sm text-muted"><bdi dir="ltr" class="num">{{ $r->created_at->format('Y-m-d H:i') }}</bdi></p></div>
    <p class="my-3 whitespace-pre-line">{{ $r->body }}</p>
    <p class="text-muted">{{ __('التواصل') }}: <bdi>{{ $r->contact }}</bdi></p>
    @if ($r->status === 'closed')<p class="mt-3 border-t border-line pt-3 whitespace-pre-line"><span class="font-semibold">{{ __('الرد') }}:</span> {{ $r->reply }}</p>
    @else<form method="post" action="{{ route('platform.requests.reply', $r) }}" class="mt-4 flex flex-wrap gap-3">@csrf<label class="sr-only" for="reply-{{ $r->id }}">{{ __('الرد') }}</label><textarea class="field py-2" rows="2" id="reply-{{ $r->id }}" name="reply" required maxlength="2000" placeholder="{{ __('اكتب الرد') }}"></textarea><button class="btn">{{ __('إرسال الرد') }}</button></form>@endif
</article>
@empty
<p class="card p-6 text-muted">{{ __('لا توجد طلبات. تصلك هنا طلبات التجديد والترقية والمساعدة من الشركات.') }}</p>
@endforelse
</div>
{{ $requests->links() }}
@endsection

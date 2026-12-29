@extends('layouts.app')
@section('title', $thread->first()->subject)
@section('content')
<div class="max-w-3xl space-y-4">
@foreach ($thread as $m)
<article class="card p-5 {{ $m->sender_id === auth()->id() ? 'border-s-4 border-s-brand' : '' }}">
    <header class="mb-3 flex flex-wrap items-center justify-between gap-x-4"><p class="flex flex-wrap items-center gap-x-3">@if ($m->sender)<x-avatar :user="$m->sender" />@endif<strong>{{ $m->sender?->name ?? __('النظام') }}</strong>@if ($m->audience) <span class="text-sm text-muted">{{ __('إلى') }}: {{ __($m->audience) }}</span>@endif</p><bdi dir="ltr" class="num text-sm text-muted">{{ substr($m->created_at, 0, 16) }}</bdi></header>
    <p class="whitespace-pre-line leading-relaxed break-words">{{ $m->body }}</p>
    @if ($m->link)<p class="mt-3"><a class="btn-quiet" href="{{ url($m->link) }}">{{ __('فتح') }}</a></p>@endif
    @if ($m->files->isNotEmpty())<ul class="mt-4 pt-3 border-t border-line space-y-1">@foreach ($m->files as $f)<li><a class="link break-words" href="{{ route('messages.file', [$m, $f]) }}"><bdi>{{ $f->name }}</bdi></a> <span class="text-sm text-muted num">{{ number_format($f->size / 1024) }} KB</span></li>@endforeach</ul>@endif
    @if ($m->sender_id === auth()->id())<p class="mt-3 text-sm text-muted">{{ __('قرأها :v1 من :v2', ['v1' => $m->recipients->filter(fn ($u) => $u->pivot->read_at)->count(), 'v2' => $m->recipients->count()]) }}</p>@endif
</article>
@endforeach
@if ($last)
<form method="post" action="{{ route('messages.store') }}" enctype="multipart/form-data" class="card p-5 space-y-4">@csrf <input type="hidden" name="reply_to" value="{{ $last->id }}">
    <x-area name="body" label="الرد" required rows="4" /><x-files /><button class="btn">{{ __('إرسال الرد') }}</button>
</form>
@endif
</div>
@endsection

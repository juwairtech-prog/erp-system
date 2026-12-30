@extends('layouts.app')
@section('title', __('الرسائل'))
@section('actions')<a class="btn" href="{{ route('messages.create') }}">{{ __('رسالة جديدة') }}</a>@endsection
@section('content')
<div class="mb-5 flex flex-wrap items-center gap-3">
    <a class="{{ $box === 'in' ? 'btn' : 'btn-quiet' }}" href="{{ route('messages.index') }}">{{ __('الوارد') }}</a><a class="{{ $box === 'out' ? 'btn' : 'btn-quiet' }}" href="{{ route('messages.index', ['box' => 'out']) }}">{{ __('المرسل') }}</a>
    <form class="flex gap-2 grow max-w-md"><input type="hidden" name="box" value="{{ $box }}"><label class="sr-only" for="q">{{ __('بحث') }}</label><input class="field" id="q" name="q" type="search" value="{{ request('q') }}" placeholder="{{ __('ابحث في الموضوع والنص') }}"><button class="btn-quiet">{{ __('بحث') }}</button></form>
</div>
<ul class="card divide-y divide-line">
@forelse ($messages as $m)
@php($new = $box === 'in' && ! $m->recipients->firstWhere('id', auth()->id())?->pivot->read_at)
<li><a class="flex gap-3 px-4 py-3 hover:bg-canvas" href="{{ route('messages.show', $m) }}">@if ($box === 'in' && $m->sender)<x-avatar :user="$m->sender" />@endif<span class="block min-w-0 grow">
    <span class="flex flex-wrap items-baseline justify-between gap-x-4"><span class="{{ $new ? 'font-bold text-heading' : 'font-semibold' }}">{{ $m->subject }}@if ($new) <span class="badge">{{ __('جديد') }}</span>@endif</span><bdi dir="ltr" class="num text-sm text-muted">{{ substr($m->created_at, 0, 16) }}</bdi></span>
    <span class="block text-sm text-muted">{{ $box === 'in' ? ($m->sender?->name ?? __('النظام')) : __('إلى').': '.__($m->audience) }}@if ($m->files_count)، {{ __('مرفقات') }}: {{ $m->files_count }}@endif</span>
    <span class="block truncate">{{ Str::limit($m->body, 140) }}</span></span></a></li>
@empty
<li class="p-6 text-muted">{{ $box === 'in' ? __('لا توجد رسائل واردة.') : __('لم ترسل أي رسالة بعد.') }}</li>
@endforelse
</ul>
{{ $messages->links() }}
@endsection

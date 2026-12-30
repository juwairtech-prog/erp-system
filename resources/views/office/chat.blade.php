@extends('layouts.app')
@section('title', __('المحادثات'))
@section('content')
@php($me = auth()->user())
<div class="chat card {{ $room ? 'chat-open' : '' }}">
<aside class="chat-side">
    <div class="p-3 border-b border-line"><button type="button" class="btn w-full" onclick="document.getElementById('people').showModal()">{{ __('محادثة خاصة جديدة') }}</button></div>
    <nav class="grow overflow-y-auto" aria-label="{{ __('المحادثات') }}">
    @foreach ($rooms as $r)
        @php($o = $chat->other($r, $me))
        <a href="{{ route('chat.show', $r) }}" class="flex items-center gap-3 px-4 py-3 border-b border-line/70 hover:bg-canvas {{ $room?->is($r) ? 'bg-canvas font-semibold' : '' }}" @if ($room?->is($r)) aria-current="page" @endif>
            @if ($o)<x-avatar :user="$o" />@else<span class="avatar grid place-items-center bg-brand text-on-brand" aria-hidden="true"><svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="9" cy="8" r="3.2"/><path d="M3 19c0-3.3 2.7-5.5 6-5.5s6 2.2 6 5.5M16 5.2a3.2 3.2 0 010 5.6M18 14c1.9.8 3 2.600 3 5"/></svg></span>@endif
            <span class="min-w-0 grow truncate">{{ $chat->title($r, $me) }}</span>@if ($r->unread && ! $room?->is($r))<span class="badge">{{ $r->unread }}</span>@endif
        </a>
    @endforeach
    </nav>
    <details class="border-t border-line p-3 text-sm"><summary class="cursor-pointer font-semibold text-accent min-h-8">{{ __('من يقرأ محادثاتي؟') }}</summary><p class="mt-1 text-muted">{{ __('أعضاء المحادثة فقط. لا يفتحها مدير النظام ولا الإدارة ولا مزود النظام من أي شاشة، وتُحفظ مشفرة. من يدير الخادم نفسه يملك مفتاحه، فلا ترسل كلمات مرور أو أسرارًا.') }}</p></details>
</aside>
<section class="chat-main">
@if ($room)
    <header class="flex items-center gap-3 border-b border-line px-4 py-2.5">
        <a class="md:hidden link min-h-11 inline-flex items-center" href="{{ route('chat.index') }}">{{ __('رجوع') }}</a>
        @if ($other)<x-avatar :user="$other" />@endif
        <div class="min-w-0 grow"><h2 class="truncate">{{ $title }}</h2>@if ($members)<button type="button" class="text-sm text-accent underline underline-offset-4 cursor-pointer" onclick="document.getElementById('members').showModal()">{{ __('الأعضاء: :v1', ['v1' => $members->count()]) }}</button>@endif</div>
        <form method="post" action="{{ route('chat.mute', $room) }}">@csrf <input type="hidden" name="muted" value="{{ $muted ? 0 : 1 }}"><button class="min-h-11 cursor-pointer text-sm text-muted hover:text-heading">{{ $muted ? __('إلغاء الكتم') : __('كتم') }}</button></form>
    </header>
    <div id="log" class="chat-log" data-room="{{ route('chat.show', $room, false) }}" @if ($other) data-direct @endif role="log" aria-label="{{ $title }}" tabindex="0"><button type="button" id="older" class="btn-quiet mx-auto block" @unless ($more) hidden @endunless>{{ __('رسائل أقدم') }}</button><p id="none" class="m-auto text-center text-muted" hidden>{{ __('لا رسائل بعد. اكتب أول رسالة.') }}</p></div>
    <p id="fail" role="alert" class="px-4 py-2 text-sm text-red-700" hidden></p>
    @if ($closed)<p class="border-t border-line p-4 text-muted">{{ __('حساب هذا الموظف موقوف.') }}</p>@else
    <form id="say" class="border-t border-line p-3" data-download>
        <p id="attached" class="mb-2 flex items-center gap-3 text-sm" hidden><bdi class="truncate"></bdi><button type="button" class="text-red-700 underline cursor-pointer min-h-8">{{ __('إزالة') }}</button></p>
        <div class="flex items-end gap-2">
            <label class="btn-quiet px-3! shrink-0 focus-within:border-brand" title="{{ __('إرفاق ملف') }}"><svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M20 11.500l-8.200 8.200a5 5 0 01-7.100-7.100l8.500-8.500a3.300 3.300 0 014.700 4.700l-8.500 8.500a1.700 1.700 0 01-2.400-2.400l7.800-7.800"/></svg><span class="sr-only">{{ __('إرفاق ملف') }}</span><input type="file" id="file" class="sr-only" accept=".pdf,.png,.jpg,.jpeg,.doc,.docx,.xls,.xlsx,.csv,.txt,.zip"></label>
            <label class="sr-only" for="text">{{ __('الرسالة') }}</label><textarea id="text" rows="1" maxlength="4000" class="field py-2.5 resize-none max-h-36" placeholder="{{ __('اكتب رسالة') }}" dir="auto"></textarea>
            <button class="btn shrink-0">{{ __('إرسال') }}</button>
        </div>
    </form>@endif
@else
    <p class="m-auto p-8 text-center text-muted">{{ __('اختر محادثة من القائمة، أو ابدأ محادثة خاصة.') }}</p>
@endif
</section>
</div>
<dialog id="people" class="sheet-dialog" aria-labelledby="people-title"><div class="mb-3 flex items-center justify-between gap-3"><h2 id="people-title">{{ __('محادثة خاصة مع') }}</h2><button type="button" class="btn-quiet" onclick="this.closest('dialog').close()">{{ __('إغلاق') }}</button></div>
    <input class="field mb-2" type="search" id="find" aria-label="{{ __('ابحث بالاسم أو القسم') }}" placeholder="{{ __('ابحث بالاسم أو القسم') }}">
    <form method="post" action="{{ route('chat.start') }}" class="max-h-[55vh] overflow-y-auto">@csrf @forelse ($users as $u)@php($about = collect([$u->employee?->job_title, $u->employee?->department])->filter()->join('، ') ?: __($u->role->name))<button name="user" value="{{ $u->id }}" data-name="{{ $u->name }} {{ $about }}" class="flex w-full items-center gap-3 rounded-md px-2 py-2 text-start cursor-pointer hover:bg-canvas"><x-avatar :user="$u" /><span>{{ $u->name }}<span class="block text-sm text-muted">{{ $about }}</span></span></button>@empty<p class="py-3 text-muted">{{ __('لا يوجد مستخدمون آخرون بعد.') }}</p>@endforelse</form></dialog>
@if ($room && $members)<dialog id="members" class="sheet-dialog" aria-labelledby="members-title"><div class="mb-3 flex items-center justify-between gap-3"><h2 id="members-title">{{ __('أعضاء :v1', ['v1' => $title]) }}</h2><button type="button" class="btn-quiet" onclick="this.closest('dialog').close()">{{ __('إغلاق') }}</button></div><ul class="max-h-[60vh] overflow-y-auto">@foreach ($members as $u)<li class="flex items-center gap-3 py-2"><x-avatar :user="$u" /><span>{{ $u->name }}<span class="block text-sm text-muted">{{ $u->employee?->job_title ?: __($u->role->name) }}</span></span></li>@endforeach</ul></dialog>@endif
<script>
    document.getElementById('find').addEventListener('input', (e) => document.querySelectorAll('#people [data-name]').forEach(d => d.hidden = !d.dataset.name.includes(e.target.value.trim())));
    window.chatWords = {{ Js::from(['deleted' => __('حُذفت هذه الرسالة'), 'remove' => __('حذف'), 'sure' => __('تُحذف الرسالة لكل الأعضاء. هل تحذفها؟'), 'failed' => __('لم تُرسل الرسالة. تأكد من الاتصال وحاول مرة أخرى.'), 'big' => __('الملف أكبر من 5 ميجابايت.')]) }};
</script>
@if ($room)<script id="rows" type="application/json">{!! json_encode($messages, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script><script src="/js/chat.js?v={{ filemtime(public_path('js/chat.js')) }}" defer></script>@endif
@endsection

@extends('layouts.app')
@section('title', __('البريد الإلكتروني'))
@section('content')
@if (! $ready)<p class="card p-6 max-w-2xl">{{ __('بريد الشركة غير مربوط بعد.') }} @can('settings.manage')<a class="link" href="{{ route('integrations') }}#mail">{{ __('اربطه من التكاملات') }}</a>@else{{ __('اطلب من مدير النظام ربطه من التكاملات.') }}@endcan</p>
@else
<form method="post" action="{{ route('emails.store') }}" enctype="multipart/form-data" class="card p-6 max-w-3xl space-y-5">@csrf
    <x-input name="to" label="إلى" type="email" required dir="ltr" />
    <x-input name="subject" label="الموضوع" :value="$letter?->subject" required maxlength="150" />
    <x-area name="body" label="الرسالة" :value="$letter ? __('السلام عليكم، مرفق لكم الخطاب رقم :v1.', ['v1' => $letter->number]) : ''" required rows="7" />
    @if ($letter)<input type="hidden" name="letter_id" value="{{ $letter->id }}"><p>{{ __('مرفق: الخطاب رقم :v1 بصيغة PDF', ['v1' => $letter->number]) }}</p>@endif
    <x-files /><button class="btn">{{ __('إرسال') }}</button>
</form>
@endif
<section class="card mt-6 overflow-x-auto"><h2 class="px-4 pt-4 pb-2">{{ __('ما أرسلته') }}</h2><table class="table"><thead><tr><th>{{ __('الوقت') }}</th><th>{{ __('إلى') }}</th><th>{{ __('الموضوع') }}</th><th>{{ __('المرفقات') }}</th><th>{{ __('النتيجة') }}</th></tr></thead><tbody>
@forelse ($emails as $m)<tr><td class="whitespace-nowrap"><bdi dir="ltr" class="num">{{ substr($m->created_at, 0, 16) }}</bdi></td><td><bdi dir="ltr">{{ $m->to }}</bdi></td><td>{{ $m->subject }}</td><td>{{ $m->attachments }}</td><td>@if ($m->error)<span class="text-red-700">{{ __('لم يُرسل') }}</span> <bdi class="block text-sm text-muted">{{ $m->error }}</bdi>@else<span class="text-teal-800">{{ __('أُرسل') }}</span>@endif</td></tr>
@empty<tr><td colspan="5" class="text-muted">{{ __('لم ترسل أي بريد بعد.') }}</td></tr>@endforelse
</tbody></table></section>
@endsection

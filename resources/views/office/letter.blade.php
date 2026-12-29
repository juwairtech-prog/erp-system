@extends('layouts.app')
@section('title', __('الخطاب ').$letter->number)
@section('actions')<div class="flex flex-wrap gap-3"><a class="btn" href="{{ route('letters.export', [$letter, 'pdf']) }}">{{ __('تنزيل PDF') }}</a><a class="btn-quiet" href="{{ route('letters.export', [$letter, 'docx']) }}">{{ __('تنزيل Word') }}</a>@can('mail.send')<a class="btn-quiet" href="{{ route('emails.index', ['letter' => $letter->id]) }}">{{ __('إرسال بالبريد') }}</a>@endcan<a class="btn-quiet" href="{{ route('letters.edit', $letter) }}">{{ __('تعديل') }}</a>
<form method="post" action="{{ route('letters.destroy', $letter) }}" onsubmit="return confirm({{ Js::from(__('حذف هذا الخطاب؟')) }})">@csrf @method('delete')<button class="btn-danger">{{ __('حذف') }}</button></form></div>@endsection
@section('content')
<article class="card max-w-3xl p-8 sm:p-10" dir="rtl" lang="ar">
    <header class="mb-6 pb-4 flex items-center justify-between gap-6 border-b-2" style="border-color: {{ $brand['brand_color'] }}"><div style="color: {{ $brand['brand_color'] }}"><p class="text-xl font-bold">{{ $brand['company_name'] }}</p><p dir="ltr" class="text-right">{{ $brand['company_name_en'] }}</p></div>@if ($brand['logo_file'])<img src="{{ route('brand', 'logo') }}?v={{ $brand['logo_file'] }}" alt="" class="max-h-20 max-w-40 object-contain">@endif</header>
    <p>التاريخ: <bdi dir="ltr" class="num">{{ $letter->date->format('Y-m-d') }}</bdi></p><p class="mb-5">الرقم: <bdi dir="ltr" class="num">{{ $letter->number }}</bdi></p>
    <p class="mb-5 font-bold">{{ $letter->recipient }}</p><p class="mb-5 text-center text-lg font-bold">{{ $letter->subject }}</p>
    <p class="whitespace-pre-line leading-loose" dir="auto">{{ $letter->body }}</p>
    <div class="mt-10 flex items-end justify-between gap-6 flex-row-reverse"><div class="text-center min-w-48"><p class="font-bold">{{ $letter->signatory }}</p><p>{{ $brand['company_name'] }}</p></div>@if ($brand['stamp_file'])<img src="{{ route('brand', 'stamp') }}?v={{ $brand['stamp_file'] }}" alt="" class="max-h-28 max-w-36 object-contain">@endif</div>
</article>
@endsection

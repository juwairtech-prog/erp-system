@extends('layouts.app')
@section('title', __('الإصدار والتحديثات'))
@section('content')
<div class="max-w-3xl space-y-6">
<p class="text-lg">{{ __('الإصدار الحالي') }}: <strong class="num"><bdi dir="ltr">{{ array_key_first($releases) }}</bdi></strong></p>
@if ($admin)
<section class="card p-6 space-y-4"><h2>{{ __('تحديث هذا الخادم') }}</h2>
    @if ($busy)<p class="font-semibold text-amber-800" role="status">{{ __('التحديث يعمل الآن. لا تغلق الخادم. أعد فتح الصفحة بعد دقائق.') }}</p>
    @elseif ($status)<p class="{{ $status['state'] === 'done' ? 'text-emerald-800' : 'text-red-700' }}">{{ match ($status['state']) { 'done' => __('نجح آخر تحديث إلى :v1.', ['v1' => $status['version'] ?? '']), 'rolled_back' => __('فشل التحديث إلى :v1، وعاد النظام وبياناته إلى الإصدار السابق.', ['v1' => $status['version'] ?? '']), default => __('توقف التحديث إلى :v1 قبل أن يغير شيئًا.', ['v1' => $status['version'] ?? '']) } }} <bdi dir="ltr" class="num text-muted">{{ $status['at'] ?? '' }}</bdi>@if ($status['state'] !== 'done' && ($status['step'] ?? null)) <span class="text-muted">({{ $status['step'] }})</span>@endif</p>@endif
    @if ($latest)@if (version_compare($latest['version'], array_key_first($releases), '>'))<div><p class="font-semibold">{{ __('إصدار جديد: :v1', ['v1' => $latest['version']]) }}</p><ul class="mt-1 list-disc ps-5">@foreach ($latest['notes'] as $n)<li>{{ __($n) }}</li>@endforeach</ul></div>
    @unless ($busy)<form method="post" action="{{ route('updates.start') }}" class="flex flex-wrap items-end gap-3">@csrf<div class="min-w-64"><x-input name="current_password" label="كلمة المرور الحالية" type="password" required autocomplete="current-password" /></div><button class="btn">{{ __('تحديث الآن') }}</button></form><p class="text-sm text-muted">{{ __('تُؤخذ نسخة احتياطية قبل التحديث. وإن لم يعمل الإصدار الجديد عاد النظام إلى السابق تلقائيًا. اختر وقتًا لا يعمل فيه أحد.') }}</p>@endunless
    @else<p class="text-emerald-800">{{ __('نظامك على آخر إصدار.') }}</p>@endif @endif
    <form method="post" action="{{ route('updates.check') }}">@csrf<button class="btn-quiet">{{ __('البحث عن تحديث') }}</button></form></section>
@elseif (auth()->user()->role->is_system)<p class="text-muted">{{ __('مزود النظام يحدّث كل الشركات على خادمه، ولا تحتاج إلى إجراء.') }}</p>@endif
<section><h2 class="mb-3">{{ __('ما الجديد') }}</h2><ol class="space-y-4">@foreach ($releases as $v => [$date, $notes])<li class="card p-5"><p class="font-bold"><bdi dir="ltr" class="num">{{ $v }}</bdi> <bdi dir="ltr" class="num ms-2 text-sm font-normal text-muted">{{ $date }}</bdi></p><ul class="mt-2 list-disc ps-5 space-y-1">@foreach ($notes as $n)<li>{{ __($n) }}</li>@endforeach</ul></li>@endforeach</ol></section>
</div>
@endsection

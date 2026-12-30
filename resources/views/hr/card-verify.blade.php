@extends('layouts.guest')
@section('title', __('التحقق من بطاقة موظف'))
@section('content')
@if ($e)
<p class="mb-5 rounded-md border border-emerald-300 bg-emerald-50 px-4 py-3 font-semibold text-emerald-900">{{ __('بطاقة سارية. الموظف على رأس العمل.') }}</p>
<div class="flex items-start gap-5">
    @if ($e->photo_id)<img src="{{ route('card.photo', [$code, $token], false) }}" alt="{{ __('صورة :v1', ['v1' => $e->name]) }}" class="w-28 aspect-3/4 shrink-0 rounded-lg border border-line object-cover">@endif
    <dl class="space-y-3"><div><dt class="text-sm text-muted">{{ __('الاسم') }}</dt><dd class="text-lg font-bold text-heading">{{ $e->name }}</dd></div>
    @if ($e->job_title)<div><dt class="text-sm text-muted">{{ __('المسمى الوظيفي') }}</dt><dd class="font-semibold">{{ $e->job_title }}</dd></div>@endif
    <div><dt class="text-sm text-muted">{{ __('الرقم الوظيفي') }}</dt><dd class="font-semibold num">{{ $e->number }}</dd></div>
    <div><dt class="text-sm text-muted">{{ __('الفرع') }}</dt><dd class="font-semibold">{{ $e->branch->name }}</dd></div></dl>
</div>
<p class="mt-6 text-sm text-muted">{{ __('قارن الاسم والصورة هنا بما في البطاقة وبحاملها.') }}</p>
@else
<p class="rounded-md border border-red-300 bg-red-50 px-4 py-3 font-semibold text-red-800">{{ __('بطاقة غير سارية.') }}</p>
<p class="mt-4 text-muted">{{ __('انتهت خدمة حاملها، أو صدرت بطاقة بديلة عنها. راجع الشركة للتأكد.') }}</p>
@endif
@endsection

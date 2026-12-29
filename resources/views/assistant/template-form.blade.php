@extends('layouts.app')
@section('title', __('تعديل ').__($template->name))
@section('content')
<form method="post" action="{{ route('templates.update', $template) }}" class="card p-6 max-w-3xl space-y-5">@csrf @method('put') @include('assistant.template-fields')<x-check name="is_active" label="القالب مستخدم" :checked="$template->is_active" /><div class="flex gap-3"><button class="btn">{{ __('حفظ') }}</button><a class="btn-quiet" href="{{ route('templates.index') }}">{{ __('إلغاء') }}</a></div></form>
<form method="post" action="{{ route('templates.destroy', $template) }}" class="mt-5" onsubmit="return confirm({{ Js::from(__('حذف هذا القالب؟')) }})">@csrf @method('delete')<button class="btn-danger">{{ __('حذف القالب') }}</button></form>
@endsection

@extends('layouts.app')
@section('title', __('تعديل ').$skill->name)
@section('content')
<form method="post" action="{{ route('skills.update', $skill) }}" class="card p-6 max-w-2xl space-y-5">@csrf @method('put') @include('assistant.skill-fields')<x-check name="is_active" label="يستخدمها المساعد" :checked="$skill->is_active" /><div class="flex gap-3"><button class="btn">{{ __('حفظ') }}</button><a class="btn-quiet" href="{{ route('templates.index') }}">{{ __('إلغاء') }}</a></div></form>
<form method="post" action="{{ route('skills.destroy', $skill) }}" class="mt-5" onsubmit="return confirm({{ Js::from(__('حذف هذه المهارة؟')) }})">@csrf @method('delete')<button class="btn-danger">{{ __('حذف المهارة') }}</button></form>
@endsection

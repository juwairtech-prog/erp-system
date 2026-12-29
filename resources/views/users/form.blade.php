@extends('layouts.app')
@section('title', $user->exists ? __('تعديل ').$user->name : __('إضافة مستخدم'))
@section('content')
@php($chosen = $errors->any() ? array_map('intval', old('branches', [])) : $selected)
<form method="post" action="{{ $user->exists ? route('users.update', $user) : route('users.store') }}" class="card p-6 max-w-3xl grid sm:grid-cols-2 gap-5">
    @csrf @if ($user->exists) @method('put') @endif
    <x-input name="name" label="الاسم" :value="$user->name" required />
    <x-input name="username" label="اسم المستخدم" :value="$user->username" required dir="ltr" autocomplete="off" hint="حروف إنجليزية وأرقام فقط." />
    <x-select name="role_id" label="الدور" :options="$roles->pluck('name', 'id')" :value="$user->role_id ?? $roles->last()?->id" />
    <x-input name="password" :label="$user->exists ? __('كلمة مرور جديدة') : __('كلمة مرور مؤقتة')" type="password" :required="! $user->exists" dir="ltr" autocomplete="new-password" :hint="$user->exists ? __('اتركها فارغة إن لم ترد تغييرها.') : __('8 أحرف على الأقل، وفيها حروف وأرقام. سيغيرها المستخدم عند أول دخول.')" />
    <fieldset class="sm:col-span-2">
        <legend class="mb-1.5 font-semibold">{{ __('الفروع المسموح بها') }}</legend>
        @if (auth()->user()->all_branches)
            <x-check name="all_branches" label="كل الفروع، وما يُضاف منها لاحقًا" :checked="$errors->any() ? old('all_branches') : $user->all_branches" />
        @endif
        <div class="grid grid-cols-2 sm:grid-cols-3 gap-x-4">
            @foreach ($branches as $b)
                <x-check name="branches[]" :value="$b->id" :label="$b->number.' - '.$b->name" :checked="in_array($b->id, $chosen, true)" />
            @endforeach
        </div>
    </fieldset>
    <div class="sm:col-span-2"><x-check name="is_active" label="الحساب نشط" :checked="$errors->any() ? old('is_active') : $user->is_active" /></div>
    <div class="sm:col-span-2 flex gap-3"><button class="btn">{{ __('حفظ المستخدم') }}</button><a class="btn-quiet" href="{{ route('users.index') }}">{{ __('إلغاء') }}</a></div>
</form>
@endsection

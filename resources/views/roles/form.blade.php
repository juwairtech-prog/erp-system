@extends('layouts.app')
@section('title', $role->exists ? __('تعديل دور ').$role->name : __('إضافة دور'))
@section('content')
@php($chosen = $errors->any() ? old('permissions', []) : ($role->exists ? $role->permissions() : []))
@php($own = auth()->user()->role->permissions())
<form method="post" action="{{ $role->exists ? route('roles.update', $role) : route('roles.store') }}" class="card p-6 max-w-3xl space-y-6">
    @csrf @if ($role->exists) @method('put') @endif
    <x-input name="name" label="اسم الدور" :value="$role->name" required />
    <x-input name="max_discount" label="أقصى خصم عند البيع %" :value="(float) $role->max_discount ?: null" inputmode="decimal" dir="ltr" hint="نسبة الخصم المسموحة عن السعر المسجل. الفارغ يعني البيع بالسعر المسجل أو أعلى." />
    @foreach (config('erp.permissions') as $group => $permissions)
        <fieldset>
            <legend class="mb-1 font-semibold">{{ __($group) }}</legend>
            @foreach ($permissions as $key => $label)
                @if (in_array($key, $own, true))
                    <x-check name="permissions[]" :value="$key" :label="$label" :checked="in_array($key, $chosen, true)" :hint="in_array($key, config('erp.company_wide'), true) ? __('تعمل فقط لمن يصل إلى كل الفروع.') : null" />
                @endif
            @endforeach
        </fieldset>
    @endforeach
    <div class="flex gap-3"><button class="btn">{{ __('حفظ الدور') }}</button><a class="btn-quiet" href="{{ route('roles.index') }}">{{ __('إلغاء') }}</a></div>
</form>
@if ($role->exists)
    <form method="post" action="{{ route('roles.destroy', $role) }}" class="mt-5" onsubmit="return confirm({{ Js::from(__('حذف هذا الدور؟')) }})">@csrf @method('delete')<button class="btn-danger">{{ __('حذف الدور') }}</button></form>
@endif
@endsection

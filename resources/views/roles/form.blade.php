@extends('layouts.app')
@section('title', $role->exists ? 'تعديل دور '.$role->name : 'إضافة دور')
@section('content')
@php($chosen = $errors->any() ? old('permissions', []) : ($role->exists ? $role->permissions() : []))
@php($own = auth()->user()->role->permissions())
<form method="post" action="{{ $role->exists ? route('roles.update', $role) : route('roles.store') }}" class="card p-6 max-w-3xl space-y-6">
    @csrf @if ($role->exists) @method('put') @endif
    <x-input name="name" label="اسم الدور" :value="$role->name" required />
    @foreach (config('erp.permissions') as $group => $permissions)
        <fieldset>
            <legend class="mb-1 font-semibold">{{ $group }}</legend>
            @foreach ($permissions as $key => $label)
                @if (in_array($key, $own, true))
                    <x-check name="permissions[]" :value="$key" :label="$label" :checked="in_array($key, $chosen, true)" :hint="in_array($key, config('erp.company_wide'), true) ? 'تعمل فقط لمن يصل إلى كل الفروع.' : null" />
                @endif
            @endforeach
        </fieldset>
    @endforeach
    <div class="flex gap-3"><button class="btn">حفظ الدور</button><a class="btn-quiet" href="{{ route('roles.index') }}">إلغاء</a></div>
</form>
@if ($role->exists)
    <form method="post" action="{{ route('roles.destroy', $role) }}" class="mt-5" onsubmit="return confirm('حذف هذا الدور؟')">@csrf @method('delete')<button class="btn-danger">حذف الدور</button></form>
@endif
@endsection

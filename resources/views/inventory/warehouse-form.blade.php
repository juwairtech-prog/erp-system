@extends('layouts.app')
@section('title', $warehouse->exists ? __('تعديل مستودع') : __('إضافة مستودع'))
@section('content')
<form method="post" action="{{ $warehouse->exists ? route('warehouses.update', $warehouse) : route('warehouses.store') }}" class="card p-6 max-w-lg space-y-5">
    @csrf @if ($warehouse->exists) @method('put') <p>{{ __('الفرع:') }} <strong>{{ $warehouse->branch->name }}</strong></p>
    @else <x-select name="branch_id" label="الفرع" :options="$branches->pluck('name', 'id')" /> @endif
    <x-input name="name" label="اسم المستودع" :value="$warehouse->name" required />
    <x-check name="is_active" label="المستودع نشط" :checked="$errors->any() ? old('is_active') : $warehouse->is_active" />
    <div class="flex gap-3"><button class="btn">{{ __('حفظ المستودع') }}</button><a class="btn-quiet" href="{{ route('warehouses.index') }}">{{ __('إلغاء') }}</a></div>
</form>
@endsection

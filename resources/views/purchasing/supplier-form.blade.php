@extends('layouts.app')
@section('title', $supplier->exists ? __('تعديل المورد ').$supplier->name : __('إضافة مورد'))
@section('content')
<form method="post" action="{{ $supplier->exists ? route('suppliers.update', $supplier) : route('suppliers.store') }}" class="card p-6 max-w-3xl grid sm:grid-cols-2 gap-5">
    @csrf @if ($supplier->exists) @method('put') @endif
    <x-input name="name" label="اسم المورد" :value="$supplier->name" required />
    <x-input name="phone" label="الهاتف" type="tel" :value="$supplier->phone" dir="ltr" />
    <x-input name="tax_number" label="الرقم الضريبي" :value="$supplier->tax_number" dir="ltr" />
    <x-input name="credit_days" label="مهلة السداد بالأيام" type="number" min="0" :value="$supplier->credit_days" hint="يُحسب منها تاريخ استحقاق الفاتورة." />
    <x-input name="address" label="العنوان" :value="$supplier->address" />
    <x-input name="notes" label="ملاحظات" :value="$supplier->notes" />
    <div class="sm:col-span-2"><x-check name="is_active" label="المورد نشط" :checked="$errors->any() ? old('is_active') : $supplier->is_active" /></div>
    <div class="sm:col-span-2 flex gap-3"><button class="btn">{{ __('حفظ المورد') }}</button><a class="btn-quiet" href="{{ $supplier->exists ? route('suppliers.show', $supplier) : route('suppliers.index') }}">{{ __('إلغاء') }}</a></div>
</form>
@endsection

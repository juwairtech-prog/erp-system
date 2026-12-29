@extends('layouts.app')
@section('title', $customer->exists ? __('تعديل العميل ').$customer->name : __('إضافة عميل'))
@section('content')
<form method="post" action="{{ $customer->exists ? route('customers.update', $customer) : route('customers.store') }}" class="card p-6 max-w-3xl grid sm:grid-cols-2 gap-5">
    @csrf @if ($customer->exists) @method('put') @endif
    <x-input name="name" label="اسم العميل" :value="$customer->name" required />
    <x-input name="phone" label="الهاتف" type="tel" :value="$customer->phone" dir="ltr" />
    <x-input name="tax_number" label="الرقم الضريبي" :value="$customer->tax_number" dir="ltr" />
    <x-input name="credit_days" label="مهلة السداد بالأيام" type="number" min="0" :value="$customer->credit_days" hint="يُحسب منها تاريخ استحقاق الفاتورة." />
    @can('sales.credit')
    <x-select name="price_type" label="فئة السعر" :options="App\Modules\Sales\Models\Customer::PRICE_TYPES" :value="$customer->price_type" />
    <div class="grid grid-cols-[2fr_1fr] gap-3 items-start"><x-input name="credit_limit" label="حد الائتمان" :value="$customer->credit_limit" inputmode="decimal" dir="ltr" hint="اتركه فارغًا إن لم يكن له حد. يُحسب على دينه في الفروع التي تعمل بهذه العملة." />
        <x-select name="credit_currency" label="العملة" :options="$currencies->pluck('code', 'code')" :value="$customer->credit_currency" /></div>
    @endcan
    <x-input name="address" label="العنوان" :value="$customer->address" />
    <x-input name="notes" label="ملاحظات" :value="$customer->notes" />
    <div class="sm:col-span-2"><x-check name="is_active" label="العميل نشط" :checked="$errors->any() ? old('is_active') : $customer->is_active" /></div>
    <div class="sm:col-span-2 flex gap-3"><button class="btn">{{ __('حفظ العميل') }}</button><a class="btn-quiet" href="{{ $customer->exists ? route('customers.show', $customer) : route('customers.index') }}">{{ __('إلغاء') }}</a></div>
</form>
@endsection

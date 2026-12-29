@extends('layouts.app')
@section('title', $order->exists ? __('تعديل أمر الشراء ').$order->number : __('أمر شراء جديد'))
@section('content')
<form method="post" action="{{ $order->exists ? route('purchase-orders.update', $order) : route('purchase-orders.store') }}">
    @csrf @if ($order->exists) @method('put') @endif <input type="hidden" name="branch_id" value="{{ $branch->id }}">
    <p class="mb-4">{{ __('الفرع:') }} <strong>{{ $branch->name }}</strong></p>
    <div class="card p-6 mb-5 grid sm:grid-cols-2 lg:grid-cols-3 gap-5">
        <x-select name="supplier_id" label="المورد" :options="['' => __('اختر المورد')] + $suppliers->pluck('name', 'id')->all()" :value="$order->supplier_id" />
        <x-input name="date" label="التاريخ" type="date" :value="$order->date->format('Y-m-d')" required />
        <x-input name="expected_date" label="التاريخ المتوقع للوصول" type="date" :value="$order->expected_date?->format('Y-m-d')" />
        <x-select name="currency_code" label="العملة" :options="$currencies->pluck('name', 'code')" :value="$order->currency_code ?? $branch->currency_code" />
        <x-input name="notes" label="ملاحظات" :value="$order->notes" />
    </div>
    @include('inventory.lines', ['columns' => ['quantity' => __('الكمية'), 'unit_price' => __('سعر الوحدة'), 'discount_percent' => __('خصم %')]])
    <div class="mt-5 flex gap-3"><button class="btn">{{ __('حفظ أمر الشراء') }}</button><a class="btn-quiet" href="{{ route('purchase-orders.index') }}">{{ __('إلغاء') }}</a></div>
</form>
@endsection

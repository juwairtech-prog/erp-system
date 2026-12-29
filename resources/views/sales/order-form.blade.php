@extends('layouts.app')
@section('title', $order->exists ? __('تعديل عرض السعر ').$order->number : __('عرض سعر جديد'))
@section('content')
<form method="post" action="{{ $order->exists ? route('sales-orders.update', $order) : route('sales-orders.store') }}">
    @csrf @if ($order->exists) @method('put') @endif <input type="hidden" name="branch_id" value="{{ $branch->id }}">
    <p class="mb-4">{{ __('الفرع:') }} <strong>{{ $branch->name }}</strong></p>
    <div class="card p-6 mb-5 grid sm:grid-cols-2 lg:grid-cols-3 gap-5">
        <x-select name="customer_id" label="العميل" :options="['' => __('اختر العميل')] + $customers->mapWithKeys(fn ($c) => [$c->id => __($c->name)])->all()" :value="$order->customer_id" />
        <x-input name="date" label="التاريخ" type="date" :value="$order->date->format('Y-m-d')" required />
        <x-input name="valid_until" label="صالح حتى" type="date" :value="$order->valid_until?->format('Y-m-d')" />
        <x-select name="currency_code" label="العملة" :options="$currencies->pluck('name', 'code')" :value="$order->currency_code ?? $branch->currency_code" />
        <x-input name="notes" label="ملاحظات" :value="$order->notes" />
    </div>
    @include('inventory.lines', ['columns' => ['quantity' => __('الكمية'), 'unit_price' => __('سعر الوحدة'), 'discount_percent' => __('خصم %')], 'sale' => $customers])
    <div class="mt-5 flex gap-3"><button class="btn">{{ __('حفظ عرض السعر') }}</button><a class="btn-quiet" href="{{ route('sales-orders.index') }}">{{ __('إلغاء') }}</a></div>
</form>
@include('sales.currency')
@endsection

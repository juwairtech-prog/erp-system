@extends('layouts.app')
@section('title', __('فاتورة شراء جديدة'))
@section('content')
<form method="post" action="{{ route('purchase-invoices.store') }}" onsubmit="return confirm({{ Js::from(__('بعد الترحيل لا يمكن تعديل الفاتورة. هل تتابع؟')) }})">
    @csrf <input type="hidden" name="branch_id" value="{{ $branch->id }}">
    <p class="mb-4">{{ __('الفرع:') }} <strong>{{ $branch->name }}</strong>{{ __('. تدخل البضاعة إلى المستودع مع الفاتورة. إن كانت مستلمة من قبل، فسجل الفاتورة من') }} <a class="link" href="{{ route('receipts.index', ['pending' => 1]) }}">{{ __('صفحة الاستلام') }}</a>.</p>
    <div class="card p-6 mb-5 grid sm:grid-cols-2 lg:grid-cols-3 gap-5">
        <x-select name="supplier_id" label="المورد" :options="['' => __('اختر المورد')] + $suppliers->pluck('name', 'id')->all()" :value="null" />
        <x-input name="date" label="التاريخ" type="date" :value="now()->format('Y-m-d')" required />
        <x-input name="supplier_number" label="رقم فاتورة المورد" required dir="ltr" />
        <x-input name="due_date" label="تاريخ الاستحقاق" type="date" required />
        <x-select name="currency_code" label="العملة" :options="$currencies->pluck('name', 'code')" :value="$branch->currency_code" />
        <x-input name="exchange_rate" label="سعر الصرف" inputmode="decimal" dir="ltr" />
        <x-select name="warehouse_id" label="المستودع" :options="$warehouses->mapWithKeys(fn ($w) => [$w->id => __($w->name)])" />
        <x-input name="discount" label="خصم على الفاتورة كاملة" inputmode="decimal" dir="ltr" hint="مبلغ قبل الضريبة، ويخفض تكلفة الأصناف." />
        <x-input name="notes" label="ملاحظات" :value="null" />
    </div>
    @include('inventory.lines', ['columns' => ['quantity' => __('الكمية'), 'unit_price' => __('سعر الوحدة'), 'discount_percent' => __('خصم %'), 'tax_rate' => __('ضريبة %')], 'taxes' => $taxes])
    <div class="mt-5 flex gap-3"><button class="btn">{{ __('ترحيل الفاتورة') }}</button><a class="btn-quiet" href="{{ route('purchase-invoices.index') }}">{{ __('إلغاء') }}</a></div>
</form>
@include('purchasing.currency')
@endsection

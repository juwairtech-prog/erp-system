@extends('layouts.app')
@section('title', __('فاتورة بيع جديدة'))
@section('content')
<form method="post" action="{{ route('sales-invoices.store') }}" onsubmit="return confirm({{ Js::from(__('بعد الترحيل لا يمكن تعديل الفاتورة. هل تتابع؟')) }})">
    @csrf <input type="hidden" name="branch_id" value="{{ $branch->id }}">
    <p class="mb-4">{{ __('الفرع:') }} <strong>{{ $branch->name }}</strong>{{ __('. تخرج البضاعة من المستودع مع الفاتورة. إن كانت مسلّمة من قبل، فسجل الفاتورة من') }} <a class="link" href="{{ route('deliveries.index', ['pending' => 1]) }}">{{ __('صفحة التسليم') }}</a>.</p>
    <div class="card p-6 mb-5 grid sm:grid-cols-2 lg:grid-cols-3 gap-5">
        <x-select name="customer_id" label="العميل" :options="['' => __('اختر العميل')] + $customers->mapWithKeys(fn ($c) => [$c->id => __($c->name)])->all()" :value="null" />
        <x-input name="date" label="التاريخ" type="date" :value="now()->format('Y-m-d')" required />
        <x-input name="due_date" label="تاريخ الاستحقاق" type="date" required />
        <x-select name="currency_code" label="العملة" :options="$currencies->pluck('name', 'code')" :value="$branch->currency_code" />
        <x-input name="exchange_rate" label="سعر الصرف" inputmode="decimal" dir="ltr" />
        <x-select name="warehouse_id" label="المستودع" :options="$warehouses->mapWithKeys(fn ($w) => [$w->id => __($w->name)])" />
        <x-input name="discount" label="خصم على الفاتورة كاملة" inputmode="decimal" dir="ltr" hint="مبلغ قبل الضريبة، يوزع على الأصناف." />
        <x-input name="notes" label="ملاحظات" :value="null" />
    </div>
    @include('inventory.lines', ['columns' => ['quantity' => __('الكمية'), 'unit_price' => __('سعر الوحدة'), 'discount_percent' => __('خصم %'), 'tax_rate' => __('ضريبة %')], 'taxes' => $taxes, 'sale' => $customers])
    <div class="card p-6 mt-5 grid sm:grid-cols-2 gap-5">
        <x-select name="paid_account_id" label="الدفع الآن" :options="['' => __('آجل، يُسدد لاحقًا')] + $accounts->mapWithKeys(fn ($a) => [$a->id => $a->code.' - '.__($a->name)])->all()" :required="false" hint="اختر الصندوق أو البنك إن دفع العميل عند البيع." />
        <x-input name="paid_amount" label="المبلغ المدفوع" inputmode="decimal" dir="ltr" hint="اتركه فارغًا إن دفع كامل الفاتورة." />
    </div>
    <div class="mt-5 flex gap-3"><button class="btn">{{ __('ترحيل الفاتورة') }}</button><a class="btn-quiet" href="{{ route('sales-invoices.index') }}">{{ __('إلغاء') }}</a></div>
</form>
@include('sales.currency')
@endsection

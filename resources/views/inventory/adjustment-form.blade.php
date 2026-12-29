@extends('layouts.app')
@section('title', $type === 'in' ? __('إدخال مخزون') : __('إخراج مخزون'))
@section('content')
<form method="post" action="{{ route('adjustments.store') }}" onsubmit="return confirm({{ Js::from(__('بعد الترحيل لا يمكن تعديل المستند. هل تتابع؟')) }})">
    @csrf <input type="hidden" name="type" value="{{ $type }}">
    <div class="card p-6 mb-5 grid sm:grid-cols-2 gap-5">
        <x-select name="warehouse_id" label="المستودع" :options="$warehouses->mapWithKeys(fn ($w) => [$w->id => $w->branch->name.' - '.__($w->name)])" />
        <x-input name="date" label="التاريخ" type="date" :value="now()->format('Y-m-d')" required />
        <x-select name="account_id" label="الحساب المقابل" :options="$accounts->mapWithKeys(fn ($a) => [$a->id => $a->code.' - '.__($a->name)])" :value="$default" :hint="$type === 'in' ? __('الأرصدة الافتتاحية عند بدء العمل، أو حساب آخر حسب سبب الإدخال.') : __('فروقات المخزون للتالف، أو حساب المصروف للاستخدام الداخلي.')" />
        <x-input name="notes" label="ملاحظات" />
    </div>
    @include('inventory.lines', ['cost' => $type === 'in'])
    <div class="mt-5 flex gap-3"><button class="btn">{{ __('ترحيل المستند') }}</button><a class="btn-quiet" href="{{ route('adjustments.index') }}">{{ __('إلغاء') }}</a></div>
</form>
@endsection

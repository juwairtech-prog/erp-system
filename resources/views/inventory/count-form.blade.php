@extends('layouts.app')
@section('title', __('بدء جرد'))
@section('content')
<form method="post" action="{{ route('counts.store') }}" class="card p-6 max-w-2xl grid sm:grid-cols-2 gap-5">
    @csrf
    <x-select name="warehouse_id" label="المستودع" :options="$warehouses->mapWithKeys(fn ($w) => [$w->id => $w->branch->name.' - '.__($w->name)])" />
    <x-input name="date" label="تاريخ الجرد" type="date" :value="now()->format('Y-m-d')" required />
    <x-select name="scope" label="الأصناف" :options="['stock' => __('التي لها رصيد فقط'), 'all' => __('كل الأصناف النشطة')]" />
    <x-select name="category_id" label="التصنيف" :required="false" :options="['' => __('كل التصنيفات')] + $categories->pluck('name', 'id')->all()" />
    <div class="sm:col-span-2"><x-input name="notes" label="ملاحظات" /></div>
    <p class="sm:col-span-2 text-muted">{{ __('يسجل النظام الرصيد الدفتري الآن. يفضل إيقاف الحركة في المستودع حتى ينتهي العد.') }}</p>
    <div class="sm:col-span-2 flex gap-3"><button class="btn">{{ __('بدء الجرد') }}</button><a class="btn-quiet" href="{{ route('counts.index') }}">{{ __('إلغاء') }}</a></div>
</form>
@endsection

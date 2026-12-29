@extends('layouts.app')
@section('title', __('إعدادات الشركة'))
@section('content')
<form method="post" action="{{ route('settings.update') }}" class="card p-6 max-w-lg space-y-5">
    @csrf @method('put')
    <x-input name="company_name" label="اسم الشركة" :value="$settings['company_name'] ?? ''" required />
    <x-select name="business_type" label="نوع النشاط" :options="config('erp.business_types')" :value="$settings['business_type'] ?? ''" hint="يحدد حقول الأصناف: رقم القطعة والسيارات المتوافقة، أو خصائص عامة." />
    <x-select name="reporting_currency" label="عملة التقارير المجمعة" :options="$currencies->pluck('name', 'code')" :value="$settings['reporting_currency'] ?? ''" />
    <button class="btn">{{ __('حفظ الإعدادات') }}</button>
</form>
@endsection

@extends('layouts.guest')
@section('title', __('الإعداد الأول'))
@section('width', 'max-w-2xl')
@section('content')
<form method="post" action="{{ route('setup') }}" class="space-y-6">
    @csrf
    <section class="card p-6 grid sm:grid-cols-2 gap-5">
        <h2 class="sm:col-span-2">{{ __('الشركة') }}</h2>
        <x-input name="company_name" label="اسم الشركة" required />
        <x-select name="business_type" label="نوع النشاط" :options="config('erp.business_types')" />
        <x-select name="reporting_currency" label="عملة التقارير المجمعة" :options="$currencies->pluck('name', 'code')" hint="تُجمع بها قوائم كل الفروع." />
    </section>
    <section class="card p-6 grid sm:grid-cols-2 gap-5">
        <h2 class="sm:col-span-2">{{ __('الفرع الأول') }}</h2>
        <x-input name="branch_name" label="اسم الفرع" value="الرئيسي" required />
        <x-select name="country_code" label="البلد" :options="$countries->pluck('name', 'code')" hint="تُضبط العملة ونسبة الضريبة تلقائيًا، ويمكنك تعديلهما لاحقًا." />
    </section>
    <section class="card p-6 grid sm:grid-cols-2 gap-5">
        <h2 class="sm:col-span-2">{{ __('مدير النظام') }}</h2>
        <x-input name="name" label="الاسم" required />
        <x-input name="username" label="اسم المستخدم" required dir="ltr" autocomplete="username" hint="حروف إنجليزية وأرقام فقط." />
        <x-input name="password" label="كلمة المرور" type="password" required dir="ltr" autocomplete="new-password" hint="8 أحرف على الأقل، وفيها حروف وأرقام." />
        <x-input name="password_confirmation" label="تأكيد كلمة المرور" type="password" required dir="ltr" autocomplete="new-password" />
        @if ($needsKey)
            <x-input name="setup_key" label="مفتاح الإعداد" type="password" required dir="ltr" hint="الرمز الذي استلمته مع رابط النظام." />
        @endif
    </section>
    <button class="btn">{{ __('إنشاء النظام') }}</button>
</form>
@endsection

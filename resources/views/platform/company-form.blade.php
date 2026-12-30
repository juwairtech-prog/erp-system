@extends('platform.layout')
@section('title', $company->exists ? __('تعديل ').$company->name : __('إضافة شركة'))
@section('content')
<form method="post" action="{{ $company->exists ? route('platform.companies.update', $company) : route('platform.companies.store') }}" class="max-w-5xl space-y-6">
    @csrf @if ($company->exists) @method('put') @endif
    <fieldset class="card p-6 grid sm:grid-cols-2 gap-5"><legend class="sr-only">{{ __('الشركة') }}</legend><h2 class="sm:col-span-2">{{ __('الشركة') }}</h2>
        <x-input name="company_name" label="اسم الشركة" :value="$company->name" required />
        @unless ($company->exists)<x-input name="code" label="رمز الشركة في الرابط" required dir="ltr" placeholder="alnoor" hint="حروف إنجليزية صغيرة وأرقام. لا يتغير بعد الإنشاء." />@endunless
        <x-input name="contact_name" label="اسم المسؤول" :value="$company->contact_name" />
        <x-input name="contact_phone" label="هاتف المسؤول" :value="$company->contact_phone" dir="ltr" />
        <x-input name="notes" label="ملاحظات" :value="$company->notes" />
    </fieldset>
    <fieldset class="card p-6 grid sm:grid-cols-2 gap-5"><legend class="sr-only">{{ __('الاشتراك') }}</legend><h2 class="sm:col-span-2">{{ __('الاشتراك') }}</h2>
        @unless ($company->exists)
        <x-select name="months" label="المدة، وتبدأ اليوم" :options="App\Modules\Platform\Services\Companies::PERIODS + ['' => __('بلا انتهاء')]" value="12" :required="false" />
        <div class="grid grid-cols-[2fr_1fr] gap-3 items-start"><x-input name="amount" label="المبلغ المدفوع" inputmode="decimal" dir="ltr" /><x-select name="amount_currency" label="العملة" :options="array_combine($paid, $paid)" /></div>
        @endunless
        <x-input name="grace_days" label="أيام السماح بعد الانتهاء" type="number" min="0" max="90" :value="$company->grace_days" required hint="يبقى النظام يعمل خلالها مع تنبيه، ثم يتوقف." />
        <span class="hidden sm:block"></span>
        <x-input name="max_users" label="أقصى عدد مستخدمين" type="number" min="1" :value="$company->max_users" hint="الفارغ بلا حد." />
        <x-input name="max_branches" label="أقصى عدد فروع" type="number" min="1" :value="$company->max_branches" hint="الفارغ بلا حد." />
    </fieldset>
    @unless ($company->exists)
    <fieldset class="card p-6 grid sm:grid-cols-2 gap-5"><legend class="sr-only">{{ __('الإعداد الأول') }}</legend><h2 class="sm:col-span-2">{{ __('الإعداد الأول') }}</h2>
        <x-select name="country_code" label="البلد" :options="$countries->pluck('name', 'code')" />
        <x-input name="branch_name" label="اسم الفرع الأول" :value="__('الرئيسي')" required />
        <x-select name="business_type" label="نوع النشاط" :options="config('erp.business_types')" />
        <x-select name="reporting_currency" label="عملة التقارير المجمعة" :options="$currencies->pluck('name', 'code')" />
        <x-input name="name" label="اسم مدير النظام في الشركة" required />
        <x-input name="username" label="اسم المستخدم" required dir="ltr" autocomplete="off" hint="حروف إنجليزية وأرقام فقط." />
        <x-input name="password" label="كلمة مرور مؤقتة" required type="password" dir="ltr" autocomplete="new-password" hint="8 أحرف على الأقل، وفيها حروف وأرقام. سيغيرها المستخدم عند أول دخول." />
    </fieldset>
    <fieldset class="card p-6"><legend class="sr-only">{{ __('التصميم') }}</legend><h2 class="mb-1">{{ __('التصميم') }}</h2><p class="mb-5 text-muted">{{ __('تستطيع تغييره لاحقًا من صفحة الشركة.') }} <a class="link" href="{{ route('platform.designs') }}">{{ __('إضافة خط') }}</a></p>@include('platform.design-fields')</fieldset>
    @endunless
    <div class="flex gap-3"><button class="btn">{{ $company->exists ? __('حفظ') : __('إنشاء الشركة') }}</button><a class="btn-quiet" href="{{ $company->exists ? route('platform.companies.show', $company) : route('platform.home') }}">{{ __('إلغاء') }}</a></div>
</form>
@endsection

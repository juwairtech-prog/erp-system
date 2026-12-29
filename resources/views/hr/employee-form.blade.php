@extends('layouts.app')
@section('title', $employee->exists ? __('تعديل ').$employee->name : __('إضافة موظف'))
@section('content')
<form method="post" action="{{ $employee->exists ? route('employees.update', $employee) : route('employees.store') }}" class="max-w-4xl space-y-6">
    @csrf @if ($employee->exists) @method('put') @endif
    <div class="card p-6 grid sm:grid-cols-2 lg:grid-cols-3 gap-5">
        <x-input name="name" label="الاسم" :value="$employee->name" required />
        <x-input name="number" label="الرقم الوظيفي" :value="$employee->number" required dir="ltr" />
        <x-select name="branch_id" label="الفرع" :options="$branches->pluck('name', 'id')" :value="$employee->branch_id" />
        <x-input name="job_title" label="المسمى الوظيفي" :value="$employee->job_title" />
        <x-input name="department" label="القسم" :value="$employee->department" />
        <x-input name="phone" label="الهاتف" type="tel" :value="$employee->phone" dir="ltr" />
        <x-input name="email" label="البريد الإلكتروني" type="email" :value="$employee->email" dir="ltr" />
        <x-input name="nationality" label="الجنسية" :value="$employee->nationality" />
        <x-input name="id_number" label="رقم الهوية أو الإقامة" :value="$employee->id_number" dir="ltr" />
        <x-input name="hired_on" label="تاريخ التعيين" type="date" :value="$employee->hired_on?->format('Y-m-d')" required />
        <x-input name="left_on" label="آخر يوم عمل" type="date" :value="$employee->left_on?->format('Y-m-d')" hint="يُملأ عند انتهاء الخدمة فقط." />
        <x-input name="annual_leave" label="أيام الإجازة السنوية" :value="(float) $employee->annual_leave" required inputmode="decimal" dir="ltr" />
        <x-input name="opening_leave" label="رصيد إجازات سابق" :value="(float) $employee->opening_leave ?: null" inputmode="decimal" dir="ltr" hint="بالزيادة أو النقص عن المكتسب منذ التعيين." />
        @if ($shifts->isNotEmpty())<x-select name="shift_id" label="الدوام" :options="['' => __('بلا دوام محدد')] + $shifts->all()" :value="$employee->shift_id" :required="false" />@endif
        <x-input name="device_code" label="رقمه في جهاز البصمة" :value="$employee->device_code" dir="ltr" />
        <x-input name="bank_name" label="البنك" :value="$employee->bank_name" />
        <x-input name="bank_account" label="رقم الحساب أو الآيبان" :value="$employee->bank_account" dir="ltr" />
        <x-input name="notes" label="ملاحظات" :value="$employee->notes" />
    </div>
    @can('hr.payroll')
    <div class="card p-6"><h2 class="mb-4">{{ __('الراتب الشهري بعملة الفرع') }}</h2><div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-5">
        @foreach (['basic' => __('الأساسي'), 'housing' => __('بدل السكن'), 'transport' => __('بدل النقل'), 'other' => __('بدلات أخرى')] as $k => $label)<x-input :name="$k" :label="$label" :value="(float) $employee->$k ?: null" inputmode="decimal" dir="ltr" />@endforeach
        <x-input name="insurance_employee" label="تأمينات على الموظف %" :value="(float) $employee->insurance_employee ?: null" inputmode="decimal" dir="ltr" hint="من الأساسي والسكن، وتُخصم من راتبه." />
        <x-input name="insurance_employer" label="تأمينات على الشركة %" :value="(float) $employee->insurance_employer ?: null" inputmode="decimal" dir="ltr" hint="من الأساسي والسكن، وتتحملها الشركة." />
    </div></div>
    @endcan
    <div class="flex gap-3"><button class="btn">{{ __('حفظ الموظف') }}</button><a class="btn-quiet" href="{{ $employee->exists ? route('employees.show', $employee) : route('employees.index') }}">{{ __('إلغاء') }}</a></div>
</form>
@endsection

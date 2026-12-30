@extends('layouts.app')
@section('title', __('استيراد من Excel - ').$branch->name)
@section('content')
<ol class="mb-6 max-w-3xl list-decimal ps-6 space-y-2">
    <li>{{ __('نزّل القالب:') }} @foreach (['items' => __('الأصناف'), 'customers' => __('العملاء'), 'suppliers' => __('الموردون')] as $type => $label)<a class="link me-3" href="{{ route('import.template', $type) }}">{{ $label }}</a>@endforeach</li>
    <li>{{ __('املأ الورقة الأولى في Excel واحفظ الملف كما هو. لكل عمود شرح يظهر عند الوقوف على خانته.') }}</li>
    <li>{{ __('الباركود: اكتبه أو امسحه، أو اختر «نعم» في عمود «توليد باركود» لتكتبه الدالة. يعمل القالب مع أي جهاز قارئ باركود.') }}</li>
    <li>{{ __('ارفع الملف. إن وُجد خطأ في أي صف، فلن يُحفظ شيء، وتظهر لك أرقام الصفوف لتصحيحها.') }}</li>
</ol>
<form method="post" action="{{ route('import.store') }}" enctype="multipart/form-data" class="card p-6 max-w-3xl grid sm:grid-cols-2 gap-5">
    @csrf <input type="hidden" name="branch_id" value="{{ $branch->id }}">
    <x-select name="type" label="نوع البيانات" :options="['items' => __('الأصناف'), 'customers' => __('العملاء'), 'suppliers' => __('الموردون')]" />
    <x-input name="date" label="تاريخ الأرصدة الافتتاحية" type="date" :value="now()->format('Y-m-d')" required />
    <x-input name="file" label="الملف" type="file" accept=".xlsx,.csv" required class="py-2" hint="حتى 5000 صف و5 ميجابايت." />
    <div class="sm:col-span-2"><button class="btn">{{ __('استيراد') }}</button></div>
</form>
<div class="mt-6 max-w-3xl space-y-2 text-muted">
    <p>{{ __('الأصناف: الكميات والتكاليف والأسعار تُسجل في فرع') }} {{ $branch->name }}{{ __('، في أول مستودع نشط فيه، بعملة') }} {{ $branch->currency_code }}{{ __('. إن كان الرمز موجودًا يُحدَّث الصنف، والخلايا الفارغة لا تمسح شيئًا.') }}</p>
    <p>{{ __('العملاء والموردون: الرصيد الموجب يعني أن العميل مدين لك، أو أنك مدين للمورد.') }}</p>
</div>
@endsection

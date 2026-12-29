@extends('layouts.app')
@section('title', __('بيانات الشركة'))
@section('content')
@php($s = fn ($k) => $settings[$k] ?? '')
<form method="post" action="{{ route('settings.update') }}" enctype="multipart/form-data" class="max-w-4xl space-y-6">
    @csrf @method('put')
    <section class="card p-6 grid md:grid-cols-[15rem_minmax(0,1fr)] gap-6 items-start">
        <div>
            <p class="mb-1.5 font-semibold" id="logo-label">{{ __('شعار الشركة') }}</p>
            <label class="grid place-items-center h-36 rounded-lg border-2 border-dashed border-line bg-canvas cursor-pointer hover:border-brand overflow-hidden focus-within:border-brand">
                <img id="logo-preview" alt="" class="max-h-32 max-w-full object-contain p-2" @if ($s('logo_file')) src="{{ route('brand', 'logo') }}?v={{ $s('logo_file') }}" @else hidden @endif>
                <span id="logo-empty" class="px-4 text-center text-muted" @if ($s('logo_file')) hidden @endif>{{ __('اضغط لاختيار الصورة') }}</span>
                <input type="file" name="logo" accept="image/png,image/jpeg" class="sr-only" aria-labelledby="logo-label" data-preview="logo">
            </label>
            <p class="mt-1.5 text-sm text-muted">{{ __('PNG أو JPG حتى 2 ميجابايت. الخلفية الشفافة أفضل.') }}</p>
            @if ($s('logo_file'))<x-check name="remove_logo" label="إزالة الشعار" />@endif
        </div>
        <div class="grid sm:grid-cols-2 gap-5">
            <x-input name="company_name" label="اسم الشركة" :value="$s('company_name')" required />
            <x-input name="company_name_en" label="الاسم بالإنجليزية" :value="$s('company_name_en')" dir="ltr" />
            <x-select name="business_type" label="نوع النشاط" :options="config('erp.business_types')" :value="$s('business_type')" hint="يحدد حقول الأصناف: رقم القطعة والسيارات المتوافقة، أو خصائص عامة." />
            <x-select name="reporting_currency" label="عملة التقارير المجمعة" :options="$currencies->pluck('name', 'code')" :value="$s('reporting_currency')" />
        </div>
    </section>
    <section class="card p-6"><h2 class="mb-1">{{ __('بيانات تظهر في الخطابات والفواتير') }}</h2><p class="mb-5 text-muted">{{ __('الهاتف والرقم الضريبي لكل فرع يُكتبان في صفحة الفرع.') }}</p>
        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-5">
            <x-input name="cr_number" label="السجل التجاري" :value="$s('cr_number')" dir="ltr" />
            <x-input name="company_tax_number" label="الرقم الضريبي" :value="$s('company_tax_number')" dir="ltr" />
            <x-input name="company_phone" label="الهاتف" :value="$s('company_phone')" dir="ltr" />
            <x-input name="company_email" label="البريد الإلكتروني" type="email" :value="$s('company_email')" dir="ltr" />
            <x-input name="company_website" label="الموقع" :value="$s('company_website')" dir="ltr" />
            <x-input name="company_address" label="العنوان" :value="$s('company_address')" />
            <x-input name="letter_footer" label="سطر إضافي أسفل الخطاب" :value="$s('letter_footer')" />
            <x-input name="brand_color" label="لون الخطابات" type="color" :value="$s('brand_color') ?: '#16324f'" class="p-1!" />
        </div>
    </section>
    <section class="card p-6 grid md:grid-cols-[15rem_minmax(0,1fr)] gap-6 items-center">
        <div>
            <p class="mb-1.5 font-semibold" id="stamp-label">{{ __('ختم الشركة') }} <span class="font-normal text-muted">{{ __('(اختياري)') }}</span></p>
            <label class="grid place-items-center h-32 rounded-lg border-2 border-dashed border-line bg-canvas cursor-pointer hover:border-brand overflow-hidden focus-within:border-brand">
                <img id="stamp-preview" alt="" class="max-h-28 max-w-full object-contain p-2" @if ($s('stamp_file')) src="{{ route('brand', 'stamp') }}?v={{ $s('stamp_file') }}" @else hidden @endif>
                <span id="stamp-empty" class="px-4 text-center text-muted" @if ($s('stamp_file')) hidden @endif>{{ __('اضغط لاختيار الصورة') }}</span>
                <input type="file" name="stamp" accept="image/png,image/jpeg" class="sr-only" aria-labelledby="stamp-label" data-preview="stamp">
            </label>
            @if ($s('stamp_file'))<x-check name="remove_stamp" label="إزالة الختم" />@endif
        </div>
        <p class="text-muted">{{ __('يظهر الختم على خطابات الشركة الرسمية وخطابات التعريف المعتمدة، ولا يظهر على طلبات الموظفين.') }}</p>
    </section>
    <button class="btn">{{ __('حفظ الإعدادات') }}</button>
</form>
<script>
    document.querySelectorAll('[data-preview]').forEach(i => i.addEventListener('change', () => {
        const file = i.files[0], img = document.getElementById(i.dataset.preview + '-preview');
        if (!file) return;
        img.src = URL.createObjectURL(file); img.hidden = false; document.getElementById(i.dataset.preview + '-empty').hidden = true;
    }));
</script>
@endsection

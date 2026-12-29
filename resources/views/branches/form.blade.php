@extends('layouts.app')
@section('title', $branch->exists ? __('تعديل فرع ').$branch->name : __('إضافة فرع'))
@section('content')
<form method="post" action="{{ $branch->exists ? route('branches.update', $branch) : route('branches.store') }}" class="card p-6 max-w-3xl grid sm:grid-cols-2 gap-5">
    @csrf @if ($branch->exists) @method('put') @endif
    <x-input name="number" label="رقم الفرع" type="number" min="1" max="999" :value="$branch->number" required hint="يبدأ به رقم كل مستند في هذا الفرع." />
    <x-input name="name" label="اسم الفرع" :value="$branch->name" required />
    <x-select name="country_code" label="البلد" :options="$countries->pluck('name', 'code')" :value="$branch->country_code" />
    <x-select name="currency_code" label="العملة الأساسية" :options="$currencies->pluck('name', 'code')" :value="$branch->currency_code" />
    @if ($branch->exists)
        <div><p class="mb-1.5 font-semibold">{{ __('نسبة الضريبة') }}</p><p><bdi class="num">{{ $branch->currentTax() }}%</bdi> @can('taxes.manage')<a class="link ms-2" href="{{ route('taxes.index') }}">{{ __('تعديل النسبة') }}</a>@endcan</p></div>
    @else
        <x-input name="tax_rate" label="نسبة الضريبة %" type="number" step="0.01" min="0" max="100" :value="$branch->tax_rate" required hint="راجعها حسب نظام البلد. ضع 0 إن لم يكن الفرع مسجلًا." />
    @endif
    <x-input name="tax_number" label="الرقم الضريبي" :value="$branch->tax_number" dir="ltr" />
    <x-input name="phone" label="الهاتف" type="tel" :value="$branch->phone" dir="ltr" />
    <x-input name="address" label="العنوان" :value="$branch->address" />
    <div class="sm:col-span-2"><x-check name="is_active" label="الفرع نشط" :checked="$errors->any() ? old('is_active') : $branch->is_active" /></div>
    <div class="sm:col-span-2 flex gap-3"><button class="btn">{{ __('حفظ الفرع') }}</button><a class="btn-quiet" href="{{ route('branches.index') }}">{{ __('إلغاء') }}</a></div>
</form>
<script>
    const defaults = @json($countries->mapWithKeys(fn ($c) => [$c->code => [$c->currency_code, (float) $c->default_tax_rate]]));
    document.getElementById('country_code').addEventListener('change', (e) => {
        const [currency, tax] = defaults[e.target.value];
        document.getElementById('currency_code').value = currency;
        const rate = document.getElementById('tax_rate'); if (rate) rate.value = tax;
    });
</script>
@endsection

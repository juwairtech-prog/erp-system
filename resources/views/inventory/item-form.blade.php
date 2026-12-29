@extends('layouts.app')
@section('title', $item->exists ? __('تعديل الصنف ').$item->code : __('إضافة صنف'))
@section('content')
<form method="post" action="{{ $item->exists ? route('items.update', $item) : route('items.store') }}" class="max-w-4xl space-y-5">
    @csrf @if ($item->exists) @method('put') @endif
    <div class="card p-6 grid sm:grid-cols-2 gap-5">
        <x-input name="code" label="رمز الصنف أو رقم القطعة" :value="$item->code" required dir="ltr" />
        <x-input name="name" label="اسم الصنف" :value="$item->name" required />
        <x-select name="unit_id" label="الوحدة" :options="$units->mapWithKeys(fn ($u) => [$u->id => __($u->name)])" :value="$item->unit_id" />
        <x-input name="category" label="التصنيف" :value="$item->category?->name" list="categories" hint="اختر تصنيفًا موجودًا أو اكتب اسمًا جديدًا." />
        <x-input name="brand" label="العلامة" :value="$item->brand" />
        <x-input name="barcode" label="الباركود" :value="$item->barcode" dir="ltr" />
        <x-input name="reorder_level" label="حد الطلب" :value="(float) $item->reorder_level ?: null" inputmode="decimal" dir="ltr" hint="يظهر الصنف في قائمة النواقص عندما يصل رصيده إلى هذه الكمية." />
        <x-input name="notes" label="ملاحظات" :value="$item->notes" />
        <datalist id="categories">@foreach ($categories as $c)<option value="{{ $c->name }}"></option>@endforeach</datalist>
        <x-check name="is_taxable" label="خاضع للضريبة" :checked="$errors->any() ? old('is_taxable') : $item->is_taxable" />
        <x-check name="is_active" label="الصنف نشط" :checked="$errors->any() ? old('is_active') : $item->is_active" />
    </div>
    @if ($parts)
        @include('inventory.rows', ['group' => 'numbers', 'title' => __('أرقام القطعة الأخرى'), 'rows' => $numbers, 'columns' => ['number' => __('الرقم'), 'brand' => __('الشركة')]])
        @include('inventory.rows', ['group' => 'vehicles', 'title' => __('السيارات المتوافقة'), 'rows' => $vehicles, 'columns' => ['make' => __('الشركة'), 'model' => __('الموديل'), 'year_from' => __('من سنة'), 'year_to' => __('إلى سنة')]])
    @endif
    @include('inventory.rows', ['group' => 'attributes', 'title' => __('خصائص إضافية'), 'rows' => $attributes, 'columns' => ['name' => __('الخاصية'), 'value' => __('القيمة')]])
    <div class="card p-6"><x-input name="alternatives" label="رموز الأصناف البديلة" :value="$alternatives" dir="ltr" hint="افصل بين الرموز بفاصلة. يجب أن تكون مسجلة من قبل." /></div>
    <div class="flex gap-3"><button class="btn">{{ __('حفظ الصنف') }}</button><a class="btn-quiet" href="{{ $item->exists ? route('items.show', $item) : route('items.index') }}">{{ __('إلغاء') }}</a></div>
</form>
<script>
    document.querySelectorAll('[data-rows]').forEach(box => {
        const list = box.querySelector('[data-list]'), tpl = box.querySelector('template');
        let next = list.children.length;
        box.querySelector('[data-add]').addEventListener('click', () => {
            const row = tpl.content.firstElementChild.cloneNode(true), i = next++;
            row.querySelectorAll('[data-n]').forEach(el => el.name = `${box.dataset.rows}[${i}][${el.dataset.n}]`);
            list.append(row); row.querySelector('input').focus();
        });
        list.addEventListener('click', e => e.target.closest('[data-remove]')?.closest('[data-row]').remove());
    });
</script>
@endsection

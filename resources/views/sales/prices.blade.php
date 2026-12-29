@extends('layouts.app')
@section('title', __('أسعار البيع - ').$branch->name)
@section('content')
<p class="mb-5">{{ __('الأسعار بعملة الفرع (') }}{{ $branch->currency_code }}{{ __(') وقبل الضريبة.') }}</p>
<form class="mb-5 flex flex-wrap items-end gap-4">
    <div class="grow max-w-md"><label class="mb-1.5 block font-semibold" for="q">{{ __('بحث') }}</label><input class="field" type="search" id="q" name="q" value="{{ request('q') }}" placeholder="{{ __('الاسم أو الرقم أو السيارة') }}"></div>
    <div><label class="mb-1.5 block font-semibold" for="category_id">{{ __('التصنيف') }}</label><select class="field" id="category_id" name="category_id"><option value="">{{ __('الكل') }}</option>@foreach ($categories as $c)<option value="{{ $c->id }}" @selected(request('category_id') == $c->id)>{{ $c->name }}</option>@endforeach</select></div>
    <x-check name="missing" label="بلا سعر فقط" :checked="request()->boolean('missing')" /><button class="btn-quiet">{{ __('بحث') }}</button>
</form>
<form method="post" action="{{ route('prices.update') }}">
    @csrf @method('put') <input type="hidden" name="branch_id" value="{{ $branch->id }}">
    <div class="card overflow-x-auto"><table class="table"><thead><tr><th>{{ __('الرمز') }}</th><th>{{ __('الصنف') }}</th>@if ($costs !== null)<th>{{ __('متوسط التكلفة') }}</th>@endif<th>{{ __('سعر التجزئة') }}</th><th>{{ __('سعر الجملة') }}</th>@if ($costs !== null)<th>{{ __('الربح على التكلفة') }}</th>@endif</tr></thead><tbody>
    @forelse ($items as $i)@php($p = $prices->get($i->id))
        <tr data-cost="{{ $costs[$i->id] ?? '' }}"><td class="whitespace-nowrap"><bdi>{{ $i->code }}</bdi></td><td>{{ $i->name }}</td>@if ($costs !== null)<td class="num">{{ isset($costs[$i->id]) ? number_format($costs[$i->id], 2) : '' }}</td>@endif
        @foreach (['retail' => __('سعر التجزئة'), 'wholesale' => __('سعر الجملة')] as $k => $label)<td><input class="field num w-32!" name="prices[{{ $i->id }}][{{ $k }}]" value="{{ old("prices.$i->id.$k", $p?->$k === null ? '' : (float) $p->$k) }}" inputmode="decimal" dir="ltr" data-price="{{ $k }}" aria-label="{{ $label }} {{ $i->code }}"></td>@endforeach
        @if ($costs !== null)<td class="num font-semibold" data-margin></td>@endif</tr>
    @empty
        <tr><td colspan="6" class="text-muted">{{ __('لا توجد أصناف مطابقة.') }}</td></tr>
    @endforelse
    </tbody></table></div>
    @if ($items->isNotEmpty())<button class="btn mt-5">{{ __('حفظ أسعار هذه الصفحة') }}</button>@endif
</form>
{{ $items->links() }}
<div class="mt-8 grid lg:grid-cols-2 gap-6 items-start">
@if ($costs !== null)
<form method="post" action="{{ route('prices.suggest') }}" class="card p-6 grid sm:grid-cols-2 gap-5" onsubmit="return confirm({{ Js::from(__('سيُسعَّر كل صنف له رصيد وتكلفة. هل تتابع؟')) }})">
    @csrf <input type="hidden" name="branch_id" value="{{ $branch->id }}"><h2 class="sm:col-span-2">{{ __('تسعير حسب نسبة الربح') }}</h2>
    <x-input name="percent" label="الربح على التكلفة %" required inputmode="decimal" dir="ltr" hint="مثال: تكلفة 100 مع 25% تعطي سعر 125." />
    <x-select name="round" label="التقريب لأعلى إلى" :options="array_combine(App\Modules\Sales\Http\Controllers\PriceController::ROUNDING, App\Modules\Sales\Http\Controllers\PriceController::ROUNDING)" value="0.5" />
    <x-select name="target" label="السعر" :options="['retail' => __('تجزئة'), 'wholesale' => __('جملة')]" />
    <div><label class="mb-1.5 block font-semibold" for="suggest-category">{{ __('التصنيف') }}</label><select class="field" id="suggest-category" name="category_id"><option value="">{{ __('كل الأصناف') }}</option>@foreach ($categories as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></div>
    <div class="sm:col-span-2"><x-check name="replace" label="استبدال الأسعار المسجلة أيضًا" hint="بدون هذا الخيار يُسعَّر ما ليس له سعر فقط." /></div>
    <button class="btn-quiet sm:justify-self-start">{{ __('تسعير الأصناف') }}</button>
</form>
@endif
@if ($others->isNotEmpty())
<form method="post" action="{{ route('prices.copy') }}" class="card p-6" onsubmit="return confirm({{ Js::from(__('ستُستبدل أسعار الفروع المختارة. هل تتابع؟')) }})">
    @csrf <input type="hidden" name="branch_id" value="{{ $branch->id }}"><h2 class="mb-3">{{ __('نسخ أسعار هذا الفرع إلى فروع أخرى') }}</h2>
    @foreach ($others as $b)<x-check name="branches[]" :value="$b->id" :label="$b->name" />@endforeach
    <button class="btn-quiet mt-3">{{ __('نسخ الأسعار') }}</button>
</form>
@endif
</div>
<script>
    document.querySelectorAll('tr[data-cost]').forEach(row => {
        const cost = parseFloat(row.dataset.cost), out = row.querySelector('[data-margin]'), inputs = [...row.querySelectorAll('[data-price]')];
        const show = () => {
            if (! out || ! cost) return;
            const parts = inputs.map(i => parseFloat(i.value)).filter(v => v > 0).map(v => (v / cost - 1) * 100);
            out.textContent = parts.map(m => m.toFixed(1) + '%').join(' / '); out.classList.toggle('text-red-700', parts.some(m => m < 0));
        };
        inputs.forEach(i => i.addEventListener('input', () => { i.value = i.value.replace(/[٠-٩]/g, d => '٠١٢٣٤٥٦٧٨٩'.indexOf(d)).replace(/٫/g, '.').replace(/[,٬\s]/g, ''); show(); })); show();
    });
</script>
@endsection

@extends('layouts.app')
@section('title', __('فاتورة على التسليم ').$delivery->number)
@section('content')
<form method="post" action="{{ route('sales-invoices.store') }}" onsubmit="return confirm({{ Js::from(__('بعد الترحيل لا يمكن تعديل الفاتورة. هل تتابع؟')) }})">
    @csrf <input type="hidden" name="delivery_id" value="{{ $delivery->id }}"><input type="hidden" id="currency_code" value="{{ $delivery->currency_code }}">
    <p class="mb-4">{{ __('العميل:') }} <strong>{{ __($delivery->customer->name) }}</strong>{{ __('، والعملة') }} {{ $delivery->currency_code }}{{ __('.') }}</p>
    <div class="card p-6 mb-5 grid sm:grid-cols-2 lg:grid-cols-3 gap-5">
        <x-input name="date" label="التاريخ" type="date" :value="now()->format('Y-m-d')" required />
        <x-input name="due_date" label="تاريخ الاستحقاق" type="date" required data-customer="{{ $delivery->customer_id }}" />
        <x-input name="exchange_rate" label="سعر الصرف" inputmode="decimal" dir="ltr" />
        <x-input name="discount" label="خصم على الفاتورة كاملة" inputmode="decimal" dir="ltr" hint="مبلغ قبل الضريبة، يوزع على الأصناف." />
        <x-input name="notes" label="ملاحظات" />
    </div>
    <div class="card overflow-x-auto"><table class="table"><thead><tr><th>{{ __('الرمز') }}</th><th>{{ __('الصنف') }}</th><th>{{ __('الكمية') }}</th><th>{{ __('سعر الوحدة') }}</th><th>{{ __('خصم %') }}</th><th>{{ __('ضريبة %') }}</th></tr></thead><tbody>
    @foreach ($delivery->lines->values() as $i => $l)
        <tr><td><bdi>{{ $l->item->code }}</bdi></td><td>{{ $l->item->name }}</td><td><input type="hidden" name="lines[{{ $i }}][delivery_line_id]" value="{{ $l->id }}"><input class="field num w-28!" name="lines[{{ $i }}][quantity]" value="{{ old('lines.'.$i.'.quantity', round($l->quantity - $l->invoiced_quantity, 3)) }}" inputmode="decimal" dir="ltr" aria-label="{{ __('الكمية') }}"></td><td><input class="field num w-28!" name="lines[{{ $i }}][unit_price]" value="{{ old('lines.'.$i.'.unit_price', (float) $l->unit_price) }}" inputmode="decimal" dir="ltr" aria-label="{{ __('سعر الوحدة') }}"></td><td><input class="field num w-28!" name="lines[{{ $i }}][discount_percent]" value="{{ old('lines.'.$i.'.discount_percent', (float) $l->discount_percent ?: '') }}" inputmode="decimal" dir="ltr" aria-label="{{ __('خصم %') }}"></td><td><input class="field num w-28!" @cannot('taxes.manage') readonly @endcannot name="lines[{{ $i }}][tax_rate]" value="{{ old('lines.'.$i.'.tax_rate', $l->item->is_taxable ? $tax : 0) }}" inputmode="decimal" dir="ltr" aria-label="{{ __('ضريبة %') }}"></td></tr>
    @endforeach
    </tbody></table></div>
    <div class="card p-4 mt-4 flex flex-wrap gap-x-8 gap-y-2" aria-live="polite"><span>{{ __('الصافي قبل الضريبة:') }} <strong class="num" id="sub"></strong></span><span>{{ __('الضريبة:') }} <strong class="num" id="vat"></strong></span><span>{{ __('الإجمالي:') }} <strong class="num" id="grand"></strong></span></div>
    <div class="card p-6 mt-5 grid sm:grid-cols-2 gap-5">
        <x-select name="paid_account_id" label="الدفع الآن" :options="['' => __('آجل، يُسدد لاحقًا')] + $accounts->mapWithKeys(fn ($a) => [$a->id => $a->code.' - '.__($a->name)])->all()" :required="false" hint="اختر الصندوق أو البنك إن دفع العميل عند البيع." />
        <x-input name="paid_amount" label="المبلغ المدفوع" inputmode="decimal" dir="ltr" hint="اتركه فارغًا إن دفع كامل الفاتورة." />
    </div>
    <div class="mt-5 flex gap-3"><button class="btn">{{ __('ترحيل الفاتورة') }}</button><a class="btn-quiet" href="{{ route('deliveries.show', $delivery) }}">{{ __('إلغاء') }}</a></div>
</form>
@include('sales.currency')
<script>
    (() => {
        const form = document.getElementById('sub').closest('form'), latin = (v) => parseFloat(v.replace(/[٠-٩]/g, d => '٠١٢٣٤٥٦٧٨٩'.indexOf(d)).replace(/٫/g, '.').replace(/[,٬\s]/g, '')) || 0, round = (v) => Math.round((v + Number.EPSILON) * 100) / 100;
        const show = (id, v) => { document.getElementById(id).textContent = v.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
        const totals = () => {
            const rows = [...form.querySelectorAll('tbody tr')].map(r => [...r.querySelectorAll('input:not([type=hidden])')].map(i => latin(i.value)));
            const nets = rows.map(([q, p, d]) => round(q * p * (1 - d / 100))), sum = nets.reduce((a, b) => a + b, 0), off = Math.min(latin(document.getElementById('discount').value), sum);
            const groups = {}; rows.forEach((r, i) => { groups[r[3]] = (groups[r[3]] ?? 0) + nets[i] - (sum ? off * nets[i] / sum : 0); });
            const vat = Object.entries(groups).reduce((s, [t, n]) => s + round(n * t / 100), 0);
            show('sub', sum - off); show('vat', vat); show('grand', sum - off + vat);
        };
        form.addEventListener('input', totals); totals();
    })();
</script>
@endsection

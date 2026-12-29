@extends('layouts.app')
@section('title', __('سند صرف لمورد'))
@section('content')
<form method="post" action="{{ route('payments.store') }}">
    @csrf <input type="hidden" name="branch_id" value="{{ $branch->id }}">
    <p class="mb-4">{{ __('الفرع:') }} <strong>{{ $branch->name }}</strong></p>
    <div class="card p-6 mb-5 grid sm:grid-cols-2 lg:grid-cols-3 gap-5">
        <x-select name="supplier_id" label="المورد" :options="['' => __('اختر المورد')] + $suppliers->pluck('name', 'id')->all()" :value="$chosen?->supplier_id" />
        <x-input name="date" label="التاريخ" type="date" :value="now()->format('Y-m-d')" required />
        <x-select name="account_id" label="الدفع من" :options="$accounts->mapWithKeys(fn ($a) => [$a->id => $a->code.' - '.__($a->name)])" />
        <x-select name="currency_code" label="العملة" :options="$currencies->pluck('name', 'code')" :value="$chosen?->currency_code ?? $branch->currency_code" />
        <x-input name="exchange_rate" label="سعر الصرف" inputmode="decimal" dir="ltr" />
        <x-input name="amount" label="المبلغ" :value="$chosen?->due()" required inputmode="decimal" dir="ltr" />
        <x-input name="reference" label="رقم الشيك أو الحوالة" dir="ltr" />
        <x-input name="notes" label="ملاحظات" :value="null" />
    </div>
    <section class="card overflow-x-auto"><div class="px-4 pt-4 pb-2 flex flex-wrap items-center justify-between gap-3"><h2>{{ __('توزيع المبلغ على الفواتير') }}</h2><button type="button" class="btn-quiet" id="spread">{{ __('توزيع على الأقدم') }}</button></div>
        <table class="table"><thead><tr><th>{{ __('الفاتورة') }}</th><th>{{ __('رقم المورد') }}</th><th>{{ __('الاستحقاق') }}</th><th>{{ __('المتبقي') }}</th><th>{{ __('المسدد الآن') }}</th></tr></thead><tbody id="open"></tbody></table>
        <p class="p-4">{{ __('غير موزع:') }} <strong class="num" id="rest">0.00</strong> <span class="text-muted">{{ __('يبقى دفعة مقدمة في حساب المورد.') }}</span></p></section>
    <div class="mt-5 flex gap-3"><button class="btn">{{ __('ترحيل السند') }}</button><a class="btn-quiet" href="{{ route('payments.index') }}">{{ __('إلغاء') }}</a></div>
</form>
@include('purchasing.currency')
<script>
    const open = @json($open), given = @json((object) old('allocations', $chosen ? [$chosen->id => $chosen->due()] : [])), body = document.getElementById('open');
    const supplier = document.getElementById('supplier_id'), currency = document.getElementById('currency_code'), amount = document.getElementById('amount');
    const clean = (v) => v.replace(/[٠-٩]/g, d => '٠١٢٣٤٥٦٧٨٩'.indexOf(d)).replace(/٫/g, '.').replace(/[,٬\s]/g, '');
    const inputs = () => [...body.querySelectorAll('input')], num = (v) => parseFloat(v) || 0;
    const rest = () => { document.getElementById('rest').textContent = (num(amount.value) - inputs().reduce((s, i) => s + num(i.value), 0)).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
    function draw() {
        body.replaceChildren(...open.filter(i => String(i.supplier) === supplier.value && i.currency === currency.value).map(i => {
            const tr = document.createElement('tr');
            [i.number, i.ref, i.date, i.due.toLocaleString('en-US', { minimumFractionDigits: 2 })].forEach(v => { const td = document.createElement('td'), b = document.createElement('bdi'); b.dir = 'ltr'; b.className = 'num'; b.textContent = v; td.append(b); tr.append(td); });
            const el = Object.assign(document.createElement('input'), { className: 'field num w-32!', name: `allocations[${i.id}]`, value: given[i.id] ?? '', inputMode: 'decimal', dir: 'ltr' });
            el.dataset.due = i.due; el.setAttribute('aria-label', i.number); el.addEventListener('input', () => { el.value = clean(el.value); rest(); });
            const td = document.createElement('td'); td.append(el); tr.append(td); return tr;
        }));
        rest();
    }
    supplier.addEventListener('change', draw); currency.addEventListener('change', draw);
    amount.addEventListener('input', () => { amount.value = clean(amount.value); rest(); });
    document.getElementById('spread').addEventListener('click', () => { let left = Math.round(num(amount.value) * 100); inputs().forEach(i => { const v = Math.min(left, Math.round(i.dataset.due * 100)); i.value = v > 0 ? (v / 100).toFixed(2) : ''; left -= Math.max(v, 0); }); rest(); });
    draw();
</script>
@endsection

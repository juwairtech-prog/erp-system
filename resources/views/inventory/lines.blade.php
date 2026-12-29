@php($columns ??= $cost ? ['quantity' => __('الكمية'), 'unit_cost' => __('تكلفة الوحدة')] : ['quantity' => __('الكمية')])
@php($priced = isset($columns['unit_cost']) || isset($columns['unit_price']))
<div id="lines" class="space-y-3"></div>
<button type="button" id="add-line" class="btn-quiet mt-3">{{ __('إضافة صنف') }}</button>
<template id="line"><fieldset class="card p-4 grid grid-cols-2 gap-3 items-start md:grid-cols-[var(--cols)]" style="--cols: minmax(12rem, 3fr) repeat({{ count($columns) }}, minmax(4.5rem, 1fr)) {{ $priced ? 'minmax(5rem, 1fr)' : '' }} auto">
    <div class="relative col-span-2 md:col-span-1"><label><span class="text-sm text-muted">{{ __('الصنف') }}</span><input class="field" data-pick dir="auto" autocomplete="off" placeholder="{{ __('اكتب الرقم أو الاسم') }}"></label>
        <input type="hidden" data-n="item_id"><ul class="absolute z-10 inset-x-0 card shadow-lg max-h-72 overflow-y-auto hidden" data-results></ul><p class="mt-1 text-sm text-muted" data-info></p></div>
    @foreach ($columns as $key => $label)<label><span class="text-sm text-muted">{{ __($label) }}</span><input class="field num" data-n="{{ $key }}" inputmode="decimal" dir="ltr" @if ($key === 'tax_rate' && isset($sale) && ! auth()->user()->can('taxes.manage')) readonly @endif></label>@endforeach
    @if ($priced)<p><span class="block text-sm text-muted">{{ isset($columns['unit_price']) ? __('الصافي') : __('القيمة') }}</span><strong class="num leading-11" data-total>0.00</strong></p>@endif
    <button type="button" class="col-span-2 md:col-span-1 md:mt-6 min-h-11 px-2 text-red-700 cursor-pointer" data-remove>{{ __('حذف') }}</button>
</fieldset></template>
@if ($priced)<div class="card p-4 mt-4 flex flex-wrap gap-x-8 gap-y-2" aria-live="polite">
    @if (isset($columns['tax_rate']))<span>{{ __('الصافي قبل الضريبة:') }} <strong class="num" id="sub">0.00</strong></span><span>{{ __('الضريبة:') }} <strong class="num" id="vat">0.00</strong></span>@endif
    <span>{{ __('الإجمالي:') }} <strong class="num" id="grand">0.00</strong></span></div>@endif
<script>
    const box = document.getElementById('lines'), tpl = document.getElementById('line'), warehouse = document.getElementById('warehouse_id');
    const clean = (v) => v.replace(/[٠-٩]/g, d => '٠١٢٣٤٥٦٧٨٩'.indexOf(d)).replace(/٫/g, '.').replace(/[,٬\s]/g, '');
    const money = (v) => v.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    let next = 0;
    const taxes = @json($taxes ?? []), discount = document.getElementById('discount'), day = document.getElementById('date'), val = (r, n) => parseFloat(r.querySelector(`[data-n=${n}]`)?.value) || 0, round = (v) => Math.round((v + Number.EPSILON) * 100) / 100;
    const taxOn = () => taxes.filter(t => t.date <= day.value).at(-1)?.rate ?? 0;
    @isset($sale)
    // سعر البيع المقترح حسب فئة العميل، بعملة المستند
    const buyers = @json($sale->pluck('price_type', 'id')), saleRates = @json($rates), home = @json($branch->currency_code), buyer = document.getElementById('customer_id'), coin = document.getElementById('currency_code'), rateBox = document.getElementById('exchange_rate');
    function price(row) {
        const el = row.querySelector('[data-n=unit_price]'), p = row.prices;
        if (! p || (el.value && el.dataset.auto !== '1')) return;
        const rate = coin.value === home ? 1 : parseFloat(rateBox?.value) || saleRates.filter(r => r.currency === coin.value && r.date <= day.value).at(-1)?.rate || 0;
        const list = buyers[buyer.value] === 'wholesale' ? p.wholesale ?? p.retail : p.retail;
        el.value = list && rate ? Math.round(list / rate * 10000) / 10000 : ''; el.dataset.auto = '1';
    }
    const reprice = () => { box.querySelectorAll('fieldset').forEach(price); totals(); };
    [buyer, coin, day, rateBox].forEach(el => el?.addEventListener('change', () => setTimeout(reprice)));
    @endisset
    function totals() {
        if (! document.getElementById('grand')) return;
        const rows = [...box.querySelectorAll('fieldset')], nets = rows.map(r => round(val(r, 'quantity') * (val(r, 'unit_cost') || val(r, 'unit_price')) * (1 - val(r, 'discount_percent') / 100)));
        const sum = nets.reduce((a, b) => a + b, 0), off = Math.min(parseFloat(discount?.value) || 0, sum);
        let vat = 0;
        const groups = {}; rows.forEach((r, i) => { r.querySelector('[data-total]').textContent = money(nets[i]); const t = val(r, 'tax_rate'); groups[t] = (groups[t] ?? 0) + nets[i] - (sum ? off * nets[i] / sum : 0); });
        for (const t in groups) vat += round(groups[t] * t / 100);
        document.getElementById('grand').textContent = money(sum - off + vat);
        if (document.getElementById('sub')) { document.getElementById('sub').textContent = money(sum - off); document.getElementById('vat').textContent = money(vat); }
    }
    function add(line = {}) {
        const row = tpl.content.firstElementChild.cloneNode(true), i = next++;
        const pick = row.querySelector('[data-pick]'), id = row.querySelector('[data-n=item_id]'), results = row.querySelector('[data-results]'), info = row.querySelector('[data-info]');
        row.querySelectorAll('[data-n]').forEach(el => {
            el.name = `lines[${i}][${el.dataset.n}]`; el.value = line[el.dataset.n] ?? '';
            if (el.inputMode === 'decimal') el.addEventListener('input', () => { el.value = clean(el.value); el.dataset.auto = ''; totals(); });
        });
        pick.value = line.label ?? '';
        const choose = (item) => {
            id.value = item.id; pick.value = `${item.code} - ${item.name}`; results.classList.add('hidden');
            const tax = row.querySelector('[data-n=tax_rate]'); if (tax) { tax.value = item.taxable ? taxOn() : 0; tax.dataset.auto = item.taxable ? '1' : ''; }
            info.textContent = (warehouse ? {{ Js::from(__('الرصيد في المستودع: ')) }} : {{ Js::from(__('رصيد الفرع: ')) }}) + item.stock + ' ' + item.unit;
            @isset($sale)
            row.prices = item.prices ?? {}; const priceBox = row.querySelector('[data-n=unit_price]'); priceBox.value = ''; price(row); totals();
            if (item.cost != null) info.textContent += {{ Js::from(__('، التكلفة: ')) }} + item.cost;
            if (! item.prices?.retail && ! item.prices?.wholesale) info.textContent += {{ Js::from(__('، لا سعر مسجل')) }};
            @endisset row.querySelector('[data-n=quantity]').focus();
        };
        let timer, turn = 0;
        pick.addEventListener('input', () => {
            id.value = ''; info.textContent = ''; clearTimeout(timer);
            const q = pick.value.trim(), mine = ++turn;
            if (! q) return results.classList.add('hidden');
            timer = setTimeout(async () => {
                const url = new URL(@json(route('items.search'))); url.searchParams.set('q', q); url.searchParams.set('warehouse_id', warehouse?.value ?? ''); @isset($sale) url.searchParams.set('branch_id', {{ $branch->id }}); @endisset
                const found = await fetch(url, { headers: { Accept: 'application/json' } }).then(r => r.ok ? r.json() : []).catch(() => []);
                if (mine !== turn) return;
                results.replaceChildren(...(found.length ? found.map(item => {
                    const li = document.createElement('li'), b = document.createElement('button');
                    b.type = 'button'; b.className = 'block w-full text-start px-3 py-2.5 hover:bg-canvas focus:bg-canvas cursor-pointer'; b.textContent = `${item.code} - ${item.name} (${item.stock})`;
                    b.addEventListener('click', () => choose(item)); li.append(b); return li;
                }) : [Object.assign(document.createElement('li'), { className: 'px-3 py-2.5 text-muted', textContent: {{ Js::from(__('لا يوجد صنف مطابق.')) }} })]));
                results.classList.remove('hidden');
            }, 250);
        });
        pick.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); results.querySelector('button')?.click(); } });
        row.addEventListener('focusout', e => { if (! row.contains(e.relatedTarget)) results.classList.add('hidden'); });
        row.querySelector('[data-remove]').addEventListener('click', () => { row.remove(); totals(); });
        box.append(row);
        return pick;
    }
    @json($lines).forEach(add);
    document.getElementById('add-line').addEventListener('click', () => add().focus());
    discount?.addEventListener('input', () => { discount.value = clean(discount.value); totals(); });
    // عند تغيير التاريخ تتبع الضريبة المقترحة النسبة السارية فيه
    day?.addEventListener('change', () => { box.querySelectorAll('[data-n=tax_rate][data-auto="1"]').forEach(el => el.value = taxOn()); totals(); });
    totals();
</script>

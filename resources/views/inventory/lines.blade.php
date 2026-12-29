<div id="lines" class="space-y-3"></div>
<button type="button" id="add-line" class="btn-quiet mt-3">{{ __('إضافة صنف') }}</button>
<template id="line"><fieldset class="card p-4 grid grid-cols-2 {{ $cost ? 'md:grid-cols-[3fr_8rem_9rem_9rem_auto]' : 'md:grid-cols-[3fr_9rem_auto]' }} gap-3 items-start">
    <div class="relative col-span-2 md:col-span-1"><label><span class="text-sm text-muted">{{ __('الصنف') }}</span><input class="field" data-pick dir="auto" autocomplete="off" placeholder="{{ __('اكتب الرقم أو الاسم') }}"></label>
        <input type="hidden" data-n="item_id"><ul class="absolute z-10 inset-x-0 card shadow-lg max-h-72 overflow-y-auto hidden" data-results></ul><p class="mt-1 text-sm text-muted" data-info></p></div>
    <label><span class="text-sm text-muted">{{ __('الكمية') }}</span><input class="field num" data-n="quantity" inputmode="decimal" dir="ltr"></label>
    @if ($cost)<label><span class="text-sm text-muted">{{ __('تكلفة الوحدة') }}</span><input class="field num" data-n="unit_cost" inputmode="decimal" dir="ltr"></label>
    <p><span class="block text-sm text-muted">{{ __('القيمة') }}</span><strong class="num leading-11" data-total>0.00</strong></p>@endif
    <button type="button" class="col-span-2 md:col-span-1 md:mt-6 min-h-11 px-2 text-red-700 cursor-pointer" data-remove>{{ __('حذف') }}</button>
</fieldset></template>
@if ($cost)<p class="card p-4 mt-4">{{ __('الإجمالي:') }} <strong class="num" id="grand">0.00</strong></p>@endif
<script>
    const box = document.getElementById('lines'), tpl = document.getElementById('line'), warehouse = document.getElementById('warehouse_id');
    const clean = (v) => v.replace(/[٠-٩]/g, d => '٠١٢٣٤٥٦٧٨٩'.indexOf(d)).replace(/٫/g, '.').replace(/[,٬\s]/g, '');
    const money = (v) => v.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    let next = 0;
    function totals() {
        const grand = document.getElementById('grand');
        if (! grand) return;
        let sum = 0;
        box.querySelectorAll('fieldset').forEach(r => {
            const v = Math.round((parseFloat(r.querySelector('[data-n=quantity]').value) || 0) * (parseFloat(r.querySelector('[data-n=unit_cost]').value) || 0) * 100) / 100;
            r.querySelector('[data-total]').textContent = money(v); sum += v;
        });
        grand.textContent = money(sum);
    }
    function add(line = {}) {
        const row = tpl.content.firstElementChild.cloneNode(true), i = next++;
        const pick = row.querySelector('[data-pick]'), id = row.querySelector('[data-n=item_id]'), results = row.querySelector('[data-results]'), info = row.querySelector('[data-info]');
        row.querySelectorAll('[data-n]').forEach(el => {
            el.name = `lines[${i}][${el.dataset.n}]`; el.value = line[el.dataset.n] ?? '';
            if (el.inputMode === 'decimal') el.addEventListener('input', () => { el.value = clean(el.value); totals(); });
        });
        pick.value = line.label ?? '';
        const choose = (item) => {
            id.value = item.id; pick.value = `${item.code} - ${item.name}`; results.classList.add('hidden');
            info.textContent = {{ Js::from(__('الرصيد في المستودع: ')) }} + item.stock + ' ' + item.unit; row.querySelector('[data-n=quantity]').focus();
        };
        let timer, turn = 0;
        pick.addEventListener('input', () => {
            id.value = ''; info.textContent = ''; clearTimeout(timer);
            const q = pick.value.trim(), mine = ++turn;
            if (! q) return results.classList.add('hidden');
            timer = setTimeout(async () => {
                const url = new URL(@json(route('items.search'))); url.searchParams.set('q', q); url.searchParams.set('warehouse_id', warehouse.value);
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
    totals();
</script>

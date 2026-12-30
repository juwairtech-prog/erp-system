@extends('layouts.app')
@section('title', $entry->exists ? __('تعديل مسودة قيد ').$entry->id : __('إضافة قيد'))
@section('content')
<form method="post" id="entry" action="{{ $entry->exists ? route('journal.update', $entry) : route('journal.store') }}">
    @csrf @if ($entry->exists) @method('put') @endif
    <input type="hidden" name="branch_id" value="{{ $branch->id }}">
    <div class="card p-6 mb-5 grid sm:grid-cols-[12rem_1fr] gap-5">
        <x-input name="date" label="التاريخ" type="date" :value="$entry->date?->format('Y-m-d')" required />
        <x-input name="description" label="البيان" :value="$entry->description" required maxlength="255" />
        <p class="sm:col-span-2 text-muted">{{ __('الفرع:') }} <strong class="text-heading">{{ $branch->name }}</strong>{{ __('، وعملته') }} {{ __($branch->currency->name) }}.</p>
    </div>
    <div id="lines" class="space-y-3"></div>
    <button type="button" id="add" class="btn-quiet mt-3">{{ __('إضافة سطر') }}</button>
    <div class="card p-4 mt-5 flex flex-wrap gap-x-8 gap-y-2" aria-live="polite">
        <span>{{ __('المدين:') }} <strong class="num" id="sum-debit">0.00</strong></span><span>{{ __('الدائن:') }} <strong class="num" id="sum-credit">0.00</strong></span>
        <span id="diff" class="font-semibold"></span>
    </div>
    <div class="mt-5 flex flex-wrap gap-3">
        @can('journal.post')<button class="btn" name="action" value="post" onclick="return confirm({{ Js::from(__('بعد الترحيل لا يمكن تعديل القيد. هل تتابع؟')) }})">{{ __('حفظ وترحيل') }}</button>@endcan
        <button class="btn-quiet" name="action" value="draft">{{ __('حفظ مسودة') }}</button>
        <a class="btn-quiet" href="{{ route('journal.index') }}">{{ __('إلغاء') }}</a>
    </div>
</form>
<template id="row">
    <fieldset class="card p-4 grid grid-cols-2 md:grid-cols-[2fr_2fr_7rem_7rem_8rem_8rem_auto] gap-3 items-end">
        <label class="col-span-2 md:col-span-1"><span class="text-sm text-muted">{{ __('الحساب') }}</span><select class="field" data-n="account_id"><option value="">{{ __('اختر الحساب') }}</option>@foreach ($accounts as $a)<option value="{{ $a->id }}">{{ $a->code }} - {{ __($a->name) }}</option>@endforeach</select><select class="field mt-2 hidden" data-n="party_id" aria-label="{{ __('اسم المورد أو العميل') }}"></select></label>
        <label class="col-span-2 md:col-span-1"><span class="text-sm text-muted">{{ __('بيان السطر') }}</span><input class="field" data-n="description" maxlength="255"></label>
        <label><span class="text-sm text-muted">{{ __('العملة') }}</span><select class="field" data-n="currency_code">@foreach ($currencies as $c)<option value="{{ $c->code }}">{{ $c->code }}</option>@endforeach</select></label>
        <label><span class="text-sm text-muted">{{ __('السعر') }}</span><input class="field num" data-n="exchange_rate" inputmode="decimal" dir="ltr"></label>
        <label><span class="text-sm text-muted">{{ __('مدين') }}</span><input class="field num" data-n="debit" inputmode="decimal" dir="ltr"></label>
        <label><span class="text-sm text-muted">{{ __('دائن') }}</span><input class="field num" data-n="credit" inputmode="decimal" dir="ltr"></label>
        <button type="button" class="col-span-2 md:col-span-1 min-h-11 px-2 text-red-700 cursor-pointer" data-remove>{{ __('حذف') }}</button>
    </fieldset>
</template>
<script>
    const base = @json($branch->currency_code), parties = @json($parties), rates = @json($rates), box = document.getElementById('lines'), tpl = document.getElementById('row');
    let next = 0;
    const get = (row, n) => row.querySelector(`[data-n="${n}"]`);
    // تحويل الأرقام العربية والفواصل إلى صيغة يقبلها النظام
    const clean = (v) => v.replace(/[٠-٩]/g, d => '٠١٢٣٤٥٦٧٨٩'.indexOf(d)).replace(/٫/g, '.').replace(/[,٬\s]/g, '');
    const cents = (row, n) => Math.round((parseFloat(get(row, n).value) || 0) * (get(row, 'currency_code').value === base ? 1 : parseFloat(get(row, 'exchange_rate').value) || 0) * 100);
    const show = (c) => (c / 100).toLocaleString('en-US', { minimumFractionDigits: 2 });
    function total() {
        let d = 0, c = 0;
        box.querySelectorAll('fieldset').forEach(r => { d += cents(r, 'debit'); c += cents(r, 'credit'); });
        document.getElementById('sum-debit').textContent = show(d);
        document.getElementById('sum-credit').textContent = show(c);
        const diff = document.getElementById('diff');
        diff.textContent = d === c ? (d ? {{ Js::from(__('القيد متوازن')) }} : '') : {{ Js::from(__('الفرق: ')) }} + show(Math.abs(d - c));
        diff.className = 'font-semibold ' + (d === c ? 'text-teal-800' : 'text-red-700');
    }
    function currency(row, reset) {
        const code = get(row, 'currency_code').value, rate = get(row, 'exchange_rate');
        rate.readOnly = code === base;
        rate.classList.toggle('opacity-50', code === base);
        if (code === base) rate.value = 1; else if (reset) rate.value = rates[code] ?? '';
    }
    function add(line = {}) {
        const row = tpl.content.firstElementChild.cloneNode(true), i = next++;
        row.querySelectorAll('[data-n]').forEach(el => {
            el.name = `lines[${i}][${el.dataset.n}]`;
            el.value = line[el.dataset.n] ?? (el.dataset.n === 'currency_code' ? base : '');
            el.addEventListener('input', () => { if (el.inputMode === 'decimal') el.value = clean(el.value); });
            el.addEventListener('input', total);
        });
        const account = get(row, 'account_id'), party = get(row, 'party_id');
        const sync = () => {
            const kind = parties[account.value]; party.classList.toggle('hidden', ! kind);
            party.replaceChildren(new Option(kind?.label ?? '', ''), ...(kind?.list ?? []).map(p => new Option(p.name, p.id)));
        };
        account.addEventListener('change', sync); sync(); party.value = line.party_id ?? '';
        get(row, 'currency_code').addEventListener('change', () => { currency(row, true); total(); });
        ['debit', 'credit'].forEach((n, k, both) => get(row, n).addEventListener('input', e => { if (e.target.value) get(row, both[1 - k]).value = ''; total(); }));
        row.querySelector('[data-remove]').addEventListener('click', () => { row.remove(); total(); });
        currency(row, ! line.exchange_rate);
        box.append(row);
    }
    @json(array_values($lines)).forEach(add);
    document.getElementById('add').addEventListener('click', () => { add(); box.lastElementChild.querySelector('select').focus(); });
    total();
</script>
@endsection

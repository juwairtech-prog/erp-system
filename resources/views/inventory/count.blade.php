@extends('layouts.app')
@section('title', $doc->number ? __('الجرد ').$doc->number : __('جرد جارٍ'))
@section('actions')
<div class="flex flex-wrap gap-3 print:hidden">
    <a class="btn-quiet" href="{{ route('counts.sheet', $doc) }}">{{ __('ورقة الجرد للطباعة') }}</a>
    @if ($doc->status === 'draft')
        <form method="post" action="{{ route('counts.refresh', $doc) }}">@csrf<button class="btn-quiet">{{ __('تحديث الأرصدة الدفترية') }}</button></form>
        <form method="post" action="{{ route('counts.destroy', $doc) }}" onsubmit="return confirm({{ Js::from(__('حذف هذا الجرد؟')) }})">@csrf @method('delete')<button class="btn-danger">{{ __('حذف') }}</button></form>
        @can('stock.count_post')<form method="post" action="{{ route('counts.post', $doc) }}" onsubmit="return confirm({{ Js::from(__('سيُعدَّل المخزون حسب الكميات المجرودة. هل تتابع؟')) }})">@csrf<button class="btn">{{ __('ترحيل الجرد') }}</button></form>@endcan
    @endif
</div>
@endsection
@section('content')
<p class="mb-2">{{ $doc->branch->name }} - {{ __($doc->warehouse->name) }}، <bdi dir="ltr" class="num">{{ $doc->date->format('Y-m-d') }}</bdi></p>
<p class="mb-5">{{ __('عُدّ') }} <strong class="num">{{ $stats->counted }}</strong> {{ __('من') }} <strong class="num">{{ $stats->total }}</strong> {{ __('صنفًا، وفيها') }} <strong class="num">{{ $stats->different }}</strong> {{ __('فروقات.') }}
@if ($doc->status === 'draft' && $stats->counted < $stats->total) {{ __('الأصناف غير المعدودة لا يتغير رصيدها عند الترحيل.') }} @endif
@if ($doc->entry && auth()->user()->can('journal.view')) {{ __('القيد:') }} <a class="link num" href="{{ route('journal.show', $doc->entry) }}"><bdi dir="ltr">{{ $doc->entry->number }}</bdi></a>@endif</p>
<form class="mb-5 flex flex-wrap items-end gap-4 print:hidden">
    <div class="grow max-w-sm"><label class="mb-1.5 block font-semibold" for="q">{{ __('بحث') }}</label><input class="field" type="search" id="q" name="q" value="{{ request('q') }}"></div>
    <div><label class="mb-1.5 block font-semibold" for="show">{{ __('عرض') }}</label><select class="field" id="show" name="show"><option value="">{{ __('كل الأصناف') }}</option><option value="uncounted" @selected(request('show') === 'uncounted')>{{ __('غير المعدودة') }}</option><option value="different" @selected(request('show') === 'different')>{{ __('الفروقات فقط') }}</option></select></div>
    <button class="btn-quiet">{{ __('عرض') }}</button>
</form>
<form method="post" action="{{ route('counts.update', $doc) }}">
    @csrf @method('put')
    <div class="card overflow-x-auto"><table class="table"><thead><tr><th>{{ __('الرمز') }}</th><th>{{ __('الصنف') }}</th><th>{{ __('الدفتري') }}</th><th>{{ __('الفعلي') }}</th><th>{{ __('الفرق') }}</th>@if ($doc->status === 'posted' && auth()->user()->can('inventory.cost'))<th>{{ __('القيمة') }}</th>@endif</tr></thead><tbody>
    @forelse ($lines as $l)
        @php($diff = $l->counted_quantity === null ? null : $l->counted_quantity - $l->system_quantity)
        <tr><td class="whitespace-nowrap"><bdi>{{ $l->item->code }}</bdi></td><td>{{ $l->item->name }}</td><td class="whitespace-nowrap"><span class="num">@qty($l->system_quantity)</span> {{ __($l->item->unit->name) }}</td>
        <td>@if ($doc->status === 'draft')<input class="field num !w-28" name="counted[{{ $l->id }}]" value="{{ old('counted.'.$l->id, $l->counted_quantity === null ? '' : (float) $l->counted_quantity) }}" inputmode="decimal" dir="ltr" aria-label="{{ $l->item->code }}">@elseif ($l->counted_quantity !== null)<span class="num">@qty($l->counted_quantity)</span>@else<span class="text-muted">{{ __('لم يُعدّ') }}</span>@endif</td>
        <td class="num font-semibold {{ $diff < 0 ? 'text-red-700' : 'text-teal-800' }}">@if ($diff)<bdi dir="ltr">@qty($diff)</bdi>@endif</td>
        @if ($doc->status === 'posted' && auth()->user()->can('inventory.cost'))<td class="num"><bdi dir="ltr">@if ($diff)@money($l->value)@endif</bdi></td>@endif</tr>
    @empty
        <tr><td colspan="6" class="text-muted">{{ __('لا توجد أصناف مطابقة.') }}</td></tr>
    @endforelse
    </tbody></table></div>
    @if ($doc->status === 'draft' && $lines->isNotEmpty())<button class="btn mt-4">{{ __('حفظ كميات هذه الصفحة') }}</button>@endif
</form>
{{ $lines->links() }}
@if ($doc->status === 'draft')
<form method="post" action="{{ route('counts.update', $doc) }}" class="card p-5 mt-6 max-w-xl" id="add-item">
    @csrf @method('put') <h2 class="mb-3">{{ __('إضافة صنف غير موجود في القائمة') }}</h2>
    <div class="flex items-end gap-3"><label class="grow"><span class="text-sm text-muted">{{ __('الرقم أو الاسم') }}</span><input class="field" id="find" list="found" autocomplete="off"></label><datalist id="found"></datalist><input type="hidden" name="add_item_id"><button class="btn-quiet">{{ __('إضافة') }}</button></div>
</form>
<script>
    document.querySelectorAll('[inputmode=decimal]').forEach(el => el.addEventListener('input', () => el.value = el.value.replace(/[٠-٩]/g, d => '٠١٢٣٤٥٦٧٨٩'.indexOf(d)).replace(/٫/g, '.').replace(/[,٬\s]/g, '')));
    const find = document.getElementById('find'), form = document.getElementById('add-item'), ids = {};
    find.addEventListener('input', async () => {
        form.add_item_id.value = ids[find.value] ?? '';
        if (ids[find.value] || ! find.value.trim()) return;
        const url = new URL(@json(route('items.search'))); url.searchParams.set('q', find.value.trim());
        const items = await fetch(url).then(r => r.ok ? r.json() : []).catch(() => []);
        document.getElementById('found').replaceChildren(...items.map(i => { const t = `${i.code} - ${i.name}`; ids[t] = i.id; return new Option(t, t); }));
    });
    form.addEventListener('submit', e => { if (! form.add_item_id.value) { e.preventDefault(); find.focus(); } });
</script>
@endif
@endsection

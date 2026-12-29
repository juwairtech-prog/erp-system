@extends('layouts.app')
@section('title', __('استلام البضاعة ').$doc->number)
@section('actions')<div class="flex flex-wrap gap-3 print:hidden"><button type="button" class="btn-quiet print:hidden" onclick="window.print()">{{ __('طباعة') }}</button>@if ($doc->lines->contains(fn ($l) => $l->invoiced_quantity < $l->quantity))@can('purchases.invoice')<a class="btn" href="{{ route('purchase-invoices.create', ['receipt' => $doc->id]) }}">{{ __('تسجيل الفاتورة') }}</a>@endcan @endif</div>@endsection
@section('content')
<dl class="mb-5 grid grid-cols-2 md:grid-cols-4 gap-x-6 gap-y-3">
    <div><dt class="text-sm text-muted">{{ __('المورد') }}</dt><dd class="font-semibold">@can('suppliers.view')<a class="link" href="{{ route('suppliers.show', $doc->supplier) }}">{{ $doc->supplier->name }}</a>@else{{ $doc->supplier->name }}@endcan</dd></div>
    <div><dt class="text-sm text-muted">{{ __('المستودع') }}</dt><dd class="font-semibold">{{ $doc->branch->name }} - {{ __($doc->warehouse->name) }}</dd></div>
    <div><dt class="text-sm text-muted">{{ __('التاريخ') }}</dt><dd class="font-semibold"><bdi dir="ltr" class="num">{{ $doc->date->format('Y-m-d') }}</bdi></dd></div>
    <div><dt class="text-sm text-muted">{{ __('المستخدم') }}</dt><dd class="font-semibold">{{ $doc->user->name }}</dd></div>
    @if ($doc->order && auth()->user()->can('purchases.view'))<div><dt class="text-sm text-muted">{{ __('أمر الشراء') }}</dt><dd class="font-semibold"><a class="link num whitespace-nowrap" href="{{ route('purchase-orders.show', $doc->order) }}"><bdi dir="ltr">{{ $doc->order->number }}</bdi></a></dd></div>@endif
    @if ($doc->entry && auth()->user()->can('journal.view'))<div><dt class="text-sm text-muted">{{ __('القيد') }}</dt><dd class="font-semibold"><a class="link num whitespace-nowrap" href="{{ route('journal.show', $doc->entry) }}"><bdi dir="ltr">{{ $doc->entry->number }}</bdi></a></dd></div>@endif
    @if ($doc->notes)<div class="col-span-2"><dt class="text-sm text-muted">{{ __('ملاحظات') }}</dt><dd>{{ $doc->notes }}</dd></div>@endif
</dl>
<div class="card overflow-x-auto"><table class="table"><thead><tr><th>{{ __('الرمز') }}</th><th>{{ __('الصنف') }}</th><th>{{ __('الكمية') }}</th><th>{{ __('المفوتر') }}</th>@can('purchases.view')<th>{{ __('القيمة') }}</th>@endcan</tr></thead><tbody>
@foreach ($doc->lines as $l)<tr><td><bdi>{{ $l->item->code }}</bdi></td><td>{{ $l->item->name }}</td><td class="whitespace-nowrap"><span class="num">@qty($l->quantity)</span> {{ __($l->item->unit->name) }}</td><td class="num">@qty($l->invoiced_quantity)</td>@can('purchases.view')<td class="num">@money($l->value)</td>@endcan</tr>@endforeach
</tbody>@can('purchases.view')<tfoot><tr class="font-bold bg-canvas"><td colspan="4">{{ __('الإجمالي') }}</td><td class="num whitespace-nowrap">@money($doc->value) {{ $doc->branch->currency_code }}</td></tr></tfoot>@endcan</table></div>

@if ($doc->costs->isNotEmpty() && auth()->user()->can('purchases.view'))
<section class="card overflow-x-auto mt-6"><h2 class="px-4 pt-4 pb-2">{{ __('مصاريف الشراء الموزعة') }}</h2><table class="table"><thead><tr><th>{{ __('الرقم') }}</th><th>{{ __('التاريخ') }}</th><th>{{ __('البيان') }}</th><th>{{ __('الجهة') }}</th><th>{{ __('المبلغ') }}</th><th>{{ __('الضريبة') }}</th></tr></thead><tbody>
@foreach ($doc->costs as $c)<tr><td class="num whitespace-nowrap"><bdi dir="ltr">{{ $c->number }}</bdi></td><td class="whitespace-nowrap"><bdi dir="ltr" class="num">{{ $c->date->format('Y-m-d') }}</bdi></td><td>{{ $c->description }}</td><td>{{ $c->supplier?->name ?? __($c->account->name) }}</td><td class="num"><bdi dir="ltr">@money($c->amount)</bdi></td><td class="num"><bdi dir="ltr">@money($c->tax)</bdi></td></tr>@endforeach
</tbody></table></section>
@endif
@can('purchases.invoice')
<form method="post" action="{{ route('receipts.cost', $doc) }}" class="card p-6 mt-6 max-w-3xl grid sm:grid-cols-2 gap-5 print:hidden" onsubmit="return confirm({{ Js::from(__('سيُوزَّع المبلغ على تكلفة الأصناف. هل تتابع؟')) }})">
    @csrf <h2 class="sm:col-span-2">{{ __('إضافة مصروف شراء (شحن، جمارك، تحميل)') }}</h2>
    <x-input name="description" label="البيان" required />
    <x-input name="date" label="التاريخ" type="date" :value="now()->format('Y-m-d')" required />
    <x-input name="amount" :label="__('المبلغ قبل الضريبة').' ('.$doc->branch->currency_code.')'" required inputmode="decimal" dir="ltr" hint="يوزع حسب قيمة كل صنف فيرفع تكلفته. لتصحيح مصروف سابق أدخل مبلغًا سالبًا." />
    <x-input name="tax" label="الضريبة" inputmode="decimal" dir="ltr" />
    <div class="sm:col-span-2"><label class="mb-1.5 block font-semibold" for="payer">{{ __('يُدفع من أو يُقيد لصالح') }}</label><select class="field" id="payer" name="payer" required>
        <optgroup label="{{ __('نقدًا أو من البنك') }}">@foreach ($accounts as $a)<option value="a:{{ $a->id }}" @selected(old('payer') === 'a:'.$a->id)>{{ $a->code }} - {{ __($a->name) }}</option>@endforeach</optgroup>
        <optgroup label="{{ __('آجل على مورد') }}">@foreach ($suppliers as $s)<option value="s:{{ $s->id }}" @selected(old('payer') === 's:'.$s->id)>{{ $s->name }}</option>@endforeach</optgroup></select></div>
    <button class="btn sm:justify-self-start">{{ __('توزيع المصروف') }}</button>
</form>
@endcan
@endsection

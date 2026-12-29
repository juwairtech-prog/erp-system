@extends('layouts.app')
@section('title', __('تسليم البضاعة ').$doc->number)
@section('actions')<div class="flex flex-wrap gap-3 print:hidden"><button type="button" class="btn-quiet print:hidden" onclick="window.print()">{{ __('طباعة') }}</button>@if ($doc->lines->contains(fn ($l) => $l->invoiced_quantity < $l->quantity))@can('sales.invoice')<a class="btn" href="{{ route('sales-invoices.create', ['delivery' => $doc->id]) }}">{{ __('تسجيل الفاتورة') }}</a>@endcan @endif</div>@endsection
@section('content')
<dl class="mb-5 grid grid-cols-2 md:grid-cols-4 gap-x-6 gap-y-3">
    <div><dt class="text-sm text-muted">{{ __('العميل') }}</dt><dd class="font-semibold">@can('customers.view')<a class="link" href="{{ route('customers.show', $doc->customer) }}">{{ __($doc->customer->name) }}</a>@else{{ __($doc->customer->name) }}@endcan</dd></div>
    <div><dt class="text-sm text-muted">{{ __('المستودع') }}</dt><dd class="font-semibold">{{ $doc->branch->name }} - {{ __($doc->warehouse->name) }}</dd></div>
    <div><dt class="text-sm text-muted">{{ __('التاريخ') }}</dt><dd class="font-semibold"><bdi dir="ltr" class="num">{{ $doc->date->format('Y-m-d') }}</bdi></dd></div>
    <div><dt class="text-sm text-muted">{{ __('المستخدم') }}</dt><dd class="font-semibold">{{ $doc->user->name }}</dd></div>
    @if ($doc->order && auth()->user()->can('sales.view'))<div><dt class="text-sm text-muted">{{ __('طلب البيع') }}</dt><dd class="font-semibold"><a class="link num whitespace-nowrap" href="{{ route('sales-orders.show', $doc->order) }}"><bdi dir="ltr">{{ $doc->order->number }}</bdi></a></dd></div>@endif
    @if ($doc->entry && auth()->user()->can('journal.view'))<div><dt class="text-sm text-muted">{{ __('القيد') }}</dt><dd class="font-semibold"><a class="link num whitespace-nowrap" href="{{ route('journal.show', $doc->entry) }}"><bdi dir="ltr">{{ $doc->entry->number }}</bdi></a></dd></div>@endif
    @if ($doc->notes)<div class="col-span-2"><dt class="text-sm text-muted">{{ __('ملاحظات') }}</dt><dd>{{ $doc->notes }}</dd></div>@endif
</dl>
<div class="card overflow-x-auto"><table class="table"><thead><tr><th>{{ __('الرمز') }}</th><th>{{ __('الصنف') }}</th><th>{{ __('الكمية') }}</th><th>{{ __('المفوتر') }}</th>@can('inventory.cost')<th class="print:hidden">{{ __('التكلفة') }}</th>@endcan</tr></thead><tbody>
@foreach ($doc->lines as $l)<tr><td><bdi>{{ $l->item->code }}</bdi></td><td>{{ $l->item->name }}</td><td class="whitespace-nowrap"><span class="num">@qty($l->quantity)</span> {{ __($l->item->unit->name) }}</td><td class="num">@qty($l->invoiced_quantity)</td>@can('inventory.cost')<td class="num print:hidden">@money($l->value)</td>@endcan</tr>@endforeach
</tbody>@can('inventory.cost')<tfoot class="print:hidden"><tr class="font-bold bg-canvas"><td colspan="4">{{ __('الإجمالي') }}</td><td class="num whitespace-nowrap">@money($doc->value) {{ $doc->branch->currency_code }}</td></tr></tfoot>@endcan</table></div>
<p class="hidden print:flex mt-16 justify-between"><span>{{ __('المستلم: ....................') }}</span><span>{{ __('أمين المستودع: ....................') }}</span></p>
@endsection

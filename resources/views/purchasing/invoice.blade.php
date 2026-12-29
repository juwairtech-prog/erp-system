@extends('layouts.app')
@section('title', __('فاتورة الشراء ').$doc->number)
@section('actions')<div class="flex flex-wrap gap-3 print:hidden"><button type="button" class="btn-quiet print:hidden" onclick="window.print()">{{ __('طباعة') }}</button>
    @can('purchases.return')@if ($doc->lines->contains(fn ($l) => $l->returned_quantity < $l->quantity))<a class="btn-quiet" href="{{ route('purchase-returns.create', ['invoice' => $doc->id]) }}">{{ __('تسجيل مرتجع') }}</a>@endif @endcan
    @can('payments.manage')@if ($doc->due() > 0)<a class="btn" href="{{ route('payments.create', ['invoice' => $doc->id]) }}">{{ __('سداد') }}</a>@endif @endcan
</div>@endsection
@section('content')
<dl class="mb-5 grid grid-cols-2 md:grid-cols-4 gap-x-6 gap-y-3">
    <div><dt class="text-sm text-muted">{{ __('المورد') }}</dt><dd class="font-semibold">@can('suppliers.view')<a class="link" href="{{ route('suppliers.show', $doc->supplier) }}">{{ $doc->supplier->name }}</a>@else{{ $doc->supplier->name }}@endcan</dd></div>
    <div><dt class="text-sm text-muted">{{ __('رقم فاتورة المورد') }}</dt><dd class="font-semibold"><bdi>{{ $doc->supplier_number }}</bdi></dd></div>
    <div><dt class="text-sm text-muted">{{ __('الفرع') }}</dt><dd class="font-semibold">{{ $doc->branch->name }}</dd></div>
    <div><dt class="text-sm text-muted">{{ __('المتبقي') }}</dt><dd class="font-semibold"><bdi dir="ltr" class="num">@money($doc->due()) {{ $doc->currency_code }}</bdi></dd></div>
    <div><dt class="text-sm text-muted">{{ __('التاريخ') }}</dt><dd class="font-semibold"><bdi dir="ltr" class="num">{{ $doc->date->format('Y-m-d') }}</bdi></dd></div>
    <div><dt class="text-sm text-muted">{{ __('تاريخ الاستحقاق') }}</dt><dd class="font-semibold"><bdi dir="ltr" class="num">{{ $doc->due_date->format('Y-m-d') }}</bdi></dd></div>
    <div><dt class="text-sm text-muted">{{ __('الاستلامات') }}</dt><dd class="font-semibold">@foreach ($doc->lines->pluck('receiptLine.receipt')->unique('id') as $r)<a class="link num whitespace-nowrap" href="{{ route('receipts.show', $r) }}"><bdi dir="ltr">{{ $r->number }}</bdi></a> @endforeach</dd></div>
    @if ($doc->currency_code !== $doc->branch->currency_code)<div><dt class="text-sm text-muted">{{ __('سعر الصرف') }}</dt><dd class="font-semibold"><span class="num">{{ (float) $doc->exchange_rate }}</span></dd></div>@endif
    @if ($doc->entry && auth()->user()->can('journal.view'))<div><dt class="text-sm text-muted">{{ __('القيد') }}</dt><dd class="font-semibold"><a class="link num whitespace-nowrap" href="{{ route('journal.show', $doc->entry) }}"><bdi dir="ltr">{{ $doc->entry->number }}</bdi></a></dd></div>@endif
    @if ($doc->notes)<div class="col-span-2"><dt class="text-sm text-muted">{{ __('ملاحظات') }}</dt><dd>{{ $doc->notes }}</dd></div>@endif
</dl>
<div class="card overflow-x-auto"><table class="table"><thead><tr><th>{{ __('الرمز') }}</th><th>{{ __('الصنف') }}</th><th>{{ __('الكمية') }}</th><th>{{ __('المرتجع') }}</th><th>{{ __('سعر الوحدة') }}</th><th>{{ __('خصم %') }}</th><th>{{ __('ضريبة %') }}</th><th>{{ __('الصافي بعد الخصم') }}</th></tr></thead><tbody>
@foreach ($doc->lines as $l)<tr><td><bdi>{{ $l->item->code }}</bdi></td><td>{{ $l->item->name }}</td><td class="whitespace-nowrap"><span class="num">@qty($l->quantity)</span> {{ __($l->item->unit->name) }}</td><td class="num">{{ (float) $l->returned_quantity ?: '' }}</td><td class="num">{{ (float) $l->unit_price }}</td><td class="num">{{ (float) $l->discount_percent ?: '' }}</td><td class="num">{{ (float) $l->tax_rate }}</td><td class="num">@money($l->net)</td></tr>@endforeach
</tbody><tfoot>@if ($doc->discount > 0)<tr class="bg-canvas"><td colspan="7">{{ __('الإجمالي قبل الخصم') }}</td><td class="num whitespace-nowrap"><bdi dir="ltr">@money($doc->subtotal)</bdi></td></tr><tr class="bg-canvas"><td colspan="7">{{ __('الخصم') }}</td><td class="num whitespace-nowrap"><bdi dir="ltr">-@money($doc->discount)</bdi></td></tr>@endif<tr class="bg-canvas"><td colspan="7">{{ __('الصافي قبل الضريبة') }}</td><td class="num whitespace-nowrap"><bdi dir="ltr">@money($doc->subtotal - $doc->discount)</bdi></td></tr><tr class="bg-canvas"><td colspan="7">{{ __('الضريبة') }}</td><td class="num whitespace-nowrap"><bdi dir="ltr">@money($doc->tax)</bdi></td></tr><tr class="bg-canvas font-bold"><td colspan="7">{{ __('الإجمالي') }}</td><td class="num whitespace-nowrap"><bdi dir="ltr">@money($doc->total) {{ $doc->currency_code }}</bdi></td></tr></tfoot></table></div>

@if ($doc->allocations->isNotEmpty() || $doc->returns->isNotEmpty())
<section class="card overflow-x-auto mt-6"><h2 class="px-4 pt-4 pb-2">{{ __('السداد والمرتجعات') }}</h2><table class="table"><tbody>
@foreach ($doc->returns as $r)<tr><td>{{ __('مرتجع') }}</td><td><a class="link num whitespace-nowrap" href="{{ route('purchase-returns.show', $r) }}"><bdi dir="ltr">{{ $r->number }}</bdi></a></td><td><bdi dir="ltr" class="num">{{ $r->date->format('Y-m-d') }}</bdi></td><td class="num">@money($r->total)</td></tr>@endforeach
@foreach ($doc->allocations as $a)<tr><td>{{ $a->payment->status === 'cancelled' ? __('سند صرف ملغى') : __('سند صرف') }}</td><td>@can('payments.manage')<a class="link num whitespace-nowrap" href="{{ route('payments.show', $a->payment) }}"><bdi dir="ltr">{{ $a->payment->number }}</bdi></a>@else<bdi dir="ltr">{{ $a->payment->number }}</bdi>@endcan</td><td><bdi dir="ltr" class="num">{{ $a->payment->date->format('Y-m-d') }}</bdi></td><td class="num">@money($a->amount)</td></tr>@endforeach
</tbody></table></section>
@endif
@endsection

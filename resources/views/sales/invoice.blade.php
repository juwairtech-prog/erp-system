@extends('layouts.app')
@section('title', __('فاتورة البيع ').$doc->number)
@section('actions')<div class="flex flex-wrap gap-3 print:hidden"><button type="button" class="btn-quiet print:hidden" onclick="window.print()">{{ __('طباعة') }}</button>
    @can('sales.return')@if ($doc->lines->contains(fn ($l) => $l->returned_quantity < $l->quantity))<a class="btn-quiet" href="{{ route('sales-returns.create', ['invoice' => $doc->id]) }}">{{ __('تسجيل مرتجع') }}</a>@endif @endcan
    @can('collections.manage')@if ($doc->due() > 0)<a class="btn" href="{{ route('collections.create', ['invoice' => $doc->id]) }}">{{ __('قبض') }}</a>@endif @endcan
</div>@endsection
@section('content')
<div class="hidden print:flex justify-between mb-6"><div><p class="font-bold text-lg">{{ $doc->tax > 0 ? __('فاتورة ضريبية') : __('فاتورة') }}</p><p>{{ $doc->branch->name }}</p><p>{{ $doc->branch->address }}</p></div><div>@if ($doc->branch->phone)<p>{{ __('الهاتف') }}: <bdi dir="ltr">{{ $doc->branch->phone }}</bdi></p>@endif @if ($doc->branch->tax_number)<p>{{ __('الرقم الضريبي') }}: <bdi class="num">{{ $doc->branch->tax_number }}</bdi></p>@endif</div></div>
<dl class="mb-5 grid grid-cols-2 md:grid-cols-4 gap-x-6 gap-y-3">
    <div><dt class="text-sm text-muted">{{ __('العميل') }}</dt><dd class="font-semibold">@can('customers.view')<a class="link" href="{{ route('customers.show', $doc->customer) }}">{{ __($doc->customer->name) }}</a>@else{{ __($doc->customer->name) }}@endcan</dd></div>
    @if ($doc->customer->tax_number)<div><dt class="text-sm text-muted">{{ __('الرقم الضريبي للعميل') }}</dt><dd class="font-semibold num">{{ $doc->customer->tax_number }}</dd></div>@endif
    <div><dt class="text-sm text-muted">{{ __('الفرع') }}</dt><dd class="font-semibold">{{ $doc->branch->name }}</dd></div>
    <div><dt class="text-sm text-muted">{{ __('المتبقي') }}</dt><dd class="font-semibold"><bdi dir="ltr" class="num">@money($doc->due()) {{ $doc->currency_code }}</bdi></dd></div>
    <div><dt class="text-sm text-muted">{{ __('التاريخ') }}</dt><dd class="font-semibold"><bdi dir="ltr" class="num">{{ $doc->date->format('Y-m-d') }}</bdi></dd></div>
    <div><dt class="text-sm text-muted">{{ __('تاريخ الاستحقاق') }}</dt><dd class="font-semibold"><bdi dir="ltr" class="num">{{ $doc->due_date->format('Y-m-d') }}</bdi></dd></div>
    <div><dt class="text-sm text-muted">{{ __('التسليمات') }}</dt><dd class="font-semibold">@foreach ($doc->lines->pluck('deliveryLine.delivery')->unique('id') as $r)<a class="link num whitespace-nowrap" href="{{ route('deliveries.show', $r) }}"><bdi dir="ltr">{{ $r->number }}</bdi></a> @endforeach</dd></div>
    @if ($doc->currency_code !== $doc->branch->currency_code)<div><dt class="text-sm text-muted">{{ __('سعر الصرف') }}</dt><dd class="font-semibold"><span class="num">{{ (float) $doc->exchange_rate }}</span></dd></div>@endif
    @if ($doc->entry && auth()->user()->can('journal.view'))<div><dt class="text-sm text-muted">{{ __('القيد') }}</dt><dd class="font-semibold"><a class="link num whitespace-nowrap" href="{{ route('journal.show', $doc->entry) }}"><bdi dir="ltr">{{ $doc->entry->number }}</bdi></a></dd></div>@endif
    @if ($doc->notes)<div class="col-span-2"><dt class="text-sm text-muted">{{ __('ملاحظات') }}</dt><dd>{{ $doc->notes }}</dd></div>@endif
</dl>
<div class="card overflow-x-auto"><table class="table"><thead><tr><th>{{ __('الرمز') }}</th><th>{{ __('الصنف') }}</th><th>{{ __('الكمية') }}</th><th>{{ __('المرتجع') }}</th><th>{{ __('سعر الوحدة') }}</th><th>{{ __('خصم %') }}</th><th>{{ __('ضريبة %') }}</th><th>{{ __('الصافي بعد الخصم') }}</th></tr></thead><tbody>
@foreach ($doc->lines as $l)<tr><td><bdi>{{ $l->item->code }}</bdi></td><td>{{ $l->item->name }}</td><td class="whitespace-nowrap"><span class="num">@qty($l->quantity)</span> {{ __($l->item->unit->name) }}</td><td class="num">{{ (float) $l->returned_quantity ?: '' }}</td><td class="num">{{ (float) $l->unit_price }}</td><td class="num">{{ (float) $l->discount_percent ?: '' }}</td><td class="num">{{ (float) $l->tax_rate }}</td><td class="num">@money($l->net)</td></tr>@endforeach
</tbody><tfoot>@if ($doc->discount > 0)<tr class="bg-canvas"><td colspan="7">{{ __('الإجمالي قبل الخصم') }}</td><td class="num whitespace-nowrap"><bdi dir="ltr">@money($doc->subtotal)</bdi></td></tr><tr class="bg-canvas"><td colspan="7">{{ __('الخصم') }}</td><td class="num whitespace-nowrap"><bdi dir="ltr">-@money($doc->discount)</bdi></td></tr>@endif<tr class="bg-canvas"><td colspan="7">{{ __('الصافي قبل الضريبة') }}</td><td class="num whitespace-nowrap"><bdi dir="ltr">@money($doc->subtotal - $doc->discount)</bdi></td></tr><tr class="bg-canvas"><td colspan="7">{{ __('الضريبة') }}</td><td class="num whitespace-nowrap"><bdi dir="ltr">@money($doc->tax)</bdi></td></tr><tr class="bg-canvas font-bold"><td colspan="7">{{ __('الإجمالي') }}</td><td class="num whitespace-nowrap"><bdi dir="ltr">@money($doc->total) {{ $doc->currency_code }}</bdi></td></tr></tfoot></table></div>

@can('sales.profit')<p class="mt-4 print:hidden">{{ __('ربح الفاتورة بعد المرتجع:') }} <strong class="num"><bdi dir="ltr">@money($profit) {{ $doc->branch->currency_code }}</bdi></strong></p>@endcan
@if ($doc->allocations->isNotEmpty() || $doc->returns->isNotEmpty())
<section class="card overflow-x-auto mt-6"><h2 class="px-4 pt-4 pb-2">{{ __('السداد والمرتجعات') }}</h2><table class="table"><tbody>
@foreach ($doc->returns as $r)<tr><td>{{ __('مرتجع') }}</td><td><a class="link num whitespace-nowrap" href="{{ route('sales-returns.show', $r) }}"><bdi dir="ltr">{{ $r->number }}</bdi></a></td><td><bdi dir="ltr" class="num">{{ $r->date->format('Y-m-d') }}</bdi></td><td class="num">@money($r->total)</td></tr>@endforeach
@foreach ($doc->allocations as $a)<tr><td>{{ $a->receipt->status === 'cancelled' ? __('سند قبض ملغى') : __('سند قبض') }}</td><td>@can('collections.manage')<a class="link num whitespace-nowrap" href="{{ route('collections.show', $a->receipt) }}"><bdi dir="ltr">{{ $a->receipt->number }}</bdi></a>@else<bdi dir="ltr">{{ $a->receipt->number }}</bdi>@endcan</td><td><bdi dir="ltr" class="num">{{ $a->receipt->date->format('Y-m-d') }}</bdi></td><td class="num">@money($a->amount)</td></tr>@endforeach
</tbody></table></section>
@endif
@endsection

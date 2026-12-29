@extends('layouts.app')
@section('title', ($doc->status === 'quote' ? __('عرض سعر ') : __('طلب البيع ')).$doc->number)
@section('actions')<div class="flex flex-wrap gap-3 print:hidden"><button type="button" class="btn-quiet print:hidden" onclick="window.print()">{{ __('طباعة') }}</button>
    @if ($doc->status === 'quote')@can('sales.order')<a class="btn-quiet" href="{{ route('sales-orders.edit', $doc) }}">{{ __('تعديل') }}</a>@endcan @endif
    @if (in_array($doc->status, ['quote', 'approved'], true))@can('sales.approve')<form method="post" action="{{ route('sales-orders.status', $doc) }}" class="flex gap-3">@csrf
        <button class="btn-danger" name="status" value="closed" onclick="return confirm({{ Js::from(__('إغلاق الطلب؟ لن تُسلَّم عليه بضاعة أخرى.')) }})">{{ __('إغلاق') }}</button>@if ($doc->status === 'quote')<button class="btn" name="status" value="approved">{{ __('اعتماد كطلب') }}</button>@endif</form>@endcan @endif
    @if ($doc->status === 'approved')@can('sales.deliver')<a class="btn" href="{{ route('deliveries.create', ['order' => $doc->id]) }}">{{ __('تسليم بضاعة') }}</a>@endcan @endif
</div>@endsection
@section('content')
<dl class="mb-5 grid grid-cols-2 md:grid-cols-4 gap-x-6 gap-y-3">
    <div><dt class="text-sm text-muted">{{ __('العميل') }}</dt><dd class="font-semibold">@can('customers.view')<a class="link" href="{{ route('customers.show', $doc->customer) }}">{{ __($doc->customer->name) }}</a>@else{{ __($doc->customer->name) }}@endcan</dd></div>
    <div><dt class="text-sm text-muted">{{ __('الفرع') }}</dt><dd class="font-semibold">{{ $doc->branch->name }}</dd></div>
    <div><dt class="text-sm text-muted">{{ __('التاريخ') }}</dt><dd class="font-semibold"><bdi dir="ltr" class="num">{{ $doc->date->format('Y-m-d') }}</bdi></dd></div>
    <div><dt class="text-sm text-muted">{{ __('الحالة') }}</dt><dd class="font-semibold">{{ __(App\Modules\Sales\Models\SalesOrder::STATUSES[$doc->status]) }}</dd></div>
    @if ($doc->valid_until)<div><dt class="text-sm text-muted">{{ __('صالح حتى') }}</dt><dd class="font-semibold"><bdi dir="ltr" class="num">{{ $doc->valid_until->format('Y-m-d') }}</bdi></dd></div>@endif
    @if ($doc->deliveries->isNotEmpty())<div><dt class="text-sm text-muted">{{ __('التسليمات') }}</dt><dd class="font-semibold">@foreach ($doc->deliveries as $r)<a class="link num whitespace-nowrap" href="{{ route('deliveries.show', $r) }}"><bdi dir="ltr">{{ $r->number }}</bdi></a> @endforeach</dd></div>@endif
    @if ($doc->notes)<div class="col-span-2"><dt class="text-sm text-muted">{{ __('ملاحظات') }}</dt><dd>{{ $doc->notes }}</dd></div>@endif
</dl>
<div class="card overflow-x-auto"><table class="table"><thead><tr><th>{{ __('الرمز') }}</th><th>{{ __('الصنف') }}</th><th>{{ __('الكمية') }}</th><th>{{ __('المسلّم') }}</th><th>{{ __('سعر الوحدة') }}</th><th>{{ __('خصم %') }}</th><th>{{ __('الصافي') }}</th></tr></thead><tbody>
@foreach ($doc->lines as $l)<tr><td><bdi>{{ $l->item->code }}</bdi></td><td>{{ $l->item->name }}</td><td class="whitespace-nowrap"><span class="num">@qty($l->quantity)</span> {{ __($l->item->unit->name) }}</td><td class="num {{ $l->delivered_quantity < $l->quantity ? 'text-amber-800' : 'text-teal-800' }}">@qty($l->delivered_quantity)</td><td class="num">{{ (float) $l->unit_price }}</td><td class="num">{{ (float) $l->discount_percent ?: '' }}</td><td class="num">@money($l->quantity * $l->unit_price * (1 - $l->discount_percent / 100))</td></tr>@endforeach
</tbody><tfoot><tr class="font-bold bg-canvas"><td colspan="6">{{ __('الإجمالي قبل الضريبة') }}</td><td class="num whitespace-nowrap">@money($doc->total) {{ $doc->currency_code }}</td></tr></tfoot></table></div>
@endsection

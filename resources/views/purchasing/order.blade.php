@extends('layouts.app')
@section('title', __('أمر الشراء ').$doc->number)
@section('actions')<div class="flex flex-wrap gap-3 print:hidden"><button type="button" class="btn-quiet print:hidden" onclick="window.print()">{{ __('طباعة') }}</button>
    @if ($doc->status === 'draft')@can('purchases.order')<a class="btn-quiet" href="{{ route('purchase-orders.edit', $doc) }}">{{ __('تعديل') }}</a>@endcan @endif
    @if (in_array($doc->status, ['draft', 'approved'], true))@can('purchases.approve')<form method="post" action="{{ route('purchase-orders.status', $doc) }}" class="flex gap-3">@csrf
        <button class="btn-danger" name="status" value="closed" onclick="return confirm({{ Js::from(__('إغلاق أمر الشراء؟ لن تُستلم عليه بضاعة أخرى.')) }})">{{ __('إغلاق') }}</button>@if ($doc->status === 'draft')<button class="btn" name="status" value="approved">{{ __('اعتماد') }}</button>@endif</form>@endcan @endif
    @if ($doc->status === 'approved')@can('purchases.receive')<a class="btn" href="{{ route('receipts.create', ['order' => $doc->id]) }}">{{ __('استلام بضاعة') }}</a>@endcan @endif
</div>@endsection
@section('content')
<dl class="mb-5 grid grid-cols-2 md:grid-cols-4 gap-x-6 gap-y-3">
    <div><dt class="text-sm text-muted">{{ __('المورد') }}</dt><dd class="font-semibold">@can('suppliers.view')<a class="link" href="{{ route('suppliers.show', $doc->supplier) }}">{{ $doc->supplier->name }}</a>@else{{ $doc->supplier->name }}@endcan</dd></div>
    <div><dt class="text-sm text-muted">{{ __('الفرع') }}</dt><dd class="font-semibold">{{ $doc->branch->name }}</dd></div>
    <div><dt class="text-sm text-muted">{{ __('التاريخ') }}</dt><dd class="font-semibold"><bdi dir="ltr" class="num">{{ $doc->date->format('Y-m-d') }}</bdi></dd></div>
    <div><dt class="text-sm text-muted">{{ __('الحالة') }}</dt><dd class="font-semibold">{{ __(App\Modules\Purchasing\Models\PurchaseOrder::STATUSES[$doc->status]) }}</dd></div>
    @if ($doc->expected_date)<div><dt class="text-sm text-muted">{{ __('التاريخ المتوقع للوصول') }}</dt><dd class="font-semibold"><bdi dir="ltr" class="num">{{ $doc->expected_date->format('Y-m-d') }}</bdi></dd></div>@endif
    @if ($doc->receipts->isNotEmpty())<div><dt class="text-sm text-muted">{{ __('الاستلامات') }}</dt><dd class="font-semibold">@foreach ($doc->receipts as $r)<a class="link num whitespace-nowrap" href="{{ route('receipts.show', $r) }}"><bdi dir="ltr">{{ $r->number }}</bdi></a> @endforeach</dd></div>@endif
    @if ($doc->notes)<div class="col-span-2"><dt class="text-sm text-muted">{{ __('ملاحظات') }}</dt><dd>{{ $doc->notes }}</dd></div>@endif
</dl>
<div class="card overflow-x-auto"><table class="table"><thead><tr><th>{{ __('الرمز') }}</th><th>{{ __('الصنف') }}</th><th>{{ __('الكمية') }}</th><th>{{ __('المستلم') }}</th><th>{{ __('سعر الوحدة') }}</th><th>{{ __('خصم %') }}</th><th>{{ __('الصافي') }}</th></tr></thead><tbody>
@foreach ($doc->lines as $l)<tr><td><bdi>{{ $l->item->code }}</bdi></td><td>{{ $l->item->name }}</td><td class="whitespace-nowrap"><span class="num">@qty($l->quantity)</span> {{ __($l->item->unit->name) }}</td><td class="num {{ $l->received_quantity < $l->quantity ? 'text-amber-800' : 'text-teal-800' }}">@qty($l->received_quantity)</td><td class="num">{{ (float) $l->unit_price }}</td><td class="num">{{ (float) $l->discount_percent ?: '' }}</td><td class="num">@money($l->quantity * $l->unit_price * (1 - $l->discount_percent / 100))</td></tr>@endforeach
</tbody><tfoot><tr class="font-bold bg-canvas"><td colspan="6">{{ __('الإجمالي قبل الضريبة') }}</td><td class="num whitespace-nowrap">@money($doc->total) {{ $doc->currency_code }}</td></tr></tfoot></table></div>
@endsection

@extends('layouts.app')
@section('title', __('مرتجع البيع ').$doc->number)
@section('actions')<button type="button" class="btn-quiet print:hidden" onclick="window.print()">{{ __('طباعة') }}</button>@endsection
@section('content')
<dl class="mb-5 grid grid-cols-2 md:grid-cols-4 gap-x-6 gap-y-3">
    <div><dt class="text-sm text-muted">{{ __('العميل') }}</dt><dd class="font-semibold">@can('customers.view')<a class="link" href="{{ route('customers.show', $doc->customer) }}">{{ __($doc->customer->name) }}</a>@else{{ __($doc->customer->name) }}@endcan</dd></div>
    <div><dt class="text-sm text-muted">{{ __('الفاتورة') }}</dt><dd class="font-semibold"><a class="link num whitespace-nowrap" href="{{ route('sales-invoices.show', $doc->invoice) }}"><bdi dir="ltr">{{ $doc->invoice->number }}</bdi></a></dd></div>
    <div><dt class="text-sm text-muted">{{ __('الفرع') }}</dt><dd class="font-semibold">{{ $doc->branch->name }}</dd></div>
    <div><dt class="text-sm text-muted">{{ __('التاريخ') }}</dt><dd class="font-semibold"><bdi dir="ltr" class="num">{{ $doc->date->format('Y-m-d') }}</bdi></dd></div>
    @if ($doc->entry && auth()->user()->can('journal.view'))<div><dt class="text-sm text-muted">{{ __('القيد') }}</dt><dd class="font-semibold"><a class="link num whitespace-nowrap" href="{{ route('journal.show', $doc->entry) }}"><bdi dir="ltr">{{ $doc->entry->number }}</bdi></a></dd></div>@endif
    @if ($doc->notes)<div class="col-span-2"><dt class="text-sm text-muted">{{ __('ملاحظات') }}</dt><dd>{{ $doc->notes }}</dd></div>@endif
</dl>
<div class="card overflow-x-auto"><table class="table"><thead><tr><th>{{ __('الرمز') }}</th><th>{{ __('الصنف') }}</th><th>{{ __('الكمية') }}</th><th>{{ __('الصافي') }}</th><th>{{ __('الضريبة') }}</th></tr></thead><tbody>
@foreach ($doc->lines as $l)<tr><td><bdi>{{ $l->item->code }}</bdi></td><td>{{ $l->item->name }}</td><td class="whitespace-nowrap"><span class="num">@qty($l->quantity)</span> {{ __($l->item->unit->name) }}</td><td class="num">@money($l->net)</td><td class="num">@money($l->tax)</td></tr>@endforeach
</tbody><tfoot><tr class="bg-canvas font-bold"><td colspan="4">{{ __('الإجمالي') }}</td><td class="num whitespace-nowrap"><bdi dir="ltr">@money($doc->total) {{ $doc->currency_code }}</bdi></td></tr></tfoot></table></div>
@endsection

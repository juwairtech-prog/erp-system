@extends('layouts.app')
@section('title', $doc->type === 'in' ? __('إدخال مخزون ').$doc->number : __('إخراج مخزون ').$doc->number)
@section('actions')<button type="button" class="btn-quiet print:hidden" onclick="window.print()">{{ __('طباعة') }}</button>@endsection
@section('content')
<dl class="mb-5 grid grid-cols-2 md:grid-cols-4 gap-x-6 gap-y-3">
    <div><dt class="text-sm text-muted">{{ __('التاريخ') }}</dt><dd class="font-semibold"><bdi dir="ltr" class="num">{{ $doc->date->format('Y-m-d') }}</bdi></dd></div>
    <div><dt class="text-sm text-muted">{{ __('المستودع') }}</dt><dd class="font-semibold">{{ $doc->branch->name }} - {{ __($doc->warehouse->name) }}</dd></div>
    <div><dt class="text-sm text-muted">{{ __('الحساب المقابل') }}</dt><dd class="font-semibold">{{ __($doc->account->name) }}</dd></div>
    <div><dt class="text-sm text-muted">{{ __('المستخدم') }}</dt><dd class="font-semibold">{{ $doc->user->name }}</dd></div>
    @if ($doc->entry && auth()->user()->can('journal.view'))<div><dt class="text-sm text-muted">{{ __('القيد') }}</dt><dd><a class="link num" href="{{ route('journal.show', $doc->entry) }}"><bdi dir="ltr">{{ $doc->entry->number }}</bdi></a></dd></div>@endif
    @if ($doc->notes)<div class="col-span-2"><dt class="text-sm text-muted">{{ __('ملاحظات') }}</dt><dd>{{ $doc->notes }}</dd></div>@endif
</dl>
<div class="card overflow-x-auto"><table class="table"><thead><tr><th>{{ __('الرمز') }}</th><th>{{ __('الصنف') }}</th><th>{{ __('الكمية') }}</th>@can('inventory.cost')<th>{{ __('القيمة') }}</th>@endcan</tr></thead><tbody>
@foreach ($doc->lines as $l)<tr><td><bdi>{{ $l->item->code }}</bdi></td><td>{{ $l->item->name }}</td><td><span class="num">@qty($l->quantity)</span> {{ __($l->item->unit->name) }}</td>@can('inventory.cost')<td class="num">@money($l->value)</td>@endcan</tr>@endforeach
</tbody>@can('inventory.cost')<tfoot><tr class="font-bold bg-canvas"><td colspan="3">{{ __('الإجمالي') }}</td><td class="num whitespace-nowrap">@money($doc->total) {{ $doc->branch->currency_code }}</td></tr></tfoot>@endcan</table></div>
@endsection

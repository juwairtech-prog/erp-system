@extends('layouts.app')
@section('title', __('تحويل ').$doc->number)
@section('actions')<button type="button" class="btn-quiet print:hidden" onclick="window.print()">{{ __('طباعة') }}</button>@endsection
@section('content')
<dl class="mb-5 grid grid-cols-2 md:grid-cols-4 gap-x-6 gap-y-3">
    <div><dt class="text-sm text-muted">{{ __('من مستودع') }}</dt><dd class="font-semibold">{{ $doc->fromBranch->name }} - {{ __($doc->fromWarehouse->name) }}</dd></div>
    <div><dt class="text-sm text-muted">{{ __('إلى مستودع') }}</dt><dd class="font-semibold">{{ $doc->toBranch->name }} - {{ __($doc->toWarehouse->name) }}</dd></div>
    <div><dt class="text-sm text-muted">{{ __('تاريخ الإرسال') }}</dt><dd class="font-semibold"><bdi dir="ltr" class="num">{{ $doc->date->format('Y-m-d') }}</bdi> <span class="font-normal">({{ $doc->user->name }})</span></dd></div>
    <div><dt class="text-sm text-muted">{{ __('الحالة') }}</dt><dd class="font-semibold">{{ __(App\Modules\Inventory\Models\StockTransfer::STATUSES[$doc->status]) }} @if ($doc->closed_date)<bdi dir="ltr" class="num">{{ $doc->closed_date->format('Y-m-d') }}</bdi> <span class="font-normal">({{ $doc->closer->name }})</span>@endif</dd></div>
    @if ($doc->notes)<div class="col-span-2"><dt class="text-sm text-muted">{{ __('ملاحظات') }}</dt><dd>{{ $doc->notes }}</dd></div>@endif
</dl>
<div class="card overflow-x-auto"><table class="table"><thead><tr><th>{{ __('الرمز') }}</th><th>{{ __('الصنف') }}</th><th>{{ __('الكمية') }}</th>@can('inventory.cost')<th>{{ __('القيمة') }}</th>@endcan</tr></thead><tbody>
@foreach ($doc->lines as $l)<tr><td><bdi>{{ $l->item->code }}</bdi></td><td>{{ $l->item->name }}</td><td><span class="num">@qty($l->quantity)</span> {{ __($l->item->unit->name) }}</td>@can('inventory.cost')<td class="num">@money($l->value)</td>@endcan</tr>@endforeach
</tbody>@can('inventory.cost')<tfoot><tr class="font-bold bg-canvas"><td colspan="3">{{ __('الإجمالي') }}</td><td class="num whitespace-nowrap">@money($doc->total) {{ $doc->fromBranch->currency_code }}</td></tr></tfoot>@endcan</table></div>
@if ($doc->status === 'sent' && ($canReceive || $canCancel))
<form method="post" class="mt-6 flex flex-wrap items-end gap-3 print:hidden">
    @csrf<div><label class="mb-1.5 block font-semibold" for="date">{{ __('تاريخ الاستلام أو الإلغاء') }}</label><input class="field" type="date" id="date" name="date" required value="{{ now()->format('Y-m-d') }}"></div>
    @if ($canReceive)<button class="btn" formaction="{{ route('transfers.receive', $doc) }}">{{ __('استلام البضاعة') }}</button>@endif
    @if ($canCancel)<button class="btn-danger" formaction="{{ route('transfers.cancel', $doc) }}" onclick="return confirm({{ Js::from(__('إلغاء التحويل وإعادة الكميات؟')) }})">{{ __('إلغاء التحويل') }}</button>@endif
</form>
<p class="mt-3 text-sm text-muted print:hidden">{{ __('إن وصلت الكمية ناقصة، استلم التحويل ثم سجّل النقص بمستند إخراج مخزون.') }}</p>
@endif
@endsection

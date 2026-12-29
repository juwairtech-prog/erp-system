@extends('layouts.app')
@section('title', __('تحويلات المخزون'))
@section('actions')<a class="btn" href="{{ route('transfers.create') }}">{{ __('تحويل جديد') }}</a>@endsection
@section('content')
<form class="mb-5 flex flex-wrap items-end gap-4"><div><label class="mb-1.5 block font-semibold" for="status">{{ __('الحالة') }}</label><select class="field" id="status" name="status"><option value="">{{ __('الكل') }}</option>@foreach (App\Modules\Inventory\Models\StockTransfer::STATUSES as $k => $v)<option value="{{ $k }}" @selected(request('status') === $k)>{{ __($v) }}</option>@endforeach</select></div><button class="btn-quiet">{{ __('عرض') }}</button></form>
<div class="card overflow-x-auto"><table class="table"><thead><tr><th>{{ __('الرقم') }}</th><th>{{ __('التاريخ') }}</th><th>{{ __('من مستودع') }}</th><th>{{ __('إلى مستودع') }}</th><th>{{ __('الحالة') }}</th></tr></thead><tbody>
@forelse ($docs as $d)
    <tr><td><a class="link num" href="{{ route('transfers.show', $d) }}"><bdi dir="ltr">{{ $d->number }}</bdi></a></td><td class="whitespace-nowrap"><bdi dir="ltr" class="num">{{ $d->date->format('Y-m-d') }}</bdi></td><td>{{ $d->fromBranch->name }} - {{ __($d->fromWarehouse->name) }}</td><td>{{ $d->toBranch->name }} - {{ __($d->toWarehouse->name) }}</td><td class="font-semibold {{ ['sent' => 'text-amber-800', 'received' => 'text-teal-800', 'cancelled' => 'text-red-700'][$d->status] }}">{{ __(App\Modules\Inventory\Models\StockTransfer::STATUSES[$d->status]) }}</td></tr>
@empty
    <tr><td colspan="5" class="text-muted">{{ __('لا توجد تحويلات.') }}</td></tr>
@endforelse
</tbody></table></div>
{{ $docs->links() }}
@endsection

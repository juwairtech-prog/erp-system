@extends('layouts.app')
@section('title', __('عروض الأسعار والطلبات'))
@section('actions')@can('sales.order')<a class="btn" href="{{ route('sales-orders.create') }}">{{ __('عرض سعر جديد') }}</a>@endcan @endsection
@section('content')
<form class="mb-5 flex flex-wrap items-end gap-4"><div><label class="mb-1.5 block font-semibold" for="status">{{ __('الحالة') }}</label><select class="field" id="status" name="status"><option value="">{{ __('الكل') }}</option>@foreach (App\Modules\Sales\Models\SalesOrder::STATUSES as $k => $v)<option value="{{ $k }}" @selected(request('status') === $k)>{{ __($v) }}</option>@endforeach</select></div><button class="btn-quiet">{{ __('عرض') }}</button></form>
<div class="card overflow-x-auto"><table class="table"><thead><tr><th>{{ __('الرقم') }}</th><th>{{ __('التاريخ') }}</th><th>{{ __('العميل') }}</th><th>{{ __('الفرع') }}</th><th>{{ __('الإجمالي') }}</th><th>{{ __('الحالة') }}</th></tr></thead><tbody>
@forelse ($docs as $d)
    <tr><td><a class="link num whitespace-nowrap" href="{{ route('sales-orders.show', $d) }}"><bdi dir="ltr">{{ $d->number }}</bdi></a></td><td class="whitespace-nowrap"><bdi dir="ltr" class="num">{{ $d->date->format('Y-m-d') }}</bdi></td><td>{{ __($d->customer->name) }}</td><td>{{ $d->branch->name }}</td><td class="num whitespace-nowrap">@money($d->total) {{ $d->currency_code }}</td><td class="font-semibold">{{ __(App\Modules\Sales\Models\SalesOrder::STATUSES[$d->status]) }}</td></tr>
@empty
    <tr><td colspan="6" class="text-muted">{{ __('لا توجد عروض أو طلبات.') }}</td></tr>
@endforelse
</tbody></table></div>
{{ $docs->links() }}
@endsection

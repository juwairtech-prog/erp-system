@extends('layouts.app')
@section('title', __('أوامر الشراء'))
@section('actions')@can('purchases.order')<a class="btn" href="{{ route('purchase-orders.create') }}">{{ __('أمر شراء جديد') }}</a>@endcan @endsection
@section('content')
<form class="mb-5 flex flex-wrap items-end gap-4"><div><label class="mb-1.5 block font-semibold" for="status">{{ __('الحالة') }}</label><select class="field" id="status" name="status"><option value="">{{ __('الكل') }}</option>@foreach (App\Modules\Purchasing\Models\PurchaseOrder::STATUSES as $k => $v)<option value="{{ $k }}" @selected(request('status') === $k)>{{ __($v) }}</option>@endforeach</select></div><button class="btn-quiet">{{ __('عرض') }}</button></form>
<div class="card overflow-x-auto"><table class="table"><thead><tr><th>{{ __('الرقم') }}</th><th>{{ __('التاريخ') }}</th><th>{{ __('المورد') }}</th><th>{{ __('الفرع') }}</th><th>{{ __('الإجمالي') }}</th><th>{{ __('الحالة') }}</th></tr></thead><tbody>
@forelse ($docs as $d)
    <tr><td><a class="link num whitespace-nowrap" href="{{ route('purchase-orders.show', $d) }}"><bdi dir="ltr">{{ $d->number }}</bdi></a></td><td class="whitespace-nowrap"><bdi dir="ltr" class="num">{{ $d->date->format('Y-m-d') }}</bdi></td><td>{{ $d->supplier->name }}</td><td>{{ $d->branch->name }}</td><td class="num whitespace-nowrap">@money($d->total) {{ $d->currency_code }}</td><td class="font-semibold">{{ __(App\Modules\Purchasing\Models\PurchaseOrder::STATUSES[$d->status]) }}</td></tr>
@empty
    <tr><td colspan="6" class="text-muted">{{ __('لا توجد أوامر شراء.') }}</td></tr>
@endforelse
</tbody></table></div>
{{ $docs->links() }}
@endsection

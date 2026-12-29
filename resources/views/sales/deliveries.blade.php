@extends('layouts.app')
@section('title', __('تسليم البضاعة'))
@section('content')
@if ($orders->isNotEmpty() && auth()->user()->can('sales.deliver'))
<section class="card p-4 mb-6"><h2 class="mb-2">{{ __('طلبات بانتظار التسليم') }}</h2><ul class="space-y-1">@foreach ($orders as $o)<li><a class="link" href="{{ route('deliveries.create', ['order' => $o->id]) }}"><bdi dir="ltr" class="num">{{ $o->number }}</bdi></a> {{ __($o->customer->name) }}</li>@endforeach</ul></section>
@endif
<form class="mb-5 flex items-end gap-4"><x-check name="pending" label="غير المفوترة فقط" :checked="request()->boolean('pending')" /><button class="btn-quiet">{{ __('عرض') }}</button></form>
<div class="card overflow-x-auto"><table class="table"><thead><tr><th>{{ __('الرقم') }}</th><th>{{ __('التاريخ') }}</th><th>{{ __('العميل') }}</th><th>{{ __('الفرع') }}</th><th>{{ __('المستودع') }}</th>@can('inventory.cost')<th>{{ __('التكلفة') }}</th>@endcan<th>{{ __('الفوترة') }}</th></tr></thead><tbody>
@forelse ($docs as $d)
    <tr><td><a class="link num whitespace-nowrap" href="{{ route('deliveries.show', $d) }}"><bdi dir="ltr">{{ $d->number }}</bdi></a></td><td class="whitespace-nowrap"><bdi dir="ltr" class="num">{{ $d->date->format('Y-m-d') }}</bdi></td><td>{{ __($d->customer->name) }}</td><td>{{ $d->branch->name }}</td><td>{{ __($d->warehouse->name) }}</td>@can('inventory.cost')<td class="num whitespace-nowrap">@money($d->value) {{ $d->branch->currency_code }}</td>@endcan<td class="font-semibold {{ $d->pending ? 'text-amber-800' : 'text-teal-800' }}">{{ $d->pending ? __('بانتظار الفاتورة') : __('مفوترة') }}</td></tr>
@empty
    <tr><td colspan="7" class="text-muted">{{ __('لا توجد تسليمات. أنشئ عرض سعر واعتمده، أو سجّل فاتورة بيع مباشرة.') }}</td></tr>
@endforelse
</tbody></table></div>
{{ $docs->links() }}
@endsection

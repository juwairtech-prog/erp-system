@extends('layouts.app')
@section('title', __('استلام البضاعة'))
@section('content')
@if ($orders->isNotEmpty() && auth()->user()->can('purchases.receive'))
<section class="card p-4 mb-6"><h2 class="mb-2">{{ __('أوامر شراء بانتظار الاستلام') }}</h2><ul class="space-y-1">@foreach ($orders as $o)<li><a class="link" href="{{ route('receipts.create', ['order' => $o->id]) }}"><bdi dir="ltr" class="num">{{ $o->number }}</bdi></a> {{ $o->supplier->name }}</li>@endforeach</ul></section>
@endif
<form class="mb-5 flex items-end gap-4"><x-check name="pending" label="غير المفوترة فقط" :checked="request()->boolean('pending')" /><button class="btn-quiet">{{ __('عرض') }}</button></form>
<div class="card overflow-x-auto"><table class="table"><thead><tr><th>{{ __('الرقم') }}</th><th>{{ __('التاريخ') }}</th><th>{{ __('المورد') }}</th><th>{{ __('الفرع') }}</th><th>{{ __('المستودع') }}</th>@can('purchases.view')<th>{{ __('القيمة') }}</th>@endcan<th>{{ __('الفوترة') }}</th></tr></thead><tbody>
@forelse ($docs as $d)
    <tr><td><a class="link num whitespace-nowrap" href="{{ route('receipts.show', $d) }}"><bdi dir="ltr">{{ $d->number }}</bdi></a></td><td class="whitespace-nowrap"><bdi dir="ltr" class="num">{{ $d->date->format('Y-m-d') }}</bdi></td><td>{{ $d->supplier->name }}</td><td>{{ $d->branch->name }}</td><td>{{ __($d->warehouse->name) }}</td>@can('purchases.view')<td class="num whitespace-nowrap">@money($d->value) {{ $d->branch->currency_code }}</td>@endcan<td class="font-semibold {{ $d->pending ? 'text-amber-800' : 'text-teal-800' }}">{{ $d->pending ? __('بانتظار الفاتورة') : __('مفوترة') }}</td></tr>
@empty
    <tr><td colspan="7" class="text-muted">{{ __('لا توجد استلامات. أنشئ أمر شراء واعتمده، أو سجّل فاتورة شراء مباشرة.') }}</td></tr>
@endforelse
</tbody></table></div>
{{ $docs->links() }}
@endsection

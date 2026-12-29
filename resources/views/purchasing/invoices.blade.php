@extends('layouts.app')
@section('title', __('فواتير الشراء'))
@section('actions')@can('purchases.invoice')<a class="btn" href="{{ route('purchase-invoices.create') }}">{{ __('فاتورة شراء جديدة') }}</a>@endcan @endsection
@section('content')
<form class="mb-5 flex flex-wrap items-end gap-4"><div class="grow max-w-md"><label class="mb-1.5 block font-semibold" for="q">{{ __('بحث') }}</label><input class="field" id="q" name="q" type="search" value="{{ request('q') }}" placeholder="{{ __('الرقم أو رقم المورد أو اسمه') }}"></div>
    <div><label class="mb-1.5 block font-semibold" for="show">{{ __('عرض') }}</label><select class="field" id="show" name="show"><option value="">{{ __('كل الفواتير') }}</option><option value="open" @selected(request('show') === 'open')>{{ __('غير المسددة') }}</option><option value="overdue" @selected(request('show') === 'overdue')>{{ __('المتأخرة') }}</option></select></div><button class="btn-quiet">{{ __('بحث') }}</button></form>
<div class="card overflow-x-auto"><table class="table"><thead><tr><th>{{ __('الرقم') }}</th><th>{{ __('رقم المورد') }}</th><th>{{ __('المورد') }}</th><th>{{ __('الفرع') }}</th><th>{{ __('التاريخ') }}</th><th>{{ __('الاستحقاق') }}</th><th>{{ __('الإجمالي') }}</th><th>{{ __('المتبقي') }}</th></tr></thead><tbody>
@forelse ($docs as $d)
    <tr><td><a class="link num whitespace-nowrap" href="{{ route('purchase-invoices.show', $d) }}"><bdi dir="ltr">{{ $d->number }}</bdi></a></td><td><bdi>{{ $d->supplier_number }}</bdi></td><td>{{ $d->supplier->name }}</td><td>{{ $d->branch->name }}</td><td class="whitespace-nowrap"><bdi dir="ltr" class="num">{{ $d->date->format('Y-m-d') }}</bdi></td><td class="whitespace-nowrap {{ $d->due() > 0 && $d->due_date->format('Y-m-d') < now()->format('Y-m-d') ? 'text-red-700 font-semibold' : '' }}"><bdi dir="ltr" class="num">{{ $d->due_date->format('Y-m-d') }}</bdi></td><td class="num whitespace-nowrap">@money($d->total) {{ $d->currency_code }}</td><td class="num font-semibold"><bdi dir="ltr">@money($d->due())</bdi></td></tr>
@empty
    <tr><td colspan="8" class="text-muted">{{ __('لا توجد فواتير مطابقة.') }}</td></tr>
@endforelse
</tbody></table></div>
{{ $docs->links() }}
@endsection

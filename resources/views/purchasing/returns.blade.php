@extends('layouts.app')
@section('title', __('مرتجعات الشراء'))
@section('content')
<p class="mb-5 text-muted">{{ __('يُسجَّل المرتجع من صفحة فاتورة الشراء نفسها.') }}</p>
<div class="card overflow-x-auto"><table class="table"><thead><tr><th>{{ __('الرقم') }}</th><th>{{ __('التاريخ') }}</th><th>{{ __('المورد') }}</th><th>{{ __('الفرع') }}</th><th>{{ __('الفاتورة') }}</th><th>{{ __('الإجمالي') }}</th></tr></thead><tbody>
@forelse ($docs as $d)
    <tr><td><a class="link num whitespace-nowrap" href="{{ route('purchase-returns.show', $d) }}"><bdi dir="ltr">{{ $d->number }}</bdi></a></td><td class="whitespace-nowrap"><bdi dir="ltr" class="num">{{ $d->date->format('Y-m-d') }}</bdi></td><td>{{ $d->supplier->name }}</td><td>{{ $d->branch->name }}</td><td><a class="link num whitespace-nowrap" href="{{ route('purchase-invoices.show', $d->invoice) }}"><bdi dir="ltr">{{ $d->invoice->number }}</bdi></a></td><td class="num whitespace-nowrap">@money($d->total) {{ $d->currency_code }}</td></tr>
@empty
    <tr><td colspan="6" class="text-muted">{{ __('لا توجد مرتجعات.') }}</td></tr>
@endforelse
</tbody></table></div>
{{ $docs->links() }}
@endsection

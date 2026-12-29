@extends('layouts.app')
@section('title', __('إدخال وإخراج المخزون'))
@section('actions')<div class="flex flex-wrap gap-3"><a class="btn" href="{{ route('adjustments.create', ['type' => 'in']) }}">{{ __('إدخال مخزون') }}</a><a class="btn-quiet" href="{{ route('adjustments.create', ['type' => 'out']) }}">{{ __('إخراج مخزون') }}</a></div>@endsection
@section('content')
<div class="card overflow-x-auto"><table class="table"><thead><tr><th>{{ __('الرقم') }}</th><th>{{ __('النوع') }}</th><th>{{ __('التاريخ') }}</th><th>{{ __('الفرع') }}</th><th>{{ __('المستودع') }}</th><th>{{ __('الحساب المقابل') }}</th>@can('inventory.cost')<th>{{ __('القيمة') }}</th>@endcan</tr></thead><tbody>
@forelse ($docs as $d)
    <tr><td><a class="link num" href="{{ route('adjustments.show', $d) }}"><bdi dir="ltr">{{ $d->number }}</bdi></a></td><td>{{ $d->type === 'in' ? __('إدخال') : __('إخراج') }}</td><td class="whitespace-nowrap"><bdi dir="ltr" class="num">{{ $d->date->format('Y-m-d') }}</bdi></td><td>{{ $d->branch->name }}</td><td>{{ __($d->warehouse->name) }}</td><td>{{ __($d->account->name) }}</td>@can('inventory.cost')<td class="num whitespace-nowrap">@money($d->total) {{ $d->branch->currency_code }}</td>@endcan</tr>
@empty
    <tr><td colspan="7" class="text-muted">{{ __('لا توجد مستندات بعد. ابدأ بإدخال الأرصدة الافتتاحية.') }}</td></tr>
@endforelse
</tbody></table></div>
{{ $docs->links() }}
@endsection

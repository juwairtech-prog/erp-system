@extends('layouts.app')
@section('title', __('جرد المخزون'))
@section('actions')<a class="btn" href="{{ route('counts.create') }}">{{ __('بدء جرد') }}</a>@endsection
@section('content')
<div class="card overflow-x-auto"><table class="table"><thead><tr><th>{{ __('الرقم') }}</th><th>{{ __('التاريخ') }}</th><th>{{ __('الفرع') }}</th><th>{{ __('المستودع') }}</th><th>{{ __('الأصناف') }}</th><th>{{ __('الحالة') }}</th>@can('inventory.cost')<th>{{ __('صافي الفرق') }}</th>@endcan</tr></thead><tbody>
@forelse ($docs as $d)
    <tr><td><a class="link num" href="{{ route('counts.show', $d) }}"><bdi dir="ltr">{{ $d->number ?? '#'.$d->id }}</bdi></a></td><td class="whitespace-nowrap"><bdi dir="ltr" class="num">{{ $d->date->format('Y-m-d') }}</bdi></td><td>{{ $d->branch->name }}</td><td>{{ __($d->warehouse->name) }}</td><td class="num">{{ $d->lines_count }}</td><td class="font-semibold {{ $d->status === 'posted' ? 'text-teal-800' : 'text-amber-800' }}">{{ $d->status === 'posted' ? __('مرحّل') : __('جارٍ العد') }}</td>@can('inventory.cost')<td class="num whitespace-nowrap">@if ($d->status === 'posted')<bdi dir="ltr">@money($d->total)</bdi> {{ $d->branch->currency_code }}@endif</td>@endcan</tr>
@empty
    <tr><td colspan="7" class="text-muted">{{ __('لم يبدأ أي جرد.') }}</td></tr>
@endforelse
</tbody></table></div>
{{ $docs->links() }}
@endsection

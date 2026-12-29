@extends('layouts.app')
@section('title', __('سندات الصرف للموردين'))
@section('actions')<a class="btn" href="{{ route('payments.create') }}">{{ __('سند صرف جديد') }}</a>@endsection
@section('content')
<div class="card overflow-x-auto"><table class="table"><thead><tr><th>{{ __('الرقم') }}</th><th>{{ __('التاريخ') }}</th><th>{{ __('المورد') }}</th><th>{{ __('الفرع') }}</th><th>{{ __('من حساب') }}</th><th>{{ __('المبلغ') }}</th><th>{{ __('الحالة') }}</th></tr></thead><tbody>
@forelse ($docs as $d)
    <tr><td><a class="link num whitespace-nowrap" href="{{ route('payments.show', $d) }}"><bdi dir="ltr">{{ $d->number }}</bdi></a></td><td class="whitespace-nowrap"><bdi dir="ltr" class="num">{{ $d->date->format('Y-m-d') }}</bdi></td><td>{{ $d->supplier->name }}</td><td>{{ $d->branch->name }}</td><td>{{ __($d->account->name) }}</td><td class="num whitespace-nowrap">@money($d->amount) {{ $d->currency_code }}</td><td class="font-semibold {{ $d->status === 'posted' ? 'text-teal-800' : 'text-red-700' }}">{{ $d->status === 'posted' ? __('مرحّل') : __('ملغى') }}</td></tr>
@empty
    <tr><td colspan="7" class="text-muted">{{ __('لا توجد سندات.') }}</td></tr>
@endforelse
</tbody></table></div>
{{ $docs->links() }}
@endsection

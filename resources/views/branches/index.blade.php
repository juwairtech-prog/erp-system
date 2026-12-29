@extends('layouts.app')
@section('title', __('الفروع'))
@section('actions')@can('branches.manage')<a class="btn" href="{{ route('branches.create') }}">{{ __('إضافة فرع') }}</a>@endcan @endsection
@section('content')
<div class="card overflow-x-auto"><table class="table">
    <thead><tr><th>{{ __('الرقم') }}</th><th>{{ __('الاسم') }}</th><th>{{ __('البلد') }}</th><th>{{ __('العملة') }}</th><th>{{ __('الضريبة') }}</th><th>{{ __('الرقم الضريبي') }}</th><th>{{ __('الحالة') }}</th>@can('branches.manage')<th></th>@endcan</tr></thead>
    <tbody>
    @foreach ($branches as $b)
        <tr><td class="num">{{ $b->number }}</td><td class="font-semibold">{{ $b->name }}</td><td>{{ __($b->country->name) }}</td><td>{{ __($b->currency->name) }}</td><td><bdi class="num">{{ (float) $b->tax_rate }}%</bdi></td><td class="num">{{ $b->tax_number ?? __('غير مسجل') }}</td><td><x-status :active="$b->is_active" /></td>
        @can('branches.manage')<td><a class="link" href="{{ route('branches.edit', $b) }}">{{ __('تعديل') }}<span class="sr-only"> {{ $b->name }}</span></a></td>@endcan</tr>
    @endforeach
    </tbody>
</table></div>
@endsection

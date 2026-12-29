@extends('layouts.app')
@section('title', __('المستودعات'))
@section('actions')<a class="btn" href="{{ route('warehouses.create') }}">{{ __('إضافة مستودع') }}</a>@endsection
@section('content')
<div class="card overflow-x-auto"><table class="table"><thead><tr><th>{{ __('المستودع') }}</th><th>{{ __('الفرع') }}</th><th>{{ __('الحالة') }}</th><th></th></tr></thead><tbody>
@foreach ($warehouses as $w)<tr><td class="font-semibold">{{ __($w->name) }}</td><td>{{ $w->branch->name }}</td><td><x-status :active="$w->is_active" /></td><td><a class="link" href="{{ route('warehouses.edit', $w) }}">{{ __('تعديل') }}</a></td></tr>@endforeach
</tbody></table></div>
@endsection

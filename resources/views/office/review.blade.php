@extends('layouts.app')
@section('title', __('طلبات الموظفين'))
@section('content')
<form class="mb-5 flex flex-wrap items-end gap-4"><div><label class="mb-1.5 block font-semibold" for="status">{{ __('الحالة') }}</label><select class="field" id="status" name="status"><option value="">{{ __('الكل') }}</option>@foreach (App\Modules\Office\Models\EmployeeRequest::STATUSES as $k => $v)<option value="{{ $k }}" @selected(request('status') === $k)>{{ __($v) }}</option>@endforeach</select></div><button class="btn-quiet">{{ __('عرض') }}</button></form>
<div class="card overflow-x-auto"><table class="table"><thead><tr><th>{{ __('التاريخ') }}</th><th>{{ __('الموظف') }}</th><th>{{ __('الطلب') }}</th><th>{{ __('الحالة') }}</th></tr></thead><tbody>
@forelse ($requests as $r)<tr><td class="whitespace-nowrap"><bdi dir="ltr" class="num">{{ $r->created_at->format('Y-m-d') }}</bdi></td><td class="font-semibold">{{ $r->employee->name }}</td><td><a class="link" href="{{ route('requests.show', $r) }}">{{ __($r->subject) }}</a></td><td>@include('office.state')</td></tr>
@empty<tr><td colspan="4" class="text-muted">{{ __('لا توجد طلبات.') }}</td></tr>@endforelse
</tbody></table></div>
{{ $requests->links() }}
@endsection

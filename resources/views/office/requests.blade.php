@extends('layouts.app')
@section('title', __('طلباتي'))
@section('content')
<section class="mb-6"><h2 class="mb-3">{{ __('طلب جديد') }}</h2><div class="flex flex-wrap gap-3">
@foreach (App\Modules\Office\Models\EmployeeRequest::TYPES as $k => $v)<a class="btn-quiet" href="{{ route('requests.create', $k) }}">{{ __($v) }}</a>@endforeach
<a class="btn-quiet" href="{{ route('messages.create', ['audience' => 'department']) }}">{{ __('طلب مساعدة من قسم') }}</a></div></section>
<div class="card overflow-x-auto"><table class="table"><thead><tr><th>{{ __('التاريخ') }}</th><th>{{ __('الطلب') }}</th><th>{{ __('الحالة') }}</th><th>{{ __('الرد') }}</th></tr></thead><tbody>
@forelse ($requests as $r)<tr><td class="whitespace-nowrap"><bdi dir="ltr" class="num">{{ $r->created_at->format('Y-m-d') }}</bdi></td><td><a class="link" href="{{ route('requests.show', $r) }}">{{ __($r->subject) }}</a></td><td>@include('office.state')</td><td>{{ $r->decision_note }}</td></tr>
@empty<tr><td colspan="4" class="text-muted">{{ __('لم تقدم أي طلب بعد. اختر نوع الطلب من الأعلى.') }}</td></tr>@endforelse
</tbody></table></div>
{{ $requests->links() }}
@endsection

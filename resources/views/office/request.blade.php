@extends('layouts.app')
@section('title', __($r->subject))
@section('actions')<div class="flex flex-wrap gap-3">@if ($r->type !== 'bank' && ($r->type !== 'certificate' || $r->status === 'approved'))<a class="btn-quiet" href="{{ route('requests.export', [$r, 'pdf']) }}">{{ __('تنزيل PDF') }}</a><a class="btn-quiet" href="{{ route('requests.export', [$r, 'docx']) }}">{{ __('تنزيل Word') }}</a>@endif
@if ($mine && $r->status === 'pending')<form method="post" action="{{ route('requests.cancel', $r) }}">@csrf<button class="btn-danger">{{ __('إلغاء الطلب') }}</button></form>@endif</div>@endsection
@section('content')
<dl class="mb-6 grid grid-cols-2 md:grid-cols-4 gap-x-6 gap-y-4">
    <div><dt class="text-sm text-muted">{{ __('الموظف') }}</dt><dd class="font-semibold">{{ $r->employee->name }}</dd></div>
    <div><dt class="text-sm text-muted">{{ __('الفرع') }}</dt><dd class="font-semibold">{{ $r->employee->branch->name }}</dd></div>
    <div><dt class="text-sm text-muted">{{ __('التاريخ') }}</dt><dd class="font-semibold"><bdi dir="ltr" class="num">{{ $r->created_at->format('Y-m-d') }}</bdi></dd></div>
    <div><dt class="text-sm text-muted">{{ __('الحالة') }}</dt><dd>@include('office.state')</dd></div>
    @if (isset($r->data['amount']))<div><dt class="text-sm text-muted">{{ __('المبلغ') }}</dt><dd class="font-semibold"><bdi dir="ltr" class="num">@money($r->data['amount']) {{ $r->employee->branch->currency_code }}</bdi></dd></div>@endif
    @if (isset($r->data['from_date']))<div><dt class="text-sm text-muted">{{ __('المدة') }}</dt><dd class="font-semibold"><bdi dir="ltr" class="num">{{ $r->data['from_date'] }}</bdi> {{ __('إلى') }} <bdi dir="ltr" class="num">{{ $r->data['to_date'] }}</bdi></dd></div>@endif
    @if ($r->decided_at)<div><dt class="text-sm text-muted">{{ __('الرد') }}</dt><dd class="font-semibold">{{ $r->decider?->name }}</dd></div>@endif
    @if ($r->decision_note)<div class="col-span-2"><dt class="text-sm text-muted">{{ __('ملاحظة الرد') }}</dt><dd>{{ $r->decision_note }}</dd></div>@endif
</dl>
@php($review = ! $mine && $r->status === 'pending' && auth()->user()->can('hr.requests'))
@if ($review)
<form method="post" action="{{ route('requests.decide', $r) }}" class="card p-6 max-w-3xl space-y-5">@csrf
    @if ($r->type === 'certificate')<x-area name="body" label="نص الخطاب" :value="$r->body" required rows="9" hint="راجعه قبل القبول، فسيخرج باسم الشركة وختمها." />@else<p class="whitespace-pre-line leading-relaxed">{{ $r->body }}</p>@endif
    @php($effect = ['leave' => __('عند القبول تُسجل الإجازة مباشرة.'), 'resignation' => __('عند القبول يُسجل آخر يوم عمل، ويتوقف دخوله بعده.'), 'bank' => __('عند القبول يتغير حسابه البنكي. تأكد من صاحبه أولًا.'), 'advance' => __('بعد القبول تُصرف السلفة من شاشة السلف.'), 'raise' => __('بعد القبول يُعدل الراتب من ملف الموظف.')][$r->type] ?? null)
    @if ($effect)<p class="text-muted">{{ $effect }}</p>@endif
    <x-input name="decision_note" label="ملاحظة للموظف" />
    <div class="flex gap-3"><button class="btn" name="status" value="approved">{{ __('قبول') }}</button><button class="btn-danger" name="status" value="rejected" formnovalidate>{{ __('رفض') }}</button></div>
</form>
@else
<div class="card p-6 max-w-3xl whitespace-pre-line leading-relaxed">{{ $r->body }}</div>
@if (! $mine && $r->status === 'approved')<p class="mt-5 flex flex-wrap gap-3">
@if ($r->type === 'advance' && auth()->user()->can('hr.advances'))<a class="btn" href="{{ route('advances.index', ['employee_id' => $r->employee_id, 'amount' => $r->data['amount'], 'monthly' => $r->data['monthly']]) }}">{{ __('صرف السلفة') }}</a>@endif
@if ($r->type === 'raise' && auth()->user()->can('hr.payroll') && auth()->user()->can('hr.manage'))<a class="btn" href="{{ route('employees.edit', $r->employee_id) }}">{{ __('تعديل الراتب') }}</a>@endif</p>@endif
@endif
@endsection

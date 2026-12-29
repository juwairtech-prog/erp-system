@extends('layouts.app')
@section('title', $employee->name)
@section('actions')<div class="flex flex-wrap gap-3">@if (! $employee->user && auth()->user()->can('users.manage'))<a class="btn" href="{{ route('users.create', ['employee' => $employee->id]) }}">{{ __('إنشاء حساب دخول') }}</a>@endif @can('hr.manage')<a class="btn-quiet" href="{{ route('employees.edit', $employee) }}">{{ __('تعديل') }}</a>@endcan</div>@endsection
@section('content')
<div class="mb-6 grid md:grid-cols-[10rem_minmax(0,1fr)] gap-6 items-start">
<div class="max-w-40">@can('hr.manage')<x-photo :employee="$employee" :action="route('employees.photo', $employee)" removable />@else<x-photo :employee="$employee" />@endcan</div>
<div>
<dl class="grid grid-cols-2 lg:grid-cols-4 gap-x-6 gap-y-4">
    <div><dt class="text-sm text-muted">{{ __('الرقم الوظيفي') }}</dt><dd class="font-semibold">{{ $employee->number }}</dd></div>
    <div><dt class="text-sm text-muted">{{ __('حساب الدخول') }}</dt><dd class="font-semibold">@if ($employee->user)<bdi dir="ltr">{{ $employee->user->username }}</bdi>@unless ($employee->user->is_active) <span class="text-red-700">{{ __('موقوف') }}</span>@endunless @else<span class="text-amber-800">{{ __('لا يوجد') }}</span>@endif</dd></div>
    <div><dt class="text-sm text-muted">{{ __('الفرع') }}</dt><dd class="font-semibold">{{ $employee->branch->name }}</dd></div>
    @if ($employee->job_title)<div><dt class="text-sm text-muted">{{ __('المسمى الوظيفي') }}</dt><dd class="font-semibold">{{ $employee->job_title }}</dd></div>@endif
    @if ($employee->department)<div><dt class="text-sm text-muted">{{ __('القسم') }}</dt><dd class="font-semibold">{{ $employee->department }}</dd></div>@endif
    <div><dt class="text-sm text-muted">{{ __('تاريخ التعيين') }}</dt><dd class="font-semibold"><bdi dir="ltr" class="num">{{ $employee->hired_on->format('Y-m-d') }}</bdi></dd></div>
    @if ($employee->left_on)<div><dt class="text-sm text-muted">{{ __('آخر يوم عمل') }}</dt><dd class="font-semibold"><bdi dir="ltr" class="num">{{ $employee->left_on->format('Y-m-d') }}</bdi></dd></div>@endif
    @if ($employee->phone)<div><dt class="text-sm text-muted">{{ __('الهاتف') }}</dt><dd class="font-semibold"><bdi dir="ltr">{{ $employee->phone }}</bdi></dd></div>@endif
    @if ($employee->email)<div><dt class="text-sm text-muted">{{ __('البريد الإلكتروني') }}</dt><dd class="font-semibold break-words"><bdi dir="ltr">{{ $employee->email }}</bdi></dd></div>@endif
    @if ($employee->shift)<div><dt class="text-sm text-muted">{{ __('الدوام') }}</dt><dd class="font-semibold">{{ $employee->shift->name }}</dd></div>@endif
    @if ($employee->bank_account && auth()->user()->can('hr.payroll'))<div><dt class="text-sm text-muted">{{ __('الحساب البنكي') }}</dt><dd class="font-semibold">{{ $employee->bank_name }} <bdi dir="ltr" class="num">{{ $employee->bank_account }}</bdi></dd></div>@endif
    @if ($employee->nationality)<div><dt class="text-sm text-muted">{{ __('الجنسية') }}</dt><dd class="font-semibold">{{ $employee->nationality }}</dd></div>@endif
    @if ($employee->id_number && auth()->user()->can('hr.manage'))<div><dt class="text-sm text-muted">{{ __('رقم الهوية أو الإقامة') }}</dt><dd class="font-semibold"><bdi dir="ltr">{{ $employee->id_number }}</bdi></dd></div>@endif
    <div><dt class="text-sm text-muted">{{ __('رصيد الإجازة السنوية') }}</dt><dd class="font-semibold"><bdi dir="ltr" class="num">{{ $employee->leaveBalance() }}</bdi> {{ __('يوم') }}</dd></div>
    @can('hr.payroll')<div><dt class="text-sm text-muted">{{ __('الراتب الشهري') }}</dt><dd class="font-semibold"><span class="num">@money($employee->salary()) {{ $employee->branch->currency_code }}</span></dd></div>@endcan
    @if ($employee->notes)<div class="col-span-2"><dt class="text-sm text-muted">{{ __('ملاحظات') }}</dt><dd>{{ $employee->notes }}</dd></div>@endif
</dl>
@can('hr.manage') @if ($employee->isWorking())
<div class="mt-6 border-t border-line pt-4 flex flex-wrap items-center gap-3">
    <form method="post" action="{{ route('employees.cards.issue') }}">@csrf <input type="hidden" name="ids[]" value="{{ $employee->id }}"><button class="btn-quiet">{{ $employee->card_token ? __('عرض البطاقة وطباعتها') : __('إصدار بطاقة الموظف') }}</button></form>
    @if ($employee->card_token)<p class="text-sm text-muted">{{ __('صدرت في') }} <bdi dir="ltr" class="num">{{ $employee->card_issued_on->format('Y-m-d') }}</bdi></p>
    <form method="post" action="{{ route('employees.cards.issue') }}" onsubmit="return confirm(@js(__('ستتوقف البطاقة الحالية عن العمل. هل تصدر بديلة؟')))">@csrf <input type="hidden" name="ids[]" value="{{ $employee->id }}"><input type="hidden" name="replace" value="1"><button class="link min-h-11 cursor-pointer">{{ __('إصدار بديلة عن مفقودة') }}</button></form>
    @elseif (! $employee->photo_id)<p class="text-sm text-muted">{{ __('أضف الصورة أولًا لتظهر في البطاقة.') }}</p>@endif
</div>
@endif @endcan
</div></div>
<div class="grid lg:grid-cols-2 gap-6 items-start">
@if ($leaves->isNotEmpty())<section class="card overflow-x-auto"><h2 class="px-4 pt-4 pb-2">{{ __('الإجازات') }}</h2><table class="table"><tbody>@foreach ($leaves as $l)<tr><td>{{ __(App\Modules\HR\Models\Leave::TYPES[$l->type]) }}</td><td class="whitespace-nowrap"><bdi dir="ltr" class="num">{{ $l->from_date->format('Y-m-d') }}</bdi> {{ __('إلى') }} <bdi dir="ltr" class="num">{{ $l->to_date->format('Y-m-d') }}</bdi></td><td class="num">{{ $l->days }}</td><td>{{ __(App\Modules\HR\Models\Leave::STATUSES[$l->status]) }}</td></tr>@endforeach</tbody></table></section>@endif
@if ($advances->isNotEmpty() && (auth()->user()->can('hr.advances') || auth()->user()->can('hr.payroll')))<section class="card overflow-x-auto"><h2 class="px-4 pt-4 pb-2">{{ __('السلف') }}</h2><table class="table"><thead><tr><th>{{ __('الرقم') }}</th><th>{{ __('التاريخ') }}</th><th>{{ __('المبلغ') }}</th><th>{{ __('المتبقي') }}</th></tr></thead><tbody>@foreach ($advances as $a)<tr><td><bdi dir="ltr" class="num">{{ $a->number }}</bdi></td><td><bdi dir="ltr" class="num">{{ $a->date->format('Y-m-d') }}</bdi></td><td class="num">@money($a->amount)</td><td class="num font-semibold">@money($a->left())</td></tr>@endforeach</tbody></table></section>@endif
@if ($slips?->isNotEmpty())<section class="card overflow-x-auto"><h2 class="px-4 pt-4 pb-2">{{ __('الرواتب') }}</h2><table class="table"><tbody>@foreach ($slips as $s)<tr><td><a class="link" href="{{ route('payrolls.slip', $s) }}"><bdi dir="ltr" class="num">{{ $s->payroll->month->format('Y-m') }}</bdi></a></td><td class="num font-semibold">@money($s->net)</td><td>{{ __(App\Modules\HR\Models\Payroll::STATUSES[$s->payroll->status]) }}</td></tr>@endforeach</tbody></table></section>@endif
</div>
@endsection

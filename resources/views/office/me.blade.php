@extends('layouts.app')
@section('title', $e->name)
@section('actions')<div class="flex flex-wrap gap-3">@if ($e->card_token && $e->isWorking())<a class="btn-quiet" href="{{ route('me.card') }}">{{ __('بطاقتي') }}</a>@endif<a class="btn" href="{{ route('requests.index') }}">{{ __('تقديم طلب') }}</a></div>@endsection
@section('content')
@php($cur = $e->branch->currency_code)
@php($money = fn ($v) => number_format((float) $v, 2))
<p class="mb-5 text-muted">{{ collect([__('الرقم الوظيفي').' '.$e->number, $e->job_title, $e->department, $e->branch->name])->filter()->join('، ') }}</p>
<dl class="mb-6 grid grid-cols-2 lg:grid-cols-4 gap-4">
    <div class="card p-4"><dt class="text-sm text-muted">{{ __('راتبي الشهري') }}</dt><dd class="text-xl font-bold"><bdi dir="ltr" class="num">{{ $money($e->salary()) }} {{ $cur }}</bdi></dd></div>
    <div class="card p-4"><dt class="text-sm text-muted">{{ __('مستحق لي ولم يُصرف') }}</dt><dd class="text-xl font-bold"><bdi dir="ltr" class="num">{{ $money($owed) }} {{ $cur }}</bdi></dd></div>
    <div class="card p-4"><dt class="text-sm text-muted">{{ __('المتبقي عليّ من السلف') }}</dt><dd class="text-xl font-bold {{ $debt ? 'text-red-700' : '' }}"><bdi dir="ltr" class="num">{{ $money($debt) }} {{ $cur }}</bdi></dd></div>
    <div class="card p-4"><dt class="text-sm text-muted">{{ __('رصيد إجازتي السنوية') }}</dt><dd class="text-xl font-bold"><bdi dir="ltr" class="num">{{ $e->leaveBalance() }}</bdi> <span class="text-base font-normal">{{ __('يوم') }}</span></dd></div>
</dl>
<div class="grid lg:grid-cols-2 gap-6 items-start">
@if ($line)
<section class="card overflow-x-auto"><h2 class="px-4 pt-4">{{ __('راتب شهر') }} <bdi dir="ltr" class="num">{{ $month->format('Y-m') }}</bdi></h2><p class="px-4 pb-2 text-sm text-muted">{{ __('تقدير حسب ما سُجل حتى اليوم، ويتغير حتى يُرحّل المسير.') }}</p>
<table class="table"><tbody>
    <tr><td>{{ __('الأساسي والبدلات') }}</td><td class="num">{{ $money($line->basic + $line->housing + $line->transport + $line->other) }}</td></tr>
    @if ($line->overtime > 0)<tr><td>{{ __('عمل إضافي') }}</td><td class="num">{{ $money($line->overtime) }}</td></tr>@endif
    <tr><td>{{ __('خصم الغياب') }} @if ((float) $line->absent_days)<span class="text-muted">({{ (float) $line->absent_days }} {{ __('يوم') }})</span>@endif</td><td class="num {{ $line->absence > 0 ? 'text-red-700' : '' }}">{{ $money($line->absence) }}</td></tr>
    <tr><td>{{ __('خصم التأخير') }} @if ($line->late_minutes)<span class="text-muted">({{ $line->late_minutes }} {{ __('دقيقة') }})</span>@endif</td><td class="num {{ $line->lateness > 0 ? 'text-red-700' : '' }}">{{ $money($line->lateness) }}</td></tr>
    @if ($line->insurance > 0)<tr><td>{{ __('تأمينات') }}</td><td class="num">{{ $money($line->insurance) }}</td></tr>@endif
    @if ($line->advance > 0)<tr><td>{{ __('قسط السلفة') }}</td><td class="num">{{ $money($line->advance) }}</td></tr>@endif
</tbody><tfoot><tr class="font-bold bg-canvas"><td>{{ __('المتوقع صرفه') }}</td><td class="num">{{ $money($line->net) }} {{ $cur }}</td></tr></tfoot></table></section>
@endif
<section class="card overflow-x-auto"><h2 class="px-4 pt-4 pb-2">{{ __('الغياب والتأخير في آخر شهرين') }}</h2><table class="table"><tbody>
@forelse ($days as $d)<tr><td class="whitespace-nowrap"><bdi dir="ltr" class="num">{{ $d->date->format('Y-m-d') }}</bdi></td><td>@if ($d->absent)<span class="{{ $d->excused ? 'text-muted' : 'text-red-700 font-semibold' }}">{{ $d->excused ? __('غياب بعذر') : __('غياب بلا عذر') }}</span>@endif @if ($d->late_minutes){{ __('تأخير :v1 دقيقة', ['v1' => $d->late_minutes]) }}@endif @if ((float) $d->overtime_hours){{ __('إضافي :v1 ساعة', ['v1' => (float) $d->overtime_hours]) }}@endif</td><td class="text-muted">{{ $d->notes ? __($d->notes) : '' }}</td></tr>
@empty<tr><td class="text-muted">{{ __('لا غياب ولا تأخير مسجل.') }}</td></tr>@endforelse
</tbody></table></section>
<section class="card overflow-x-auto"><h2 class="px-4 pt-4 pb-2">{{ __('قسائم الراتب') }}</h2><table class="table"><tbody>
@forelse ($slips as $s)<tr><td><a class="link" href="{{ route('me.slip', $s) }}"><bdi dir="ltr" class="num">{{ $s->payroll->month->format('Y-m') }}</bdi></a></td><td class="num font-semibold">{{ $money($s->net) }}</td><td>{{ $s->payroll->status === 'paid' ? __('صُرف') : __('لم يُصرف بعد') }}</td></tr>
@empty<tr><td class="text-muted">{{ __('لا توجد قسائم بعد.') }}</td></tr>@endforelse
</tbody></table></section>
@if ($advances->isNotEmpty())<section class="card overflow-x-auto"><h2 class="px-4 pt-4 pb-2">{{ __('السلف') }}</h2><table class="table"><thead><tr><th>{{ __('التاريخ') }}</th><th>{{ __('المبلغ') }}</th><th>{{ __('القسط الشهري') }}</th><th>{{ __('المتبقي') }}</th></tr></thead><tbody>@foreach ($advances as $a)<tr><td class="whitespace-nowrap"><bdi dir="ltr" class="num">{{ $a->date->format('Y-m-d') }}</bdi></td><td class="num">{{ $money($a->amount) }}</td><td class="num">{{ $money($a->monthly) }}</td><td class="num font-semibold">{{ $money($a->left()) }}</td></tr>@endforeach</tbody></table></section>@endif
@if ($leaves->isNotEmpty())<section class="card overflow-x-auto"><h2 class="px-4 pt-4 pb-2">{{ __('الإجازات') }}</h2><table class="table"><tbody>@foreach ($leaves as $l)<tr><td>{{ __(App\Modules\HR\Models\Leave::TYPES[$l->type]) }}</td><td><bdi dir="ltr" class="num">{{ $l->from_date->format('Y-m-d') }}</bdi> {{ __('إلى') }} <bdi dir="ltr" class="num">{{ $l->to_date->format('Y-m-d') }}</bdi></td><td>{{ __(App\Modules\HR\Models\Leave::STATUSES[$l->status]) }}</td></tr>@endforeach</tbody></table></section>@endif
<section class="card p-6 space-y-5"><h2>{{ __('بياناتي') }}</h2>
    <div class="flex flex-wrap items-start gap-5"><div class="w-28">@if ($e->card_token)<x-photo :employee="$e" />@else<x-photo :employee="$e" :action="route('me.photo')" />@endif</div><p class="grow basis-40 text-sm text-muted">{{ $e->card_token ? __('صدرت بطاقتك بهذه الصورة. اطلب تغييرها من الموارد البشرية.') : __('تظهر لزملائك في الرسائل، وفي بطاقتك عند إصدارها.') }}</p></div>
    <form method="post" action="{{ route('me.update') }}" class="space-y-5">@csrf @method('put')
        <div class="grid sm:grid-cols-2 gap-5"><x-input name="email" label="البريد الإلكتروني" type="email" :value="$e->email" dir="ltr" /><x-input name="phone" label="الهاتف" type="tel" :value="$e->phone" dir="ltr" /></div>
        <button class="btn">{{ __('حفظ بياناتي') }}</button>
    </form>
    <div class="border-t border-line pt-4"><p class="text-sm text-muted">{{ __('الحساب البنكي') }}</p><p class="mb-3 font-semibold">@if ($e->bank_account){{ $e->bank_name }} <bdi dir="ltr" class="num">{{ $e->bank_account }}</bdi>@else {{ __('لم يُسجل بعد') }} @endif</p>
    @if ($bankPending)<p class="text-amber-800">{{ __('لديك تعديل ينتظر موافقة الموارد البشرية.') }}</p>@else<a class="btn-quiet" href="{{ route('requests.create', 'bank') }}">{{ __('تعديل الحساب البنكي') }}</a>@endif</div>
</section>
</div>
@endsection

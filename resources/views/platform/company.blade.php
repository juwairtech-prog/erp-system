@extends('platform.layout')
@section('title', $company->name)
@section('actions')<div class="flex gap-3"><a class="btn-quiet" href="{{ route('platform.companies.design', $company) }}">{{ __('التصميم') }}</a><a class="btn-quiet" href="{{ route('platform.companies.edit', $company) }}">{{ __('تعديل') }}</a></div>@endsection
@section('content')
<dl class="mb-6 grid grid-cols-2 md:grid-cols-4 gap-x-6 gap-y-4">
    <div><dt class="text-sm text-muted">{{ __('الحالة') }}</dt><dd>@include('platform.state')</dd></div>
    <div><dt class="text-sm text-muted">{{ __('ينتهي في') }}</dt><dd class="font-semibold">@if ($company->ends_on)<bdi dir="ltr" class="num">{{ $company->ends_on->format('Y-m-d') }}</bdi>@else {{ __('بلا انتهاء') }} @endif</dd></div>
    <div><dt class="text-sm text-muted">{{ __('المستخدمون') }}</dt><dd class="font-semibold num"><bdi dir="ltr">{{ $usage['users'] }}{{ $company->max_users ? ' / '.$company->max_users : '' }}</bdi></dd></div>
    <div><dt class="text-sm text-muted">{{ __('الفروع') }}</dt><dd class="font-semibold num"><bdi dir="ltr">{{ $usage['branches'] }}{{ $company->max_branches ? ' / '.$company->max_branches : '' }}</bdi></dd></div>
    <div><dt class="text-sm text-muted">{{ __('مدير النظام') }}</dt><dd class="font-semibold"><bdi dir="ltr">{{ $usage['admin'] }}</bdi></dd></div>
    <div><dt class="text-sm text-muted">{{ __('آخر دخول') }}</dt><dd class="font-semibold"><bdi dir="ltr" class="num">{{ $usage['login'] ? substr($usage['login'], 0, 16) : '-' }}</bdi></dd></div>
    @if ($company->contact_name || $company->contact_phone)<div><dt class="text-sm text-muted">{{ __('المسؤول') }}</dt><dd class="font-semibold">{{ $company->contact_name }} <bdi dir="ltr">{{ $company->contact_phone }}</bdi></dd></div>@endif
    @if ($company->notes)<div><dt class="text-sm text-muted">{{ __('ملاحظات') }}</dt><dd>{{ $company->notes }}</dd></div>@endif
</dl>
<div class="card p-4 mb-6 flex flex-wrap items-center gap-3"><label for="link" class="font-semibold">{{ __('رابط دخول الشركة') }}</label><input class="field max-w-md" id="link" readonly dir="ltr" value="{{ route('company.enter', $company->code) }}"><button type="button" class="btn-quiet" onclick="navigator.clipboard.writeText(document.getElementById('link').value); this.textContent = {{ Js::from(__('نُسخ')) }}">{{ __('نسخ') }}</button></div>
@unless ($company->isOwner())
<div class="grid lg:grid-cols-2 gap-6 items-start mb-6">
    <form method="post" action="{{ route('platform.companies.renew', $company) }}" class="card p-6 space-y-5">@csrf
        <h2>{{ __('تسجيل تجديد') }}</h2>
        <p class="text-muted">{{ __('تُضاف المدة إلى نهاية الاشتراك الحالي، ويفتح النظام فورًا إن كان متوقفًا.') }}</p>
        <x-select name="months" label="المدة" :options="App\Modules\Platform\Services\Companies::PERIODS" value="12" />
        <div class="grid grid-cols-[2fr_1fr] gap-3 items-start"><x-input name="amount" label="المبلغ المدفوع" inputmode="decimal" dir="ltr" /><x-select name="amount_currency" label="العملة" :options="array_combine($paid, $paid)" /></div>
        <x-input name="note" label="ملاحظة" /><button class="btn">{{ __('تجديد الاشتراك') }}</button>
    </form>
    <div class="space-y-6">
        @if ($company->suspended_at)
        <form method="post" action="{{ route('platform.companies.resume', $company) }}" class="card p-6">@csrf<h2 class="mb-2">{{ __('النظام موقوف') }}</h2><p class="mb-4 text-muted">{{ __('البيانات محفوظة كما هي.') }}</p><button class="btn">{{ __('إعادة التشغيل') }}</button></form>
        @else
        <form method="post" action="{{ route('platform.companies.suspend', $company) }}" class="card p-6 space-y-4" onsubmit="return confirm({{ Js::from(__('سيتوقف دخول كل مستخدمي الشركة الآن. هل تتابع؟')) }})">@csrf<h2>{{ __('إيقاف النظام') }}</h2><p class="text-muted">{{ __('يتوقف الدخول فورًا، ولا يُحذف أي شيء من بيانات الشركة.') }}</p><x-input name="note" label="السبب" /><button class="btn-danger">{{ __('إيقاف') }}</button></form>
        @endif
        <form method="post" action="{{ route('platform.companies.password', $company) }}" class="card p-6 space-y-4">@csrf<h2>{{ __('كلمة مرور مدير الشركة') }}</h2><x-input name="password" label="كلمة مرور مؤقتة" type="password" required dir="ltr" autocomplete="new-password" hint="لمن نسي كلمة مروره. سيغيرها عند أول دخول." /><button class="btn-quiet">{{ __('تعيين كلمة المرور') }}</button></form>
    </div>
</div>
@endunless
<section class="card overflow-x-auto"><h2 class="px-4 pt-4 pb-2">{{ __('سجل الاشتراك') }}</h2><table class="table"><thead><tr><th>{{ __('الوقت') }}</th><th>{{ __('العملية') }}</th><th>{{ __('المدة') }}</th><th>{{ __('المبلغ') }}</th><th>{{ __('ملاحظة') }}</th></tr></thead><tbody>
@forelse ($company->events as $e)
<tr><td class="whitespace-nowrap"><bdi dir="ltr" class="num">{{ $e->created_at->format('Y-m-d H:i') }}</bdi></td><td>{{ __(App\Modules\Platform\Models\CompanyEvent::TYPES[$e->type]) }}</td><td class="whitespace-nowrap">@if ($e->from_date)<bdi dir="ltr" class="num">{{ $e->from_date->format('Y-m-d') }}</bdi> @if ($e->to_date){{ __('إلى') }} <bdi dir="ltr" class="num">{{ $e->to_date->format('Y-m-d') }}</bdi>@endif @endif</td><td class="num whitespace-nowrap">@if ($e->amount)<bdi dir="ltr">@money($e->amount) {{ $e->currency_code }}</bdi>@endif</td><td>{{ $e->note }}</td></tr>
@empty
<tr><td colspan="5" class="text-muted">{{ __('لا توجد عمليات.') }}</td></tr>
@endforelse
</tbody></table></section>
@endsection

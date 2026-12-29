@extends('layouts.app')
@section('title', __('اشتراكنا'))
@section('content')
<dl class="mb-6 grid grid-cols-2 md:grid-cols-4 gap-x-6 gap-y-4">
    <div><dt class="text-sm text-muted">{{ __('الحالة') }}</dt><dd>@include('platform.state')</dd></div>
    <div><dt class="text-sm text-muted">{{ __('ينتهي في') }}</dt><dd class="font-semibold">@if ($company->ends_on)<bdi dir="ltr" class="num">{{ $company->ends_on->format('Y-m-d') }}</bdi>@else {{ __('بلا انتهاء') }} @endif</dd></div>
    <div><dt class="text-sm text-muted">{{ __('المستخدمون') }}</dt><dd class="font-semibold num"><bdi dir="ltr">{{ $usage['users'] }}{{ $company->max_users ? ' / '.$company->max_users : '' }}</bdi></dd></div>
    <div><dt class="text-sm text-muted">{{ __('الفروع') }}</dt><dd class="font-semibold num"><bdi dir="ltr">{{ $usage['branches'] }}{{ $company->max_branches ? ' / '.$company->max_branches : '' }}</bdi></dd></div>
</dl>
@if ($support)<p class="mb-6">{{ $support }}</p>@endif
<div class="grid lg:grid-cols-2 gap-6 items-start">
<form method="post" action="{{ route('subscription') }}" class="card p-6 space-y-5">@csrf
    <h2>{{ __('طلب من مزود النظام') }}</h2>
    <x-select name="type" label="نوع الطلب" :options="App\Modules\Platform\Models\CompanyRequest::TYPES" />
    <x-area name="body" label="التفاصيل" required />
    <x-input name="contact" label="وسيلة التواصل" required hint="رقم جوال أو بريد نرد عليه." />
    <button class="btn">{{ __('إرسال الطلب') }}</button>
</form>
@if ($requests->isNotEmpty())<section class="card p-6 space-y-4"><h2>{{ __('الطلبات السابقة') }}</h2>
@foreach ($requests as $r)<div class="border-t border-line pt-4 first-of-type:border-0"><p class="flex justify-between gap-3"><strong>{{ __(App\Modules\Platform\Models\CompanyRequest::TYPES[$r->type]) }}</strong><span class="text-sm {{ $r->status === 'open' ? 'text-amber-800' : 'text-teal-800' }}">{{ __(App\Modules\Platform\Models\CompanyRequest::STATUSES[$r->status]) }}</span></p><p class="whitespace-pre-line">{{ $r->body }}</p>@if ($r->reply)<p class="mt-2 ps-3 border-s-2 border-brand whitespace-pre-line">{{ $r->reply }}</p>@endif</div>@endforeach
</section>@endif
</div>
@endsection

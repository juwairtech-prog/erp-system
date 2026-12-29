@extends('platform.layout')
@section('title', __('الشركات'))
@section('actions')<a class="btn" href="{{ route('platform.companies.create') }}">{{ __('إضافة شركة') }}</a>@endsection
@section('content')
@unless (app(App\Modules\Platform\Services\Offsite::class)->ready())<p class="mb-5 rounded-md border border-amber-300 bg-amber-50 px-4 py-3 text-amber-900">{{ __('لا توجد نسخة من بيانات الشركات خارج هذا الخادم.') }} <a class="link" href="{{ route('platform.offsite') }}">{{ __('فعّل النسخ الخارجي') }}</a></p>@endunless
@unless (auth('platform')->user()->hasTwoFactor())<p class="mb-5 rounded-md border border-amber-300 bg-amber-50 px-4 py-3 text-amber-900">{{ __('حسابك يتحكم في كل الشركات، ومحمي بكلمة مرور فقط.') }} <a class="link" href="{{ route('platform.account') }}#two-factor">{{ __('فعّل رمز التحقق') }}</a></p>@endunless
<dl class="mb-6 grid grid-cols-2 md:grid-cols-4 gap-4">
    <div class="card p-4"><dt class="text-sm text-muted">{{ __('اشتراكات تعمل') }}</dt><dd class="text-xl font-bold num">{{ $counts['active'] }}</dd></div>
    <div class="card p-4"><dt class="text-sm text-muted">{{ __('تنتهي خلال 30 يومًا') }}</dt><dd class="text-xl font-bold num {{ $counts['soon'] ? 'text-amber-800' : '' }}">{{ $counts['soon'] }}</dd></div>
    <div class="card p-4"><dt class="text-sm text-muted">{{ __('متوقفة') }}</dt><dd class="text-xl font-bold num {{ $counts['closed'] ? 'text-red-700' : '' }}">{{ $counts['closed'] }}</dd></div>
    <div class="card p-4"><dt class="text-sm text-muted">{{ __('المحصّل هذه السنة') }}</dt><dd class="text-xl font-bold">@forelse ($income as $code => $v)<bdi dir="ltr" class="num block">@money($v) {{ $code }}</bdi>@empty<span class="num">0</span>@endforelse</dd></div>
</dl>
<div class="card overflow-x-auto"><table class="table"><thead><tr><th>{{ __('الشركة') }}</th><th>{{ __('الرمز') }}</th><th>{{ __('التواصل') }}</th><th>{{ __('ينتهي في') }}</th><th>{{ __('المتبقي') }}</th><th>{{ __('الحالة') }}</th></tr></thead><tbody>
@foreach ($companies as $c)
<tr><td><a class="link" href="{{ route('platform.companies.show', $c) }}">{{ $c->name }}</a></td><td><bdi dir="ltr">{{ $c->code }}</bdi></td><td>{{ $c->contact_name }} <bdi dir="ltr">{{ $c->contact_phone }}</bdi></td>
<td class="whitespace-nowrap">@if ($c->isOwner()){{ __('شركتك') }}@elseif ($c->ends_on)<bdi dir="ltr" class="num">{{ $c->ends_on->format('Y-m-d') }}</bdi>@else {{ __('بلا انتهاء') }} @endif</td>
<td class="whitespace-nowrap">@if ($c->daysLeft() !== null)<bdi dir="ltr" class="num {{ $c->daysLeft() < 0 ? 'text-red-700' : '' }}">{{ $c->daysLeft() }}</bdi> {{ __('يومًا') }}@endif</td><td>@include('platform.state', ['company' => $c])</td></tr>
@endforeach
</tbody></table></div>
@endsection

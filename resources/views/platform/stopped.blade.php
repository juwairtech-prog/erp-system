@extends('layouts.guest')
@section('title', __('النظام متوقف مؤقتًا'))
@section('content')
<div class="card p-6 space-y-4">
    <p><strong>{{ $company->name }}</strong></p>
    <p>{{ $company->state() === 'expired' ? __('انتهى الاشتراك، وسيعود النظام للعمل فور التجديد.') : __('أوقف مزود النظام الدخول إلى حسابكم.') }}</p>
    <p>{{ __('بياناتكم كاملة ومحفوظة.') }}</p>
    @if ($support)<p class="font-semibold">{{ $support }}</p>@endif
    <p><a class="link" href="{{ route('company.select') }}">{{ __('الدخول إلى شركة أخرى') }}</a></p>
</div>
@endsection

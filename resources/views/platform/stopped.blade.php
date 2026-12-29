@extends('layouts.guest')
@section('title', __('النظام متوقف مؤقتًا'))
@section('content')
<div class="space-y-4">
    <p>{{ $company->state() === 'expired' ? __('انتهى الاشتراك، وسيعود النظام للعمل فور التجديد.') : __('أوقف مزود النظام الدخول إلى حسابكم.') }}</p>
    <p>{{ __('بياناتكم كاملة ومحفوظة.') }}</p>
    @if ($support)<p class="font-semibold">{{ $support }}</p>@endif
</div>
@endsection

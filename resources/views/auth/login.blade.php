@extends('layouts.guest')
@section('title', __('تسجيل الدخول'))
@section('content')
@php($company = app(App\Modules\Platform\Services\Tenancy::class)->company())
@if (App\Modules\Platform\Models\Company::where('is_ready', true)->count() > 1)<p class="mb-4 flex flex-wrap justify-between gap-2"><strong>{{ $company?->name }}</strong><a class="link" href="{{ route('company.select') }}">{{ __('شركة أخرى') }}</a></p>@endif
<form method="post" action="{{ route('login') }}" class="card p-6 space-y-5">
    @csrf
    <x-input name="username" label="اسم المستخدم" required autofocus autocomplete="username" dir="ltr" />
    <x-input name="password" label="كلمة المرور" type="password" required autocomplete="current-password" dir="ltr" />
    <x-check name="remember" label="تذكرني على هذا الجهاز" />
    <button class="btn w-full">{{ __('دخول') }}</button>
</form>
@endsection

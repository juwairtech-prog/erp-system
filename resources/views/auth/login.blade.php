@extends('layouts.guest')
@section('title', __('تسجيل الدخول'))
@section('content')
<form method="post" action="{{ route('login') }}" class="card p-6 space-y-5">
    @csrf
    <x-input name="username" label="اسم المستخدم" required autofocus autocomplete="username" dir="ltr" />
    <x-input name="password" label="كلمة المرور" type="password" required autocomplete="current-password" dir="ltr" />
    <x-check name="remember" label="تذكرني على هذا الجهاز" />
    <button class="btn w-full">{{ __('دخول') }}</button>
</form>
@endsection

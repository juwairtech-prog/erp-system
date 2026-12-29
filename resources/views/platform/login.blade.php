@extends('layouts.guest')
@section('title', __('بوابة مزود النظام'))
@section('content')
<form method="post" action="{{ route('platform.login') }}" class="card p-6 space-y-5">
    @csrf
    <x-input name="username" label="اسم المستخدم" required autofocus autocomplete="username" dir="ltr" />
    <x-input name="password" label="كلمة المرور" type="password" required autocomplete="current-password" dir="ltr" />
    <button class="btn w-full">{{ __('دخول') }}</button>
</form>
<p class="mt-5 text-muted">{{ __('لمزود النظام فقط. موظفو الشركات يدخلون من رابط شركتهم.') }} <a class="link" href="{{ route('platform.setup') }}">{{ __('نسيت كلمة المرور') }}</a></p>
@endsection

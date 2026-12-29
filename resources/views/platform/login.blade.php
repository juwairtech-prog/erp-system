@extends('layouts.guest')
@section('title', __('لوحة الاشتراكات'))
@section('content')
<form method="post" action="{{ route('platform.login') }}" class="card p-6 space-y-5">
    @csrf
    <x-input name="username" label="اسم المستخدم" required autofocus autocomplete="username" dir="ltr" />
    <x-input name="password" label="كلمة المرور" type="password" required autocomplete="current-password" dir="ltr" />
    <button class="btn w-full">{{ __('دخول') }}</button>
</form>
@endsection

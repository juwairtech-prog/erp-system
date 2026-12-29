@extends('layouts.guest')
@section('title', __('الدخول إلى شركتك'))
@section('content')
<form method="post" action="{{ route('company.choose') }}" class="card p-6 space-y-5">
    @csrf
    <x-input name="code" label="رمز الشركة" required autofocus dir="ltr" autocapitalize="none" hint="تجده في رابط الدخول الذي وصلك." />
    <button class="btn w-full">{{ __('متابعة') }}</button>
</form>
@endsection

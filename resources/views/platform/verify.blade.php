@extends('layouts.guest')
@section('title', __('رمز التحقق'))
@section('content')
<p class="mb-5">{{ __('افتح تطبيق المصادقة في هاتفك، واكتب الرمز الظاهر بجانب Jwertech.') }}</p>
<form method="post" action="{{ route('platform.verify') }}" class="space-y-5">
    @csrf
    <x-input name="code" label="الرمز" required autofocus dir="ltr" autocomplete="one-time-code" maxlength="20" hint="فقدت الهاتف؟ اكتب أحد رموز الاستعادة." />
    <button class="btn w-full">{{ __('دخول') }}</button>
</form>
<p class="mt-5"><a class="link" href="{{ route('platform.login') }}">{{ __('الرجوع إلى الدخول') }}</a></p>
@endsection

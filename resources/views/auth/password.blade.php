@extends('layouts.app')
@section('title', __('تغيير كلمة المرور'))
@section('content')
@if (auth()->user()->must_change_password)
    <p class="mb-5">{{ __('كلمة مرورك الحالية مؤقتة. اختر كلمة مرور خاصة بك للمتابعة.') }}</p>
@endif
<form method="post" action="{{ route('password.update') }}" class="card p-6 space-y-5 max-w-lg">
    @csrf @method('put')
    <x-input name="current_password" label="كلمة المرور الحالية" type="password" required autocomplete="current-password" dir="ltr" />
    <x-input name="password" label="كلمة المرور الجديدة" type="password" required autocomplete="new-password" dir="ltr" hint="8 أحرف على الأقل، وفيها حروف وأرقام." />
    <x-input name="password_confirmation" label="تأكيد كلمة المرور الجديدة" type="password" required autocomplete="new-password" dir="ltr" />
    <button class="btn">{{ __('حفظ كلمة المرور') }}</button>
</form>
@endsection

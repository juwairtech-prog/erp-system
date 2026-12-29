@extends('platform.layout')
@section('title', __('حسابي وبيانات التواصل'))
@section('content')
<div class="grid lg:grid-cols-2 gap-6 items-start">
<form method="post" action="{{ route('platform.support') }}" class="card p-6 space-y-5">@csrf @method('put')
    <h2>{{ __('بيانات تظهر للشركات') }}</h2>
    <x-input name="provider_name" label="اسم المزود" :value="$settings['provider_name'] ?? ''" />
    <x-input name="support" label="بيانات التواصل معك" :value="$settings['support'] ?? ''" hint="تظهر للشركة عند توقف اشتراكها أو قرب انتهائه. مثال: للتجديد واتساب 05xxxxxxxx" />
    <button class="btn">{{ __('حفظ') }}</button>
</form>
<form method="post" action="{{ route('platform.account') }}" class="card p-6 space-y-5">@csrf @method('put')
    <h2>{{ __('بيانات الدخول') }}</h2>
    <x-input name="username" label="اسم المستخدم" :value="$admin->username" required dir="ltr" autocomplete="off" />
    <x-input name="password" label="كلمة مرور جديدة" type="password" dir="ltr" autocomplete="new-password" hint="اتركها فارغة إن لم ترد تغييرها." />
    <x-input name="password_confirmation" label="تأكيد كلمة المرور" type="password" dir="ltr" autocomplete="new-password" />
    <x-input name="current_password" label="كلمة المرور الحالية" type="password" required dir="ltr" autocomplete="current-password" />
    <button class="btn">{{ __('حفظ') }}</button>
</form>
</div>
@endsection

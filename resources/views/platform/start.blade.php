@extends('layouts.app')
@section('title', __('لوحة الاشتراكات'))
@section('content')
<p class="mb-5 max-w-xl">{{ __('من هذه اللوحة تبيع النظام لشركات أخرى باشتراك، وتجدده أو توقفه. كل شركة لها قاعدة بيانات مستقلة. ولأنها تتحكم في كل الشركات، لها حساب دخول منفصل عن حسابك هنا.') }}</p>
@if ($admin)<p class="mb-6"><a class="btn" href="{{ route('platform.home') }}">{{ __('فتح لوحة الاشتراكات') }}</a></p>@endif
<form method="post" action="{{ route('platform.start') }}" class="card p-6 max-w-lg space-y-5">
    @csrf <h2>{{ $admin ? __('تغيير بيانات الدخول إلى اللوحة') : __('إنشاء حساب اللوحة') }}</h2>
    <x-input name="username" label="اسم المستخدم للوحة" :value="$admin?->username" required dir="ltr" autocomplete="off" />
    <x-input name="password" label="كلمة مرور اللوحة" type="password" required dir="ltr" autocomplete="new-password" hint="10 أحرف على الأقل، وفيها حروف وأرقام. اجعلها مختلفة عن كلمة مرورك هنا." />
    <x-input name="password_confirmation" label="تأكيد كلمة مرور اللوحة" type="password" required dir="ltr" autocomplete="new-password" />
    <x-input name="current_password" label="كلمة مرورك الحالية في النظام" type="password" required dir="ltr" autocomplete="current-password" />
    <button class="btn">{{ __('حفظ') }}</button>
</form>
@endsection

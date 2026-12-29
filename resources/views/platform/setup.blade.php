@extends('layouts.guest')
@section('title', $exists ? __('استعادة حساب المزود') : __('إنشاء حساب المزود'))
@section('content')
<p class="mb-5">{{ __('هذه بوابة من يبيع النظام ويدير اشتراكات الشركات. لا علاقة لها بحسابات أي شركة.') }}</p>
<form method="post" action="{{ route('platform.setup') }}" class="space-y-5">
    @csrf
    <x-input name="setup_key" label="مفتاح الإعداد" type="password" required autocomplete="off" dir="ltr" hint="قيمة SETUP_KEY في إعدادات الخادم. يعرفها صاحب الخادم وحده." />
    <x-input name="username" label="اسم المستخدم للبوابة" required dir="ltr" autocomplete="off" />
    <x-input name="password" label="كلمة المرور" type="password" required dir="ltr" autocomplete="new-password" hint="10 أحرف على الأقل، وفيها حروف وأرقام." />
    <x-input name="password_confirmation" label="تأكيد كلمة المرور" type="password" required dir="ltr" autocomplete="new-password" />
    @if ($exists)<p class="text-muted">{{ __('الاستعادة توقف رمز التحقق أيضًا. فعّله من جديد بعد الدخول.') }}</p>@endif
    <button class="btn w-full">{{ __('حفظ') }}</button>
</form>
@endsection

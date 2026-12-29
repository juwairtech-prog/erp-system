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
<section class="card p-6 space-y-5" id="two-factor">
    <div class="flex flex-wrap items-baseline justify-between gap-3"><h2>{{ __('رمز التحقق الثاني') }}</h2><strong class="{{ $admin->hasTwoFactor() ? 'text-teal-800' : 'text-amber-800' }}">{{ $admin->hasTwoFactor() ? __('مفعّل') : __('غير مفعّل') }}</strong></div>
    @if (session('recovery'))
    <div class="rounded-md border border-amber-300 bg-amber-50 p-4 text-amber-900"><p class="mb-3 font-semibold">{{ __('رموز الاستعادة. تظهر هذه المرة فقط، فاحفظها خارج هاتفك:') }}</p><p dir="ltr" class="grid grid-cols-2 gap-x-6 gap-y-1 font-mono text-lg">@foreach (session('recovery') as $c)<span>{{ $c }}</span>@endforeach</p><p class="mt-3">{{ __('كل رمز يفتح الحساب مرة واحدة إن فقدت الهاتف.') }}</p></div>
    @endif
    @if ($admin->hasTwoFactor())
    <form method="post" action="{{ route('platform.two-factor') }}" class="space-y-5">@csrf @method('delete')
        <x-input name="two_factor_password" label="كلمة المرور الحالية" type="password" required dir="ltr" autocomplete="current-password" /><x-input name="code" label="الرمز" required dir="ltr" autocomplete="one-time-code" /><button class="btn-danger">{{ __('إيقاف رمز التحقق') }}</button></form>
    @elseif ($secret = $admin->twoFactorSecret())
    <ol class="list-decimal ps-5 space-y-3"><li>{{ __('نزّل Google Authenticator أو أي تطبيق مصادقة.') }}</li><li>{{ __('امسح الرمز، أو اكتب المفتاح تحته في التطبيق.') }}<img src="{{ App\Modules\Platform\Services\TwoFactor::qr($admin, $secret) }}" alt="{{ __('رمز QR للتطبيق') }}" class="my-3 size-48"><bdi dir="ltr" class="block break-all font-mono">{{ trim(chunk_split($secret, 4, ' ')) }}</bdi></li><li>{{ __('اكتب الرمز الذي يظهر في التطبيق.') }}</li></ol>
    <form method="post" action="{{ route('platform.two-factor') }}" class="space-y-5">@csrf @method('put')<x-input name="code" label="الرمز" required dir="ltr" autocomplete="one-time-code" inputmode="numeric" /><button class="btn">{{ __('تأكيد التفعيل') }}</button></form>
    @else
    <p class="text-muted">{{ __('رقم متغير من هاتفك يُطلب بعد كلمة المرور. من عرف كلمة مرورك وحدها لا يدخل.') }}</p>
    <form method="post" action="{{ route('platform.two-factor') }}" class="space-y-5">@csrf<x-input name="two_factor_password" label="كلمة المرور الحالية" type="password" required dir="ltr" autocomplete="current-password" /><button class="btn">{{ __('تفعيل') }}</button></form>
    @endif
</section>
</div>
@endsection

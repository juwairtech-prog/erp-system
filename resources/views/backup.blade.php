@extends('layouts.app')
@section('title', __('النسخ الاحتياطي'))
@section('content')
<div class="card p-6 max-w-lg">
    <p class="mb-2">{{ __('نزّل نسخة كاملة من بيانات النظام، واحفظها خارج الخادم: على جهازك أو قرص خارجي.') }}</p>
    <p class="mb-5">{{ __('آخر نسخة:') }} <strong>@if ($last)<bdi dir="ltr" class="num">{{ $last }}</bdi>@else {{ __('لم تُنزَّل أي نسخة بعد') }} @endif</strong></p>
    <form method="post" action="{{ route('backup.download') }}" class="space-y-5" data-download>
        @csrf
        <x-input name="current_password" label="كلمة المرور الحالية" type="password" required autocomplete="current-password" hint="الملف يحوي كل بيانات الشركة، فلا تشاركه." />
        <button class="btn">{{ __('تنزيل نسخة الآن') }}</button>
    </form>
    <p class="mt-5 text-muted">{{ __('نزّل نسخة كل يوم عمل. الاستعادة تتم من الخادم، لأنها تستبدل البيانات الحالية كلها.') }}</p>
</div>
@endsection

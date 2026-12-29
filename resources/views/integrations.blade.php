@extends('layouts.app')
@section('title', __('التكاملات'))
@section('content')
@php($v = fn ($k) => $s[$k] ?? '')
@php($kept = fn ($k) => $saved[$k] ? __('محفوظة. اتركها فارغة إن لم ترد تغييرها.') : null)
<div class="space-y-6 max-w-4xl">
<section class="card p-6" id="mail">
    <h2 class="mb-1">{{ __('البريد الإلكتروني') }}</h2><p class="mb-5 text-muted">{{ __('لإرسال الخطابات والتنبيهات باسم الشركة. إن كان خادم النظام يمنع منافذ البريد فاختر Resend أو Brevo.') }}</p>
    <form method="post" action="{{ route('integrations.update', 'mail') }}" class="grid sm:grid-cols-2 lg:grid-cols-3 gap-5" data-switch="mail_driver">@csrf @method('put')
        <x-select name="mail_driver" label="طريقة الإرسال" :options="App\Modules\Core\Services\Mailer::DRIVERS" :value="$v('mail_driver') ?: 'off'" />
        <div data-for="smtp resend brevo"><x-input name="mail_from" label="بريد المرسل" type="email" :value="$v('mail_from')" required dir="ltr" /></div>
        <div data-for="smtp resend brevo"><x-input name="mail_from_name" label="اسم المرسل" :value="$v('mail_from_name')" /></div>
        <div data-for="smtp"><x-input name="mail_host" label="خادم البريد" :value="$v('mail_host')" required dir="ltr" placeholder="smtp.example.com" /></div>
        <div data-for="smtp"><x-select name="mail_port" label="المنفذ" :options="['587' => '587', '465' => '465', '2525' => '2525', '25' => '25']" :value="$v('mail_port') ?: '587'" /></div>
        <div data-for="smtp"><x-input name="mail_username" label="اسم مستخدم البريد" :value="$v('mail_username')" dir="ltr" autocomplete="off" /></div>
        <div data-for="smtp resend brevo"><x-input name="mail_secret" label="كلمة مرور البريد أو مفتاح الخدمة" type="password" dir="ltr" autocomplete="new-password" :hint="$kept('mail_secret')" /></div>
        <div class="sm:col-span-2 lg:col-span-3"><button class="btn">{{ __('حفظ البريد') }}</button></div>
    </form>
    @if ($v('mail_driver') && $v('mail_driver') !== 'off')<form method="post" action="{{ route('integrations.test', 'mail') }}" class="mt-5 pt-5 border-t border-line flex flex-wrap items-end gap-3">@csrf<div class="min-w-64"><x-input name="to" label="أرسل رسالة تجربة إلى" type="email" required dir="ltr" /></div><button class="btn-quiet">{{ __('تجربة الإرسال') }}</button></form>@endif
</section>
<section class="card p-6" id="storage">
    <h2 class="mb-1">{{ __('مكان حفظ المرفقات') }}</h2><p class="mb-5 text-muted">{{ __('الشعار ومرفقات الرسائل. يمكنك تغيير المكان لاحقًا ونقل الملفات السابقة إليه.') }}</p>
    <form method="post" action="{{ route('integrations.update', 'storage') }}" class="grid sm:grid-cols-2 lg:grid-cols-3 gap-5" data-switch="storage_disk">@csrf @method('put')
        <x-select name="storage_disk" label="المكان" :options="$disks" :value="$disk" />
        <div data-for="webdav" class="sm:col-span-2"><x-input name="webdav_url" label="عنوان المجلد" type="url" :value="$v('webdav_url')" required dir="ltr" placeholder="https://files.example.com/remote.php/dav/files/user/erp" hint="من Nextcloud أو Synology أو أي خادم يدعم WebDAV." /></div>
        <div data-for="webdav"><x-input name="webdav_user" label="اسم المستخدم" :value="$v('webdav_user')" dir="ltr" autocomplete="off" /></div>
        <div data-for="webdav"><x-input name="webdav_password" label="كلمة المرور" type="password" dir="ltr" autocomplete="new-password" :hint="$kept('webdav_password')" /></div>
        <div data-for="s3"><x-input name="s3_endpoint" label="عنوان الخدمة" type="url" :value="$v('s3_endpoint')" required dir="ltr" placeholder="https://s3.example.com" /></div>
        <div data-for="s3"><x-input name="s3_bucket" label="اسم الحاوية (Bucket)" :value="$v('s3_bucket')" required dir="ltr" /></div>
        <div data-for="s3"><x-input name="s3_region" label="المنطقة" :value="$v('s3_region')" dir="ltr" placeholder="auto" /></div>
        <div data-for="s3"><x-input name="s3_key" label="معرّف المفتاح" :value="$v('s3_key')" dir="ltr" autocomplete="off" /></div>
        <div data-for="s3"><x-input name="s3_secret" label="المفتاح السري" type="password" dir="ltr" autocomplete="new-password" :hint="$kept('s3_secret')" /></div>
        <div class="sm:col-span-2 lg:col-span-3"><button class="btn">{{ __('حفظ المكان') }}</button></div>
    </form>
    @if ($disk !== 'database' || $elsewhere)<div class="mt-5 pt-5 border-t border-line flex flex-wrap items-center gap-3">
        @if ($disk !== 'database')<form method="post" action="{{ route('integrations.test', 'storage') }}">@csrf<button class="btn-quiet">{{ __('تجربة الاتصال') }}</button></form>@endif
        @if ($elsewhere)<form method="post" action="{{ route('integrations.move') }}">@csrf<button class="btn-quiet">{{ __('نقل الملفات السابقة إلى هنا') }}</button></form><p class="text-muted">{{ __('ملفات في مكان آخر:') }} <strong class="num">{{ $elsewhere }}</strong></p>@endif
    </div>@endif
</section>
<section class="card p-6" id="assistant">
    <h2 class="mb-1">{{ __('المساعد الذكي') }}</h2><p class="mb-5 text-muted">{{ __('يجيب من دليل النظام دون إنترنت في كل الأحوال. النموذج اللغوي يحسّن الصياغة، ولا يصل إلى حسابات الشركة ولا إلى قاعدة بياناتها.') }}</p>
    <form method="post" action="{{ route('integrations.update', 'assistant') }}" class="grid sm:grid-cols-2 gap-5" data-switch="assistant_engine">@csrf @method('put')
        <div class="sm:col-span-2"><x-select name="assistant_engine" label="طريقة العمل" :options="$engines" :value="$engine" /></div>
        <div data-for="device" class="sm:col-span-2"><x-select name="assistant_model" label="النموذج" :options="App\Modules\Office\Services\Assistant::DEVICE_MODELS" :value="$v('assistant_model')" hint="يُنزّل مرة واحدة من موقع النموذج إلى متصفح كل مستخدم يشغّله، ثم يعمل داخل جهازه ولا يرسل أسئلته إلى أحد. يحتاج إلى Chrome أو Edge وكرت شاشة مناسب." /></div>
        <div data-for="server"><x-input name="assistant_url" label="عنوان النموذج" type="url" :value="$v('assistant_url')" required dir="ltr" placeholder="https://ai.example.com/v1" hint="عنوان Ollama أو أي خادم متوافق معه، وينتهي عادة بـ /v1" /></div>
        <div data-for="server"><x-input name="assistant_server_model" label="اسم النموذج" :value="$v('assistant_server_model')" required dir="ltr" placeholder="qwen3:8b" /></div>
        <div data-for="server"><x-input name="assistant_key" label="مفتاح الخادم" type="password" dir="ltr" autocomplete="new-password" :hint="$kept('assistant_key')" /></div>
        <p data-for="server" class="sm:col-span-2 text-muted">{{ __('الأسئلة ونصوص الخطابات تُرسل إلى هذا العنوان. استخدم خادمًا تملكه الشركة حتى لا تخرج إلى جهة أخرى.') }}</p>
        <div class="sm:col-span-2 flex flex-wrap gap-3"><button class="btn">{{ __('حفظ المساعد') }}</button><a class="btn-quiet" href="{{ route('templates.index') }}">{{ __('قوالب ومهارات المساعد') }}</a></div>
    </form>
    @if ($engine === 'server')<form method="post" action="{{ route('integrations.test', 'assistant') }}" class="mt-5 pt-5 border-t border-line">@csrf<button class="btn-quiet">{{ __('تجربة الاتصال') }}</button></form>@endif
</section>
</div>
<script>
    // تظهر حقول الاختيار الحالي فقط، والمخفي لا يُطلب ولا يُرسل
    document.querySelectorAll('[data-switch]').forEach(f => {
        const pick = f.elements[f.dataset.switch];
        const sync = () => f.querySelectorAll('[data-for]').forEach(d => { d.hidden = !d.dataset.for.split(' ').includes(pick.value); d.querySelectorAll('input,select').forEach(i => i.disabled = d.hidden); });
        pick.addEventListener('change', sync); sync();
    });
</script>
@endsection

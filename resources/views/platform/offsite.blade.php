@extends('platform.layout')
@section('title', __('النسخ خارج الخادم'))
@section('content')
@php($kept = fn ($k) => filled($s[$k]) ? __('محفوظة. اتركها فارغة إن لم ترد تغييرها.') : null)
<div class="max-w-4xl space-y-6">
<p class="text-muted">{{ __('نسخة مشفرة لكل الشركات ومرفقاتها كل ليلة في مكان لا يتبع هذا الخادم. فإن تعطل الخادم أو أُغلق حسابه بقيت البيانات عندك.') }}</p>
<section class="card p-6"><form method="post" action="{{ route('platform.offsite') }}" class="grid sm:grid-cols-2 lg:grid-cols-3 gap-5" data-switch="disk">@csrf @method('put')
    <x-select name="disk" label="المكان" :options="['off' => __('متوقف'), 's3' => 'تخزين سحابي (S3)', 'webdav' => 'خادم ملفات الشركة (WebDAV)']" :value="$s['disk'] ?: 'off'" />
    <div data-for="s3"><x-input name="s3_endpoint" label="عنوان الخدمة" type="url" :value="$s['s3_endpoint']" required dir="ltr" placeholder="https://s3.example.com" /></div>
    <div data-for="s3"><x-input name="s3_bucket" label="اسم الحاوية (Bucket)" :value="$s['s3_bucket']" required dir="ltr" /></div>
    <div data-for="s3"><x-input name="s3_region" label="المنطقة" :value="$s['s3_region']" dir="ltr" placeholder="auto" /></div>
    <div data-for="s3"><x-input name="s3_key" label="معرّف المفتاح" :value="$s['s3_key']" required dir="ltr" autocomplete="off" /></div>
    <div data-for="s3"><x-input name="s3_secret" label="المفتاح السري" type="password" dir="ltr" autocomplete="new-password" :hint="$kept('s3_secret')" /></div>
    <div data-for="webdav" class="sm:col-span-2"><x-input name="webdav_url" label="عنوان المجلد" type="url" :value="$s['webdav_url']" required dir="ltr" placeholder="https://files.example.com/remote.php/dav/files/user/erp" /></div>
    <div data-for="webdav"><x-input name="webdav_user" label="اسم المستخدم" :value="$s['webdav_user']" dir="ltr" autocomplete="off" /></div>
    <div data-for="webdav"><x-input name="webdav_password" label="كلمة المرور" type="password" dir="ltr" autocomplete="new-password" :hint="$kept('webdav_password')" /></div>
    <div data-for="s3 webdav"><x-input name="keep" label="عدد النسخ المحفوظة" type="number" min="3" max="90" :value="$s['keep'] ?: 14" required /></div>
    <div data-for="s3 webdav" class="sm:col-span-2 lg:col-span-3 grid sm:grid-cols-2 gap-5 border-t border-line pt-5"><x-input name="password" label="كلمة مرور التشفير" type="password" dir="ltr" autocomplete="new-password" :hint="$kept('password') ?? __('12 حرفًا على الأقل.')" /><x-input name="password_confirmation" label="تأكيد كلمة المرور" type="password" dir="ltr" autocomplete="new-password" />
        <p class="sm:col-span-2 font-semibold text-amber-800">{{ __('احفظ كلمة التشفير خارج هذا الخادم. من دونها لا تُفتح النسخ، ولا يستطيع أحد استعادتها لك. وإن غيّرتها فاحتفظ بالقديمة للنسخ السابقة.') }}</p></div>
    <div class="sm:col-span-2 lg:col-span-3"><button class="btn">{{ __('حفظ') }}</button></div></form>
    @if ($ready)<div class="mt-5 pt-5 border-t border-line flex flex-wrap gap-3"><form method="post" action="{{ route('platform.offsite.test') }}">@csrf<button class="btn-quiet">{{ __('تجربة الاتصال') }}</button></form><form method="post" action="{{ route('platform.offsite.run') }}">@csrf<button class="btn-quiet">{{ __('انسخ الآن') }}</button></form></div>@endif
</section>
<section class="card p-6"><h2>{{ __('نقل النظام إلى استضافة أخرى') }}</h2>
    <p class="mt-2 text-muted">{{ __('ملف واحد فيه كل الشركات والاشتراكات والمرفقات ومفتاح النظام. يستورده النظام على الاستضافة الجديدة كما هو.') }}</p>
    <form method="post" action="{{ route('platform.offsite.export') }}" data-download class="mt-4 grid sm:grid-cols-3 gap-5">@csrf
        <x-input name="current_password" label="كلمة مرور حسابك" type="password" required dir="ltr" autocomplete="current-password" />
        <x-input name="file_password" label="كلمة مرور للملف" type="password" required minlength="12" dir="ltr" autocomplete="new-password" :hint="__('12 حرفًا على الأقل.')" />
        <x-input name="file_password_confirmation" label="تأكيد كلمة مرور الملف" type="password" required dir="ltr" autocomplete="new-password" />
        <p class="sm:col-span-3 font-semibold text-amber-800">{{ __('من يملك الملف وكلمة مروره يفتح كل بيانات الشركات، فلا ترسله إلى أحد. ومن دون كلمة المرور لا يمكن فتحه.') }}</p>
        <div class="sm:col-span-3"><button class="btn">{{ __('تنزيل النظام كاملًا') }}</button></div></form></section>
<section class="card overflow-x-auto"><h2 class="px-4 pt-4 pb-2">{{ __('آخر النسخ') }}</h2><table class="table"><thead><tr><th>{{ __('التاريخ') }}</th><th>{{ __('القواعد') }}</th><th>{{ __('الحجم') }}</th><th>{{ __('الحالة') }}</th></tr></thead><tbody>
@forelse ($runs as $r)<tr><td><bdi dir="ltr" class="num">{{ substr($r->created_at, 0, 16) }}</bdi></td><td class="num">{{ count(json_decode($r->paths, true)) }}</td><td><bdi dir="ltr" class="num">{{ number_format($r->size / 1048576, 2) }} MB</bdi></td><td>@if ($r->error)<span class="text-red-700">{{ __('لم تكتمل') }}</span> <bdi dir="ltr" class="block text-sm text-muted break-words">{{ $r->error }}</bdi>@else<span class="text-emerald-800">{{ __('نجحت') }}</span>@endif</td></tr>
@empty<tr><td colspan="4" class="text-muted">{{ __('لا توجد نسخ بعد.') }}</td></tr>@endforelse</tbody></table>@if ($files)<p class="px-4 pb-4 text-sm text-muted">{{ __('المرفقات المحفوظة خارج الخادم: :v1', ['v1' => $files]) }}</p>@endif</section>
<details class="card p-5"><summary class="cursor-pointer font-semibold text-accent">{{ __('كيف أستعيد نسخة؟') }}</summary><ol class="mt-3 list-decimal ps-5 space-y-2"><li>{{ __('نزّل ملف الشركة من مكان التخزين.') }}</li><li>{{ __('فك تشفيره بهذا الأمر على أي جهاز، واكتب كلمة التشفير عند طلبها:') }}<pre dir="ltr" class="mt-1 overflow-x-auto rounded-md bg-canvas p-3 text-sm">openssl enc -d -aes-256-cbc -pbkdf2 -iter 200000 -md sha256 -in main.sql.gz.enc -out main.sql.gz</pre></li><li>{{ __('أعدها إلى النظام على الخادم:') }}<pre dir="ltr" class="mt-1 overflow-x-auto rounded-md bg-canvas p-3 text-sm">php artisan erp:restore main.sql.gz --company=main</pre></li></ol></details>
</div>
<script>
    document.querySelectorAll('[data-switch]').forEach(f => { const pick = f.elements[f.dataset.switch]; const sync = () => f.querySelectorAll('[data-for]').forEach(d => { d.hidden = !d.dataset.for.split(' ').includes(pick.value); d.querySelectorAll('input').forEach(i => i.disabled = d.hidden); }); pick.addEventListener('change', sync); sync(); });
</script>
@endsection

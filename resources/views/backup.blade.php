@extends('layouts.app')
@section('title', __('النسخ الاحتياطي'))
@section('content')
<p class="mb-5">{{ __('آخر نسخة:') }} <strong>@if ($last)<bdi dir="ltr" class="num">{{ $last }}</bdi>@else {{ __('لا توجد نسخة بعد') }} @endif</strong>. {{ __('كل نسخة تشمل بيانات الشركة بجميع فروعها.') }}</p>
<div class="grid lg:grid-cols-3 gap-6 items-start">
<section class="card p-6 space-y-4">
    <h2>{{ __('تلقائيًا إلى هذا الكمبيوتر') }}</h2>
    <p class="text-muted">{{ __('اختر مجلدًا مرة واحدة. يُحفظ فيه ملف كل يوم عند فتح النظام من هذا المتصفح. يمكن اختيار مجلد على شبكة الشركة أو قرص خارجي.') }}</p>
    <p id="dir-state" role="status" class="font-semibold"></p>
    <form id="dir-form" class="space-y-4" data-download><x-input name="device_password" label="كلمة المرور الحالية" type="password" required autocomplete="current-password" /><button class="btn">{{ __('اختيار المجلد') }}</button></form>
    <div id="dir-actions" class="flex flex-wrap gap-3" hidden><button type="button" class="btn-quiet" id="dir-now">{{ __('انسخ الآن') }}</button><button type="button" class="btn-danger" id="dir-off">{{ __('إيقاف') }}</button></div>
    <p id="dir-none" class="text-amber-800" hidden>{{ __('هذه الميزة تعمل في Chrome أو Edge على الكمبيوتر. استخدم التنزيل اليدوي هنا.') }}</p>
</section>
<section class="card p-6 space-y-4">
    <h2>{{ __('تلقائيًا إلى خادم') }}</h2>
    @if ($targets)
    <p class="text-muted">{{ __('نسخة كل ليلة، حتى لو لم يفتح أحد النظام.') }}</p>
    <form method="post" action="{{ route('backup.update') }}" class="space-y-4">@csrf @method('put')
        <x-select name="target" label="المكان" :required="false" :options="['' => __('متوقف')] + $targets" :value="$target" hint="خادم الشركة والتخزين السحابي يُضبطان في التكاملات." />
        <x-input name="keep" label="عدد النسخ المحفوظة" :value="$keep" required inputmode="numeric" dir="ltr" />
        <button class="btn">{{ __('حفظ') }}</button>
    </form>
    @if ($target)<form method="post" action="{{ route('backup.run') }}">@csrf<button class="btn-quiet">{{ __('انسخ الآن') }}</button></form>@endif
    @endif
    @can('settings.manage')<p><a class="link" href="{{ route('integrations') }}#storage">{{ __('ضبط خادم الشركة أو التخزين السحابي') }}</a></p>@endcan
</section>
<section class="card p-6 space-y-4">
    <h2>{{ __('تنزيل يدوي') }}</h2>
    <form method="post" action="{{ route('backup.download') }}" class="space-y-4" data-download>
        @csrf
        <x-input name="current_password" label="كلمة المرور الحالية" type="password" required autocomplete="current-password" hint="الملف يحوي كل بيانات الشركة، فلا تشاركه." />
        <button class="btn">{{ __('تنزيل نسخة الآن') }}</button>
    </form>
</section>
</div>
@if ($runs->isNotEmpty())
<section class="card mt-6 overflow-x-auto"><h2 class="px-4 pt-4 pb-2">{{ __('النسخ على الخادم') }}</h2><table class="table"><thead><tr><th>{{ __('الوقت') }}</th><th>{{ __('المكان') }}</th><th>{{ __('الحجم') }}</th><th>{{ __('النتيجة') }}</th><th></th></tr></thead><tbody>
@foreach ($runs as $r)<tr><td class="whitespace-nowrap"><bdi dir="ltr" class="num">{{ substr($r->created_at, 0, 16) }}</bdi></td><td>{{ __(App\Modules\Core\Services\Storage::DISKS[$r->disk]) }}</td><td class="num">@if ($r->size){{ number_format($r->size / 1024) }} KB @endif</td><td>@if ($r->error)<span class="text-red-700">{{ __('لم تنجح') }}</span> <bdi class="text-sm text-muted">{{ $r->error }}</bdi>@else<span class="text-teal-800">{{ __('سليمة') }}</span>@endif</td>
<td>@unless ($r->error)<details><summary class="link cursor-pointer">{{ __('تنزيل') }}</summary><form method="post" action="{{ route('backup.stored', $r->id) }}" class="mt-2 flex gap-2" data-download>@csrf<label class="sr-only" for="p{{ $r->id }}">{{ __('كلمة المرور الحالية') }}</label><input class="field" type="password" id="p{{ $r->id }}" name="current_password" required placeholder="{{ __('كلمة المرور') }}" autocomplete="current-password"><button class="btn-quiet">{{ __('تنزيل') }}</button></form></details>@endunless</td></tr>@endforeach
</tbody></table></section>
@endif
<p class="mt-5 text-muted">{{ __('الاستعادة تستبدل البيانات الحالية كلها، فينفذها مزود النظام على الخادم من ملف النسخة.') }}</p>
<script type="module">
    const B = window.DeviceBackup, $ = (id) => document.getElementById(id);
    const show = async () => {
        const cfg = await B.config();
        $('dir-none').hidden = B.supported; $('dir-form').hidden = !B.supported || !!cfg; $('dir-actions').hidden = !cfg;
        $('dir-state').textContent = cfg ? {{ Js::from(__('المجلد:')) }} + ' ' + cfg.dir.name + (cfg.last ? '، ' + {{ Js::from(__('آخر نسخة:')) }} + ' ' + cfg.last : '') : '';
    };
    const run = async (work) => { try { await work(); } catch (e) { if (e.name !== 'AbortError') $('dir-state').textContent = e.message; return; } await show(); };
    $('dir-form').addEventListener('submit', (e) => { e.preventDefault(); run(async () => {
        const dir = await showDirectoryPicker({ id: 'erp-backup', mode: 'readwrite' });
        await B.connect(dir, $('device_password').value); await B.save(true); $('device_password').value = '';
    }); });
    $('dir-now').addEventListener('click', () => run(() => B.save(true)));
    $('dir-off').addEventListener('click', () => run(() => B.forget()));
    show();
</script>
@endsection

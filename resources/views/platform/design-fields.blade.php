{{-- حقول التصميم مع معاينة حية. تُستخدم عند إنشاء الشركة وفي صفحة تصميمها --}}
@php($o = App\Modules\Platform\Support\Design::OPTIONS)
@php($fonts = App\Modules\Platform\Support\Design::fonts())
@foreach (array_keys($fonts) as $f){!! '<style>'.App\Modules\Platform\Support\Design::face($f).'</style>' !!}@endforeach
<div class="grid lg:grid-cols-[minmax(0,1fr)_20rem] gap-6 items-start" id="design">
<div class="space-y-6">
    <div><p class="mb-2 font-semibold">{{ __('ابدأ من قالب') }}</p><div class="flex flex-wrap gap-3">@foreach ($templates as $key => [$name, $t])<button type="button" class="btn-quiet px-3! gap-3" data-template="{{ json_encode($t) }}"><span class="flex overflow-hidden rounded border border-line" aria-hidden="true"><span class="size-6" style="background: {{ $t['side'] }}"></span><span class="size-6" style="background: {{ $t['brand'] }}"></span></span>{{ __($name) }}</button>@endforeach</div></div>
    <div class="grid sm:grid-cols-2 gap-5">
        @foreach (['brand' => 'لون الأزرار والروابط', 'side' => 'لون القائمة الجانبية'] as $k => $label)<div><label class="mb-1.5 block font-semibold" for="{{ $k }}">{{ __($label) }}</label><input type="color" class="field p-1! w-28!" id="{{ $k }}" name="{{ $k }}" value="{{ old($k, $design[$k]) }}">@error($k)<p class="mt-1.5 text-sm text-red-700">{{ $message }}</p>@enderror</div>@endforeach
        <x-select name="font" label="الخط" :options="$fonts" :value="old('font', $design['font'])" hint="للشاشات والمستندات المطبوعة منها. ملفات PDF للخطابات لها خطها الخاص." />
        <x-select name="corners" label="الزوايا" :options="$o['corners']" :value="old('corners', $design['corners'])" />
        <x-select name="density" label="المسافات" :options="$o['density']" :value="old('density', $design['density'])" />
        <x-select name="theme" label="الوضع عند أول فتح" :options="$o['theme']" :value="old('theme', $design['theme'])" hint="ويستطيع كل مستخدم تبديله لنفسه." />
        <x-select name="login" label="صفحة الدخول" :options="$o['login']" :value="old('login', $design['login'])" />
        <x-select name="card" label="بطاقة الموظف" :options="$o['card']" :value="old('card', $design['card'])" />
        <x-select name="document" label="الفواتير والمستندات المطبوعة" :options="$o['document']" :value="old('document', $design['document'])" />
    </div>
</div>
<div class="lg:sticky lg:top-4"><p class="mb-2 font-semibold">{{ __('معاينة') }}</p>
    <div id="look" class="overflow-hidden border border-line text-sm" style="background: #f3f5f8; color: #1f2937" aria-hidden="true"><div class="grid grid-cols-[6.5rem_minmax(0,1fr)] min-h-52">
        <div class="p-3 space-y-2" data-side><p class="font-bold">{{ $company->name ?: __('اسم الشركة') }}</p><p class="px-2 py-1" data-soft>{{ __('المبيعات') }}</p><p class="px-2">{{ __('المخزون') }}</p><p class="px-2">{{ __('التقارير') }}</p></div>
        <div class="p-3 space-y-3"><p class="text-base font-bold" data-head>{{ __('فواتير البيع') }}</p><div class="border p-3" data-box style="background: #fff; border-color: #d5dce6"><p>{{ __('فلتر زيت') }} <span class="num">160.00</span></p><p class="mt-1 underline" data-link>1-00042</p></div><span class="inline-block px-4 py-2 font-semibold" data-btn>{{ __('حفظ') }}</span></div></div></div>
    <p class="mt-2 text-sm text-muted">{{ __('يضبط النظام درجة اللون تلقائيًا إن كان النص غير واضح عليه.') }}</p></div>
</div>
<script>
(() => {
    const box = document.getElementById('design'), look = document.getElementById('look'), at = (n) => box.querySelector(`[name="${n}"]`), part = (n) => look.querySelectorAll(`[data-${n}]`);
    const rgb = (h) => [1, 3, 5].map((i) => parseInt(h.slice(i, i + 2), 16)), lum = (h) => { const [r, g, b] = rgb(h).map((v) => (v /= 255) <= .04045 ? v / 12.92 : ((v + .055) / 1.055) ** 2.4); return .2126 * r + .7152 * g + .0722 * b; };
    const dark = (h, limit) => { let c = h; for (let i = 1; i <= 20 && 1.05 / (lum(c) + .05) < limit; i++) c = '#' + rgb(h).map((v) => Math.round(v * (1 - i / 20)).toString(16).padStart(2, '0')).join(''); return c; };
    const on = (h) => 1.05 / (lum(h) + .05) >= 4.5 ? '#fff' : '#111827';
    const paint = () => {
        const b = at('brand').value, s = at('side').value, r = { sharp: '2px', normal: '7px', round: '14px' }[at('corners').value], light = lum(s) > .4;
        look.style.fontFamily = at('font').value + ', Plex, sans-serif'; look.style.borderRadius = r;
        part('side').forEach((e) => { e.style.background = s; e.style.color = light ? '#1f2937' : '#eef1f8'; }); part('soft').forEach((e) => { e.style.background = light ? 'rgb(15 23 42 / .08)' : 'rgb(255 255 255 / .16)'; e.style.borderRadius = r; });
        part('head').forEach((e) => e.style.color = dark(light ? b : s, 9)); part('link').forEach((e) => e.style.color = dark(b, 5)); part('box').forEach((e) => { e.style.borderRadius = r; e.style.padding = at('density').value === 'compact' ? '6px 10px' : '12px'; });
        part('btn').forEach((e) => { e.style.background = b; e.style.color = on(b); e.style.borderRadius = r; });
    };
    box.addEventListener('input', paint);
    box.querySelectorAll('[data-template]').forEach((t) => t.addEventListener('click', () => { for (const [k, v] of Object.entries(JSON.parse(t.dataset.template))) if (at(k)) at(k).value = v; paint(); }));
    paint();
})();
</script>

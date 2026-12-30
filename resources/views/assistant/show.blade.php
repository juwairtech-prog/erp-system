@extends('layouts.app')
@section('title', __('المساعد'))
@section('content')
<div class="max-w-3xl">
<p class="mb-3 text-muted">{{ __('يشرح لك النظام ويجهز طلباتك، ولا يصل إلى حسابات الشركة.') }}</p>
<details class="mb-4 rounded-md border border-line bg-surface px-4 py-2"><summary class="cursor-pointer min-h-8 font-semibold text-accent">{{ __('خصوصية أسئلتك') }}</summary><ul class="mt-2 mb-1 list-disc ps-5 space-y-1 text-muted">
    <li>{{ __('لا يحفظ النظام أسئلتك ولا الأجوبة، ولا تظهر في سجل العمليات، فلا تراها الإدارة ولا مدير النظام.') }}</li>
    <li>{{ __('الأسئلة الظاهرة هنا في هذه الصفحة وحدها، وتختفي عند إغلاقها أو عند الضغط على «مسح المحادثة».') }}</li>
    <li>@if ($engine === 'device'){{ __('النموذج يعمل داخل جهازك ولا يرسل سؤالك إلى أحد.') }}@elseif ($engine === 'server'){{ __('سؤالك يُرسل إلى خادم النموذج الذي اختارته شركتك، وقد يحتفظ ذلك الخادم بسجل خاص به. لا تكتب فيه أسرارًا.') }}@else{{ __('الجواب من دليل النظام ومما كتبته شركتك، ولا يُرسل سؤالك إلى أي خدمة خارجية.') }}@endif</li>
</ul></details>
@if ($engine === 'device')<div id="model" class="card p-4 mb-4 flex flex-wrap items-center gap-3"><p class="grow" role="status">{{ __('يجيب الآن من دليل النظام. شغّل النموذج ليصوغ الجواب، ويُنزّل مرة واحدة فقط.') }}</p><button type="button" class="btn-quiet">{{ __('تشغيل النموذج') }}</button></div>@endif
<div id="chat" class="space-y-4 mb-4" aria-live="polite"></div>
<p class="mb-4"><button type="button" id="clear" class="btn-quiet" hidden>{{ __('مسح المحادثة') }}</button></p>
<div id="ideas" class="mb-4 flex flex-wrap gap-2">@foreach (array_filter([$isEmployee ? __('جهز لي طلب إجازة') : null, $isEmployee ? __('أريد سلفة 1000') : null, $isEmployee ? __('كيف أعرف خصمياتي؟') : null, __('كيف أراسل قسمًا كاملًا؟'), auth()->user()->can('sales.invoice') ? __('كيف أسجل فاتورة بيع؟') : null, auth()->user()->can('hr.attendance') ? __('كيف أربط جهاز البصمة؟') : null]) as $idea)<button type="button" class="btn-quiet">{{ $idea }}</button>@endforeach</div>
<form id="ask" class="card p-4 flex gap-3" data-download><label class="sr-only" for="q">{{ __('سؤالك') }}</label><input class="field" id="q" maxlength="1000" required autocomplete="off" placeholder="{{ __('اكتب سؤالك أو طلبك') }}"><button class="btn">{{ __('إرسال') }}</button></form>
</div>
<script src="/js/assistant.js?v={{ filemtime(public_path('js/assistant.js')) }}"></script>
<script>
    const chat = document.getElementById('chat'), ask = document.getElementById('ask'), q = document.getElementById('q'), model = document.getElementById('model');
    const add = (text, mine) => { const d = document.createElement('div'); d.className = 'rounded-lg px-4 py-3 whitespace-pre-line leading-relaxed ' + (mine ? 'bg-ink text-white ms-10' : 'card me-10'); d.dir = 'auto'; d.textContent = text; chat.append(d); d.scrollIntoView({ block: 'nearest', behavior: 'smooth' }); return d; };
    const clear = document.getElementById('clear');
    clear.addEventListener('click', () => { chat.replaceChildren(); clear.hidden = true; q.value = ''; q.focus(); });
    const send = async (text) => {
        clear.hidden = false;
        add(text, true); const box = add({{ Js::from(__('لحظة…')) }}), btn = ask.querySelector('button'); btn.disabled = true;
        try {
            const r = await Assistant.post({{ Js::from(route('assistant.ask')) }}, { q: text });
            box.textContent = r.answer;
            if (r.messages && Assistant.ready()) { const t = await Assistant.generate(r.messages, (p) => { if (p) box.textContent = p; }); if (t) box.textContent = t; }
            if (r.notice) { const n = document.createElement('p'); n.className = 'mt-2 text-sm text-amber-800'; n.textContent = r.notice; box.append(n); }
            if (r.links?.length) { const p = document.createElement('p'); p.className = 'mt-3 flex flex-wrap gap-2'; r.links.forEach(([t, u]) => { const a = document.createElement('a'); a.className = 'btn-quiet'; a.href = u; a.textContent = t; p.append(a); }); box.append(p); }
            box.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
        } catch (e) { box.textContent = {{ Js::from(__('تعذر الرد الآن. حاول مرة أخرى.')) }}; }
        btn.disabled = false; q.focus();
    };
    ask.addEventListener('submit', (e) => { e.preventDefault(); const t = q.value.trim(); if (t) { q.value = ''; send(t); } });
    document.querySelectorAll('#ideas button').forEach(b => b.addEventListener('click', () => send(b.textContent)));
    model?.querySelector('button').addEventListener('click', async (e) => {
        const say = model.querySelector('p'); e.target.disabled = true;
        try {
            if (!await Assistant.supported()) throw new Error({{ Js::from(__('هذا الجهاز أو المتصفح لا يشغّل النموذج. جرّب Chrome أو Edge على كمبيوتر حديث.')) }});
            await Assistant.load({{ Js::from($model) }}, (p) => say.textContent = {{ Js::from(__('تحميل النموذج أول مرة:')) }} + ' ' + Math.round(p * 100) + '%');
            say.textContent = {{ Js::from(__('النموذج يعمل داخل جهازك. قد يخطئ، فراجع الجواب.')) }}; e.target.hidden = true;
        } catch (err) { say.textContent = err.message; e.target.disabled = false; }
    });
</script>
@endsection

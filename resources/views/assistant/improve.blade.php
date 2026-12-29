@if ($engine !== 'guide')
<p class="flex flex-wrap items-center gap-3" id="improve"><button type="button" class="btn-quiet">{{ __('تحسين الصياغة') }}</button><button type="button" class="btn-quiet" hidden data-undo>{{ __('رجوع إلى النص السابق') }}</button><span class="text-muted" role="status"></span></p>
<script src="/js/assistant.js?v={{ filemtime(public_path('js/assistant.js')) }}"></script>
<script>
    (() => {
        const box = document.getElementById('improve'), [go, undo] = box.querySelectorAll('button'), say = box.querySelector('span'), area = document.getElementById('body');
        let before = '';
        go.addEventListener('click', async () => {
            if (!area.value.trim()) return;
            before = area.value; go.disabled = true; say.textContent = {{ Js::from(__('تجري الصياغة…')) }};
            try {
                const r = await Assistant.post({{ Js::from(route('assistant.write')) }}, { text: before });
                if (r.messages) {
                    if (!await Assistant.supported()) throw new Error({{ Js::from(__('هذا الجهاز أو المتصفح لا يشغّل النموذج. جرّب Chrome أو Edge على كمبيوتر حديث.')) }});
                    await Assistant.load({{ Js::from(App\Modules\Core\Models\Setting::get('assistant_model')) }}, (p) => say.textContent = {{ Js::from(__('تحميل النموذج أول مرة:')) }} + ' ' + Math.round(p * 100) + '%');
                    say.textContent = {{ Js::from(__('تجري الصياغة…')) }};
                    r.answer = await Assistant.generate(r.messages, (t) => { if (t) area.value = t; });
                }
                if (!r.answer) throw new Error(r.notice || '');
                area.value = r.answer; area.dispatchEvent(new Event('input', { bubbles: true })); undo.hidden = false;
                say.textContent = {{ Js::from(__('راجع الأرقام والأسماء قبل الإرسال.')) }};
            } catch (e) { area.value = before; say.textContent = e.message || {{ Js::from(__('لم تنجح الصياغة.')) }}; }
            go.disabled = false;
        });
        undo.addEventListener('click', () => { area.value = before; undo.hidden = true; say.textContent = ''; });
    })();
</script>
@endif

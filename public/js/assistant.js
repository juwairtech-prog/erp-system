// المساعد: الجواب من دليل النظام أولًا. وإن فُعّل نموذج الجهاز صيغ الجواب داخل المتصفح، ولا يخرج منه شيء.
window.Assistant = (() => {
    let engine = null, loading = null;
    const token = () => document.querySelector('meta[name="csrf-token"]').content;
    const post = async (url, data) => {
        const r = await fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token() }, body: JSON.stringify(data) });
        const body = await r.json().catch(() => ({}));
        if (!r.ok) throw new Error(body.message || r.status);
        return body;
    };
    const supported = async () => !!(navigator.gpu && await navigator.gpu.requestAdapter().catch(() => null));
    const load = (model, onProgress) => loading ??= (async () => {
        const lib = await import('/vendor/web-llm.js');
        engine = await lib.CreateMLCEngine(model, { initProgressCallback: (p) => onProgress(p.progress) });
        return engine;
    })().catch((e) => { loading = null; throw e; });
    const generate = async (messages, onText) => {
        const stream = await engine.chat.completions.create({ messages, temperature: 0.3, max_tokens: 700, stream: true, extra_body: { enable_thinking: false } });
        let text = '';
        for await (const part of stream) {
            text += part.choices[0]?.delta?.content || '';
            onText(text.replace(/<think>[\s\S]*?(<\/think>|$)/g, '').trimStart());
        }
        return text.replace(/<think>[\s\S]*?<\/think>/g, '').trim();
    };
    return { post, supported, load, generate, ready: () => !!engine };
})();

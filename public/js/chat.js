// المحادثة المفتوحة: عرض وإرسال، وسؤال الخادم عن الجديد كل خمس ثوانٍ ما دامت الصفحة ظاهرة.
(() => {
    const log = document.getElementById('log'), form = document.getElementById('say'), base = log.dataset.room, W = window.chatWords;
    const older = document.getElementById('older'), none = document.getElementById('none'), fail = document.getElementById('fail');
    const seen = new Map();
    let last = 0, first = 0;
    const el = (tag, cls, text) => { const n = document.createElement(tag); if (cls) n.className = cls; if (text !== undefined) n.textContent = text; return n; };
    const call = async (url, options = {}) => {
        const r = await fetch(url, { credentials: 'same-origin', ...options, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content } });
        // انتهت الجلسة: صفحة الدخول
        if (r.status === 401 || r.status === 419) { location.reload(); throw new Error(''); }
        const body = await r.json().catch(() => ({}));
        if (!r.ok) throw new Error(r.status < 500 && body.message || W.failed);
        return body;
    };
    const erase = (box) => { box.querySelector('.chat-body').replaceChildren(el('p', 'italic opacity-75', W.deleted)); };
    const make = (m) => {
        const row = el('div', 'chat-row' + (m.mine ? ' chat-mine' : '')); row.dataset.day = m.day; row.dataset.id = m.id;
        if (!m.mine) { let a; if (m.photo) { a = el('img', 'avatar object-cover object-[50%_20%]'); a.src = m.photo; a.alt = ''; } else a = el('span', 'avatar grid place-items-center bg-slate-200 font-semibold text-heading', [...m.name][0]); a.ariaHidden = 'true'; row.append(a); }
        const bubble = el('div', 'chat-bubble'), body = el('div', 'chat-body');
        if (!m.mine && !('direct' in log.dataset)) bubble.append(el('p', 'text-sm font-semibold text-accent', m.name));
        if (m.file) {
            const link = el('a', 'block'); link.href = m.file.url; link.target = '_blank'; link.rel = 'noopener';
            if (m.file.image) { const i = el('img', 'mb-1 max-h-64 max-w-full rounded-md'); i.src = m.file.url; i.alt = m.file.name; i.loading = 'lazy'; i.addEventListener('load', () => { if (near) down(); }); link.append(i); }
            else { link.className = 'mb-1 block underline underline-offset-4 break-words'; const b = el('bdi', '', m.file.name); link.append(b, ' ', el('span', 'num text-sm opacity-75', m.file.size + ' KB')); }
            body.append(link);
        }
        if (m.text) { const p = el('p', 'whitespace-pre-line break-words', m.text); p.dir = 'auto'; body.append(p); }
        bubble.append(body);
        const foot = el('p', 'mt-0.5 flex gap-3 text-xs opacity-75'); foot.append(el('bdi', 'num', m.time));
        if (m.mine && !m.deleted) {
            const x = el('button', 'cursor-pointer underline underline-offset-2', W.remove); x.type = 'button';
            x.addEventListener('click', async () => { if (!confirm(W.sure)) return; try { await call(`${base}/messages/${m.id}`, { method: 'DELETE' }); erase(row); x.remove(); } catch (e) { show(e); } });
            foot.append(x);
        }
        bubble.append(foot); row.append(bubble);
        if (m.deleted) erase(row);
        return row;
    };
    const days = () => { log.querySelectorAll('.chat-day').forEach(d => d.remove()); let day = ''; for (const r of log.querySelectorAll('.chat-row')) if (r.dataset.day !== day) { day = r.dataset.day; const d = el('p', 'chat-day'); d.append(el('bdi', 'num', day)); r.before(d); } };
    let near = true;
    const down = () => { log.scrollTop = log.scrollHeight; };
    log.addEventListener('scroll', () => { near = log.scrollHeight - log.scrollTop - log.clientHeight < 120; });
    const show = (e) => { if (e.message) { fail.textContent = e.message; fail.hidden = false; } };
    const add = (rows, top) => {
        const fresh = rows.filter(m => !seen.has(m.id));
        if (fresh.length) {
            const height = log.scrollHeight, at = log.scrollTop, stick = near || fresh.some(m => m.mine);
            const nodes = fresh.map(m => { const n = make(m); seen.set(m.id, n); return n; });
            top ? older.after(...nodes) : log.append(...nodes);
            days(); first = Math.min(first || Infinity, ...fresh.map(m => m.id)); last = Math.max(last, ...fresh.map(m => m.id));
            if (top) log.scrollTop = at + log.scrollHeight - height; else if (stick) down();
        }
        none.hidden = seen.size > 0;
    };
    add(JSON.parse(document.getElementById('rows').textContent)); down();
    older.addEventListener('click', async () => { older.disabled = true; try { const r = await call(`${base}/messages?before=${first}`); add(r.messages, true); older.hidden = !r.more; } catch (e) { show(e); } older.disabled = false; });
    // يُسأل دائمًا بما وصل من الخادم، حتى لا تفوت رسالة وصلت قبل رسالتي بلحظة
    let polled = last, busy = false;
    const poll = async () => {
        if (document.hidden || busy) return;
        busy = true;
        try { const r = await call(`${base}/messages?after=${polled}`); add(r.messages); if (r.messages.length) polled = r.messages.at(-1).id; r.deleted.forEach(id => { const n = seen.get(id); if (n && !n.dataset.gone) { n.dataset.gone = 1; erase(n); n.querySelector('button')?.remove(); } }); } catch {}
        busy = false;
    };
    setInterval(poll, 5000); document.addEventListener('visibilitychange', poll);
    if (!form) return;
    const text = document.getElementById('text'), file = document.getElementById('file'), attached = document.getElementById('attached'), go = form.querySelector('button.btn');
    const grow = () => { text.style.height = 'auto'; text.style.height = Math.min(text.scrollHeight + 2, 144) + 'px'; };
    const pick = () => { const f = file.files[0]; if (f && f.size > 5 * 1048576) { file.value = ''; show(new Error(W.big)); } const ok = file.files[0]; attached.hidden = !ok; attached.querySelector('bdi').textContent = ok ? ok.name : ''; };
    text.addEventListener('input', grow); file.addEventListener('change', () => { fail.hidden = true; pick(); });
    attached.querySelector('button').addEventListener('click', () => { file.value = ''; pick(); });
    // على الكمبيوتر Enter يرسل، وعلى الهاتف سطر جديد
    text.addEventListener('keydown', (e) => { if (e.key === 'Enter' && !e.shiftKey && !e.isComposing && matchMedia('(pointer: fine)').matches) { e.preventDefault(); form.requestSubmit(); } });
    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (go.disabled || (!text.value.trim() && !file.files[0])) return;
        const data = new FormData(); data.append('text', text.value); if (file.files[0]) data.append('file', file.files[0]);
        go.disabled = true; fail.hidden = true;
        try { const r = await call(`${base}/messages`, { method: 'POST', body: data }); add([r.message]); text.value = ''; file.value = ''; pick(); grow(); } catch (err) { show(err.message ? err : new Error(W.failed)); }
        go.disabled = false; text.focus();
    });
    if (matchMedia('(pointer: fine)').matches) text.focus();
})();

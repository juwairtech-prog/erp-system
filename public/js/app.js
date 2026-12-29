// تثبيت النظام كتطبيق، والنسخ اليومي إلى مجلد على الجهاز.
if ('serviceWorker' in navigator) navigator.serviceWorker.register('/sw.js').catch(() => {});

(() => {
    const box = document.getElementById('install');
    if (!box) return;
    const standalone = matchMedia('(display-mode: standalone)').matches || navigator.standalone;
    let later = false, prompt = null;
    try { later = +localStorage.getItem('install-later') > Date.now(); } catch {}
    if (standalone || later) return;
    const hide = (days) => { box.hidden = true; try { localStorage.setItem('install-later', Date.now() + days * 864e5); } catch {} };
    addEventListener('beforeinstallprompt', (e) => { e.preventDefault(); prompt = e; box.hidden = false; });
    addEventListener('appinstalled', () => hide(3650));
    box.querySelector('[data-yes]').addEventListener('click', async () => { if (!prompt) return; prompt.prompt(); const { outcome } = await prompt.userChoice; hide(outcome === 'accepted' ? 3650 : 30); });
    box.querySelector('[data-no]').addEventListener('click', () => hide(30));
    // الآيفون لا يعرض طلب التثبيت، فتظهر الطريقة مكتوبة
    if (/iphone|ipad/i.test(navigator.userAgent)) { box.querySelector('[data-yes]').hidden = true; box.querySelector('[data-ios]').hidden = false; box.hidden = false; }
})();

window.DeviceBackup = (() => {
    const open = () => new Promise((ok, no) => { const r = indexedDB.open('erp-backup', 1); r.onupgradeneeded = () => r.result.createObjectStore('kv'); r.onsuccess = () => ok(r.result); r.onerror = () => no(r.error); });
    const kv = async (mode, work) => { const db = await open(); return new Promise((ok, no) => { const q = work(db.transaction('kv', mode).objectStore('kv')); q.onsuccess = () => ok(q.result); q.onerror = () => no(q.error); }); };
    // لكل مستخدم في كل شركة إعداده، ولو تشاركا الجهاز
    const id = document.body.dataset.backup;
    const token = () => document.querySelector('meta[name="csrf-token"]').content;
    const post = async (url, data) => {
        const r = await fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token() }, body: JSON.stringify(data) });
        if (!r.ok) throw new Error((await r.json().catch(() => ({}))).message || r.status);
        return r;
    };
    const today = () => new Date().toLocaleDateString('en-CA');
    const api = {
        supported: 'showDirectoryPicker' in window,
        config: () => kv('readonly', (s) => s.get(id)),
        forget: () => kv('readwrite', (s) => s.delete(id)),
        async connect(dir, password) { const { key } = await (await post('/backup/device', { current_password: password })).json(); await kv('readwrite', (s) => s.put({ dir, key }, id)); },
        async save(asked) {
            const cfg = await api.config();
            if (!cfg) return false;
            const right = { mode: 'readwrite' };
            if (await cfg.dir.queryPermission(right) !== 'granted' && (!asked || await cfg.dir.requestPermission(right) !== 'granted')) return false;
            const blob = await (await post('/backup/device/file', { key: cfg.key })).blob();
            const file = await cfg.dir.getFileHandle(`erp-backup-${today()}.sql.gz`, { create: true }), out = await file.createWritable();
            await out.write(blob); await out.close();
            await kv('readwrite', (s) => s.put({ ...cfg, last: today() }, id));
            return true;
        },
    };
    // مرة واحدة كل يوم. وإن طلب المتصفح إذن المجلد من جديد، يظهر زر بدل أن تضيع النسخة بصمت
    if (id && api.supported) api.config().then(async (cfg) => {
        if (!cfg || cfg.last === today()) return;
        const bar = document.getElementById('backup-due');
        if (await api.save(false).catch(() => false)) return;
        bar.hidden = false;
        bar.querySelector('button').addEventListener('click', () => api.save(true).then((ok) => { if (ok) bar.hidden = true; }).catch((e) => { bar.querySelector('span').textContent = e.message; }));
    }).catch(() => {});
    return api;
})();

// عدد ما لم يُقرأ من المحادثات والرسائل، دون إعادة تحميل الصفحة.
(() => {
    const badges = document.querySelectorAll('[data-unread]');
    if (!badges.length) return;
    const title = document.title;
    const paint = (all) => {
        badges.forEach((b) => { const n = all[b.dataset.unread] || 0; b.textContent = n > 99 ? '99+' : n; b.hidden = !n; });
        document.title = all.chat ? `(${all.chat}) ${title}` : title;
    };
    const ask = async () => { if (document.hidden) return; try { const r = await fetch('/chat/unread', { credentials: 'same-origin', headers: { Accept: 'application/json' } }); if (r.ok) paint(await r.json()); } catch {} };
    setInterval(ask, 45000); document.addEventListener('visibilitychange', ask);
})();

// «ساعدني»: شرح الشاشة المفتوحة، وسؤال قصير للمساعد دون مغادرتها.
(() => {
    const box = document.getElementById('help'), open = document.getElementById('help-open');
    if (!box) return;
    open.addEventListener('click', () => box.showModal());
    box.addEventListener('click', (e) => { if (e.target === box || e.target.closest('[data-close]')) box.close(); });
    const form = box.querySelector('form'), out = box.querySelector('[data-answer]');
    // لا يبقى السؤال على الشاشة بعد إغلاق النافذة
    box.addEventListener('close', () => { form.reset(); out.replaceChildren(); out.hidden = true; });
    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        const go = form.querySelector('button'); go.disabled = true; out.hidden = false; out.textContent = box.dataset.wait;
        try {
            const r = await fetch(form.action, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content }, body: JSON.stringify({ q: form.q.value }) });
            if (!r.ok) throw new Error();
            const d = await r.json(); out.textContent = d.answer;
            if (d.links?.length) { const p = document.createElement('p'); p.className = 'mt-3 flex flex-wrap gap-2'; d.links.forEach(([t, u]) => { const a = document.createElement('a'); a.className = 'btn-quiet'; a.href = u; a.textContent = t; p.append(a); }); out.append(p); }
        } catch { out.textContent = box.dataset.failed; }
        go.disabled = false;
    });
})();

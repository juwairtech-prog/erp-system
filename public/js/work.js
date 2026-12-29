// العمل دون اتصال: مخزن الجهاز، وإرسال ما فيه إلى الخادم عند الاتصال. يعمل في كل صفحات النظام.
window.Work = (() => {
    const open = () => new Promise((ok, no) => { const r = indexedDB.open('erp-work', 1); r.onupgradeneeded = () => { r.result.createObjectStore('kv'); r.result.createObjectStore('ops', { keyPath: 'uid' }); }; r.onsuccess = () => ok(r.result); r.onerror = () => no(r.error); });
    let base = null;
    const run = async (store, mode, work) => { base ??= await open(); return new Promise((ok, no) => { const t = base.transaction(store, mode), q = work(t.objectStore(store)); t.oncomplete = () => ok(q.result); t.onerror = t.onabort = () => no(t.error); }); };
    const get = (k) => run('kv', 'readonly', (s) => s.get(k)), set = (k, v) => run('kv', 'readwrite', (s) => s.put(v, k)), del = (k) => run('kv', 'readwrite', (s) => s.delete(k));
    const ops = async () => (await run('ops', 'readonly', (s) => s.getAll())).sort((a, b) => a.order - b.order);
    const put = (op) => run('ops', 'readwrite', (s) => s.put(op)), drop = (uid) => run('ops', 'readwrite', (s) => s.delete(uid));
    const json = async (url, options = {}) => {
        const r = await fetch(url, { credentials: 'same-origin', ...options, headers: { Accept: 'application/json', ...options.headers } });
        const body = await r.json().catch(() => ({}));
        if (!r.ok) { const e = new Error(body.message || r.status); e.status = r.status; throw e; }
        return body;
    };
    const listeners = [];
    const changed = (state) => listeners.forEach((f) => f(state));
    // قفل واحد بين النوافذ، حتى لا ترسل نافذتان العملية نفسها معًا
    const once = (work) => navigator.locks ? navigator.locks.request('erp-work', { ifAvailable: true }, (l) => l && work()) : work();
    const sync = () => once(async () => {
        const waiting = (await ops()).filter((o) => o.status === 'waiting');
        if (!waiting.length || !navigator.onLine) return;
        try {
            const { token, user, company } = await json('/offline/token');
            // ما سجله غيره يبقى حتى يدخل صاحبه
            const mine = waiting.filter((o) => o.user === user && o.company === company);
            if (!mine.length) return changed({ other: true });
            for (let i = 0; i < mine.length; i += 25) {
                const part = mine.slice(i, i + 25);
                const { results } = await json('/offline/sync', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token }, body: JSON.stringify({ user, ops: part.map(({ uid, type, branch_id, reference, made_at, payload }) => ({ uid, type, branch_id, reference, made_at, payload })) }) });
                for (const r of results) { const o = part.find((x) => x.uid === r.uid); o.status = r.status === 'review' ? 'review' : 'done'; o.message = r.message; o.sent = Date.now(); await put(o); }
            }
            // المرسَل يبقى على الجهاز يومين للاطلاع
            for (const o of await ops()) if (o.status !== 'waiting' && o.sent < Date.now() - 1728e5) await drop(o.uid);
            changed({});
        } catch (e) { changed({ error: e }); }
    });
    const auto = () => sync().catch(() => {});
    addEventListener('online', auto); setInterval(auto, 60000); auto();
    return { get, set, del, ops, put, drop, json, sync, onChange: (f) => listeners.push(f) };
})();

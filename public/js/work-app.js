// شاشة العمل دون اتصال: بحث، وبيع نقدي، وإدخال جرد. الحساب بالهللات الصحيحة مطابق لحساب الخادم.
(async () => {
    const $ = (id) => document.getElementById(id), W = window.workWords, say = (k, v) => W[k].replace(':v1', v), code = document.body.dataset.company, KEY = 'data:' + code;
    const el = (tag, cls, text) => { const n = document.createElement(tag); if (cls) n.className = cls; if (text !== undefined) n.textContent = text; return n; };
    const latin = (s) => String(s).replace(/[٠-٩]/g, (d) => '٠١٢٣٤٥٦٧٨٩'.indexOf(d)).replace(/٫/g, '.').replace(/[٬,\s]/g, '');
    const norm = (s) => String(s ?? '').toLowerCase().replace(/[\u064B-\u0652\u0640]/g, '').replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي');
    const key = (s) => norm(s).replace(/[^\p{L}\p{N}]/gu, '');
    // عدد عشري إلى صحيح بعدد خانات ثابت
    const fixed = (v, d) => { const m = latin(v).match(/^(\d+)(?:\.(\d*))?$/); return m && (m[2] || '').length <= d ? BigInt(m[1] + (m[2] || '').padEnd(d, '0')) : null; };
    const half = (n, d) => (n * 2n + d) / (d * 2n), money = (c) => { const s = c.toString().padStart(3, '0'); return s.slice(0, -2) + '.' + s.slice(-2); };
    const show = (c) => Number(money(c)).toLocaleString('en', { minimumFractionDigits: 2 });
    let data = await Work.get(KEY), index = [], cart = [];
    const uid = () => crypto.randomUUID ? crypto.randomUUID() : '10000000-1000-4000-8000-100000000000'.replace(/[018]/g, (c) => (+c ^ crypto.getRandomValues(new Uint8Array(1))[0] & 15 >> +c / 4).toString(16));
    const stamp = () => { const d = new Date(), p = (n) => String(n).padStart(2, '0'); return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())} ${p(d.getHours())}:${p(d.getMinutes())}:${p(d.getSeconds())}`; };
    const age = () => data ? (Date.now() - data.saved) / 864e5 : 0;
    const note = (t) => { $('note').textContent = t || ''; };

    const net = () => { const on = navigator.onLine; $('net').textContent = on ? W.online : W.offline; $('net').className = 'rounded-full px-3 py-1 text-sm font-semibold ' + (on ? 'bg-[#a7f3d0] text-[#022c22]' : 'bg-[#fcd34d] text-[#0a1152]'); $('refresh').disabled = $('sync').disabled = !on; };
    const make = async (type, payload) => {
        const n = ((await Work.get('serial')) || 0) + 1; await Work.set('serial', n);
        let device = await Work.get('device'); if (!device) { device = uid().slice(0, 4).toUpperCase(); await Work.set('device', device); }
        const op = { uid: uid(), order: Date.now() + n / 1e6, type, company: code, user: data.user.id, branch_id: data.branch.id, reference: `${device}-${n}`, made_at: stamp(), payload, status: 'waiting' };
        await Work.put(op); return op;
    };
    const search = (term, list) => {
        const t = norm(term).trim(), k = key(term);
        if (!t) return [];
        const exact = [], rest = [];
        for (const i of list) { if (k && i.keys.includes(k)) exact.push(i); else if (rest.length < 40 && (i.text.includes(t) || (k.length > 1 && i.keys.some((x) => x.includes(k))))) rest.push(i); }
        return [...exact, ...rest].slice(0, 31);
    };
    const stockOf = (i) => { const w = $('warehouse').value; return w ? i.stock[w] ?? 0 : Object.values(i.stock).reduce((a, b) => a + b, 0); };

    const totals = () => {
        let nets = [], ok = cart.length > 0;
        for (const l of cart) { const q = fixed(l.quantity, 3), p = fixed(l.item.price, 4), d = fixed(l.discount || '0', 2); if (!q || p === null || d === null || d > BigInt(Math.round(data.max_discount * 100))) { ok = false; nets.push(0n); } else nets.push(half(q * p * (10000n - d), 1000000000n)); }
        const sum = nets.reduce((a, b) => a + b, 0n), taxed = nets.reduce((a, b, i) => a + (cart[i].item.taxable ? b : 0n), 0n), tax = half(taxed * BigInt(Math.round(data.tax * 100)), 10000n);
        return { ok: ok && sum + tax > 0n, tax, total: sum + tax };
    };
    const paint = () => {
        const t = totals(); $('cart').hidden = !cart.length; $('tax').textContent = show(t.tax); $('total').textContent = show(t.total) + ' ' + data.branch.currency;
        const over = cart.some((l) => Number(latin(l.quantity)) > stockOf(l.item)), deep = cart.some((l) => Number(latin(l.discount || 0)) > data.max_discount);
        $('warn').textContent = [deep && say('discount', data.max_discount), over && W.low, age() > 7 && W.expired].filter(Boolean).join(' '); $('save').disabled = !t.ok || age() > 7;
    };
    const field = (label, value, on, cls = 'w-24') => { const l = el('label', 'text-sm'), i = el('input', 'field ' + cls); l.append(el('span', 'block text-muted', label), i); i.value = value; i.inputMode = 'decimal'; i.dir = 'ltr'; i.addEventListener('input', () => on(i.value)); return l; };
    const lines = () => {
        $('lines').replaceChildren(...cart.map((l) => { const li = el('li', 'py-3 flex flex-wrap items-end gap-3'), n = el('div', 'grow basis-48'); n.append(el('p', 'font-semibold', l.item.name), el('p', 'text-sm text-muted num', `${l.item.code}  ${l.item.price}`)); const x = el('button', 'text-red-700 underline min-h-11 cursor-pointer', W.remove); x.type = 'button'; x.onclick = () => { cart = cart.filter((c) => c !== l); lines(); }; li.append(n, field(W.quantity, l.quantity, (v) => { l.quantity = v; paint(); }), field(W.disc, l.discount, (v) => { l.discount = v; paint(); }), x); return li; }));
        paint();
    };
    const find = () => {
        const r = search($('q').value, index);
        $('found').replaceChildren(...($('q').value.trim() && !r.length ? [el('li', 'py-3 text-muted', W.empty)] : r.slice(0, 30).map((i) => { const li = el('li', 'py-2 flex items-center gap-3'), n = el('div', 'grow min-w-0'), s = el('p', 'text-sm text-muted'); s.append(el('bdi', 'num', i.code), '  ', say('stock', stockOf(i)), i.unit ? ' ' + i.unit : ''); n.append(el('p', 'font-semibold', i.name), s); li.append(n, el('bdi', 'num font-bold whitespace-nowrap', i.price === null ? W.noprice : i.price.toLocaleString('en', { minimumFractionDigits: 2 })));
            if (data.sell && i.price !== null) { const b = el('button', 'btn-quiet px-3!', W.add); b.onclick = () => { const l = cart.find((c) => c.item === i); if (l) l.quantity = String(Number(latin(l.quantity)) + 1 || 1); else cart.push({ item: i, quantity: '1', discount: '' }); $('q').value = ''; find(); lines(); $('q').focus(); }; li.append(b); }
            return li; })), ...(r.length > 30 ? [el('li', 'py-2 text-sm text-muted', W.more)] : []));
    };
    $('q').addEventListener('input', find); $('warehouse').addEventListener('change', () => { find(); if (cart.length) paint(); });
    $('clear').onclick = () => { cart = []; lines(); };
    const receipt = (op, t) => { const r = $('receipt'), row = (a, b) => { const p = el('p', 'flex justify-between gap-4'); p.append(el('span', '', a), el('bdi', 'num', b)); return p; }; r.replaceChildren(el('h2', '', r.dataset.company), el('p', '', data.branch.name + (data.branch.phone ? '  ' + data.branch.phone : '')), el('p', 'font-bold my-2', `${W.receipt} ${op.reference}`), el('p', 'num', op.made_at), ...cart.map((l) => row(`${l.item.name} × ${latin(l.quantity)}`, money(half(fixed(l.quantity, 3) * fixed(l.item.price, 4) * (10000n - fixed(l.discount || '0', 2)), 1000000000n)))), row(W.tax, money(t.tax)), row(W.total, money(t.total) + ' ' + data.branch.currency), el('p', 'mt-3', W.later)); };
    $('cart').addEventListener('submit', async (e) => {
        e.preventDefault(); const t = totals(); if (!t.ok || age() > 7 || $('save').disabled) return; $('save').disabled = true;
        const w = +$('warehouse').value;
        const op = await make('sale', { warehouse_id: w, account_id: +$('account').value, customer_id: data.customer, total: money(t.total), lines: cart.map((l) => ({ item_id: l.item.id, quantity: latin(l.quantity), unit_price: String(l.item.price), discount_percent: latin(l.discount || 0) || '0' })) });
        op.label = cart.map((l) => l.item.name).join('، ').slice(0, 80); await Work.put(op);
        for (const l of cart) l.item.stock[w] = Math.round(((l.item.stock[w] || 0) - Number(latin(l.quantity))) * 1000) / 1000;
        await keep(); receipt(op, t); cart = []; lines(); note(say('saved', op.reference)); queue(); print(); Work.sync().catch(() => {});
    });

    const countLines = () => {
        const c = data.counts.find((x) => x.id === +$('which').value); if (!c) return;
        const byId = new Map(index.map((i) => [i.id, i])), all = c.lines.map((l) => ({ ...(byId.get(l.item) || { name: '#' + l.item, code: '', text: '', keys: [] }), line: l }));
        $('progress').textContent = `${c.lines.filter((l) => l.counted !== null).length} / ${c.lines.length}`;
        const r = $('cq').value.trim() ? search($('cq').value, all) : all.filter((i) => i.line.counted === null || i.line.fresh);
        $('count-lines').replaceChildren(...r.slice(0, 30).map((i) => { const li = el('li', 'py-3 flex items-end gap-3'), n = el('div', 'grow min-w-0'); n.append(el('p', 'font-semibold', i.name), el('p', 'text-sm text-muted num', i.code)); const f = field(W.quantity, i.line.counted ?? '', () => {}, 'w-28'), input = f.querySelector('input');
            input.addEventListener('change', async () => { const q = fixed(input.value, 3); input.setAttribute('aria-invalid', String(q === null)); if (q === null) return; const v = Number(latin(input.value)); if (v === i.line.counted) return; const op = await make('count', { count_id: c.id, item_id: i.line.item, quantity: latin(input.value), base: i.line.counted }); op.label = `${i.name}: ${v}`; await Work.put(op); i.line.counted = v; i.line.fresh = true; await keep(); $('progress').textContent = `${c.lines.filter((l) => l.counted !== null).length} / ${c.lines.length}`; queue(); Work.sync().catch(() => {}); });
            li.append(n, f); return li; }));
    };
    $('cq').addEventListener('input', countLines); $('which').addEventListener('change', countLines);
    const tab = (t) => { for (const x of ['sell', 'count']) { $(x).hidden = x !== t; $('tab-' + x).className = x === t ? 'btn' : 'btn-quiet'; $('tab-' + x).setAttribute('aria-selected', x === t); } };
    $('tab-sell').onclick = () => tab('sell'); $('tab-count').onclick = () => tab('count');

    const queue = async () => {
        const all = (await Work.ops()).filter((o) => o.company === code), n = (s) => all.filter((o) => o.status === s).length;
        $('state').textContent = data ? [n('waiting') ? say('waiting', n('waiting')) : W.nothing, n('review') && say('review', n('review'))].filter(Boolean).join(' ') : W.none;
        $('queue').replaceChildren(...all.reverse().slice(0, 40).map((o) => { const li = el('li', 'py-2'), p = el('p', 'flex flex-wrap justify-between gap-x-4'); p.append(el('span', 'font-semibold', `${W[o.type === 'sale' ? 'sale' : 'counted']} ${o.reference}`), el('span', 'text-sm ' + (o.status === 'done' ? 'text-emerald-800' : 'text-amber-800'), W[{ waiting: 'waiting', review: 'review', done: 'sent' }[o.status]].replace(/:? ?:v1/, ''))); li.append(p, el('p', 'text-sm text-muted', [o.label, o.payload.total, o.message].filter(Boolean).join('  '))); return li; }));
    };
    const keep = () => Work.set(KEY, data);
    const fill = (id, rows) => $(id).replaceChildren(...rows.map((r) => { const o = el('option', '', r.name); o.value = r.id; return o; }));
    const start = () => {
        $('work').hidden = !data; if (!data) return;
        index = data.items; index.forEach((i) => { i.text = norm(`${i.name} ${i.brand || ''}`); i.keys = [i.code, i.barcode, ...i.numbers].filter(Boolean).map(key); });
        fill('warehouse', data.warehouses); fill('account', data.accounts); fill('which', data.counts);
        $('count-none').hidden = data.counts.length > 0; $('count-none').textContent = W.nocount; $('count-box').hidden = !data.counts.length; $('tab-count').hidden = !data.count;
        $('age').textContent = `${data.branch.name}. ` + say('age', data.at) + (age() > 7 ? ' ' + W.expired : age() > 1 ? ' ' + W.old : ''); countLines(); find();
    };
    const prepare = async () => {
        note(W.preparing); $('refresh').disabled = true;
        try {
            await Work.sync();
            const t = await Work.json('/offline/token');
            if (t.company !== code) return note(W.login);
            fill('branch', t.branches); $('branch-box').hidden = t.branches.length < 2;
            $('branch').value = prepare.branch || data?.branch.id || t.branch || t.branches[0]?.id;
            const d = await Work.json('/offline/data?branch=' + $('branch').value); d.saved = Date.now(); d.items.forEach((i) => { if (Array.isArray(i.stock)) i.stock = {}; });
            // ما لم يُرسل بعد يبقى محسوبًا في الجهاز
            for (const o of (await Work.ops()).filter((x) => x.status === 'waiting' && x.company === code && x.branch_id === d.branch.id)) { if (o.type === 'count') { const l = d.counts.find((c) => c.id === o.payload.count_id)?.lines.find((x) => x.item === o.payload.item_id); if (l) l.counted = Number(o.payload.quantity); } else for (const s of o.payload.lines) { const i = d.items.find((x) => x.id === s.item_id); if (i) i.stock[o.payload.warehouse_id] = (i.stock[o.payload.warehouse_id] || 0) - Number(s.quantity); } }
            data = d; cart = []; await keep(); start(); lines();
            await navigator.serviceWorker.ready;
            const store = await caches.open('work-v1'), files = performance.getEntriesByType('resource').map((r) => new URL(r.name)).filter((u) => u.origin === location.origin && /^\/(css|fonts|js|icons|brand|c\/[^/]+\/icon)\//.test(u.pathname)).map((u) => u.pathname + u.search);
            for (const k of await store.keys()) await store.delete(k);
            await store.addAll([location.pathname, ...new Set(files)]);
            navigator.storage?.persist?.();
            note(W.ready);
        } catch (e) { note(e.status === 401 ? W.login : e.message || W.failed); }
        net(); queue();
    };
    $('refresh').onclick = prepare; $('branch').addEventListener('change', () => { prepare.branch = $('branch').value; prepare(); });
    $('sync').onclick = async () => { note(''); await Work.sync(); queue(); };
    $('wipe').onclick = async () => { if ((await Work.ops()).some((o) => o.status === 'waiting')) return note(W.wipeno); if (!confirm(W.wipe)) return; await Work.del(KEY); for (const o of await Work.ops()) await Work.drop(o.uid); await caches.delete('work-v1'); data = null; start(); $('age').textContent = ''; queue(); };
    Work.onChange((s) => { if (s.error) note(s.error.status === 401 || s.error.status === 419 ? W.login : s.error.status === 409 || s.error.status === 422 ? s.error.message : W.failed); queue(); });
    addEventListener('online', net); addEventListener('offline', net);
    // العامل يُسجل من هنا أيضًا، فقد تكون هذه أول صفحة تُفتح
    await navigator.serviceWorker?.register('/sw.js').catch(() => {});
    net(); start(); tab('sell'); queue();
    if (navigator.onLine && (!data || age() > 0.5)) prepare();
})();

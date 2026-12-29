// اختيار موضع صورة الموظف وتصغيرها على الجهاز قبل الرفع، فلا تتأخر صور الهاتف الكبيرة.
(() => {
    const form = document.getElementById('photo-form'), box = document.getElementById('photo-dialog');
    if (!form || !box) return;
    const input = form.querySelector('input[type=file]'), canvas = box.querySelector('canvas'), zoom = box.querySelector('input[type=range]'), error = document.getElementById('photo-error');
    const g = canvas.getContext('2d'), W = canvas.width, H = canvas.height;
    let img = null, x = 0, y = 0, base = 1;
    const draw = () => {
        const s = base * zoom.value, w = img.width * s, h = img.height * s;
        // لا يظهر فراغ عند الأطراف
        x = Math.min(0, Math.max(W - w, x)); y = Math.min(0, Math.max(H - h, y));
        g.fillStyle = '#fff'; g.fillRect(0, 0, W, H); g.drawImage(img, x, y, w, h);
    };
    const scaleTo = (z) => { const a = base * zoom.value; zoom.value = z; const k = base * zoom.value / a; x = W / 2 - (W / 2 - x) * k; y = H / 2 - (H / 2 - y) * k; draw(); };
    input.addEventListener('change', async () => {
        const file = input.files[0];
        if (!file) return;
        error.hidden = true;
        try { img = await createImageBitmap(file, { imageOrientation: 'from-image' }); } catch { input.value = ''; error.hidden = false; return; }
        zoom.value = 1; last = 1; base = Math.max(W / img.width, H / img.height); x = (W - img.width * base) / 2; y = (H - img.height * base) / 2;
        draw(); box.showModal();
    });
    let last = 1;
    zoom.addEventListener('input', () => { const z = +zoom.value; zoom.value = last; scaleTo(z); last = z; });
    canvas.addEventListener('wheel', (e) => { e.preventDefault(); scaleTo(+zoom.value * (e.deltaY < 0 ? 1.06 : 0.94)); last = +zoom.value; }, { passive: false });
    // إصبع واحدة للسحب، وإصبعان للتكبير
    const touch = new Map();
    const gap = () => { const [a, b] = [...touch.values()]; return Math.hypot(a.x - b.x, a.y - b.y); };
    canvas.addEventListener('pointerdown', (e) => { canvas.setPointerCapture(e.pointerId); touch.set(e.pointerId, { x: e.clientX, y: e.clientY }); });
    canvas.addEventListener('pointermove', (e) => {
        const p = touch.get(e.pointerId);
        if (!p) return;
        const before = touch.size === 2 ? gap() : 0, k = W / canvas.clientWidth, dx = (e.clientX - p.x) * k, dy = (e.clientY - p.y) * k;
        touch.set(e.pointerId, { x: e.clientX, y: e.clientY });
        if (touch.size === 2) { scaleTo(+zoom.value * gap() / (before || 1)); last = +zoom.value; } else { x += dx; y += dy; draw(); }
    });
    for (const t of ['pointerup', 'pointercancel']) canvas.addEventListener(t, (e) => touch.delete(e.pointerId));
    box.querySelector('[data-cancel]').addEventListener('click', () => box.close());
    box.addEventListener('close', () => { if (!form.dataset.sent) input.value = ''; });
    box.querySelector('[data-save]').addEventListener('click', () => canvas.toBlob((blob) => {
        const list = new DataTransfer(); list.items.add(new File([blob], 'photo.jpg', { type: 'image/jpeg' }));
        input.files = list.files; form.requestSubmit(); box.close();
    }, 'image/jpeg', 0.9));
})();

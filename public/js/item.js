// نموذج الصنف: تصغير الصورة على الجهاز قبل رفعها، ومعاينتها، وتوليد باركود.
(() => {
    const input = document.getElementById('photo'), shown = document.getElementById('photo-shown'), error = document.getElementById('photo-error'), remove = document.querySelector('[name=remove_photo]');
    input.addEventListener('change', async () => {
        const file = input.files[0];
        error.hidden = true;
        if (!file) return;
        try {
            const img = await createImageBitmap(file, { imageOrientation: 'from-image' }), scale = Math.min(1, 1200 / Math.max(img.width, img.height)), c = document.createElement('canvas');
            c.width = Math.round(img.width * scale); c.height = Math.round(img.height * scale);
            const g = c.getContext('2d'); g.fillStyle = '#fff'; g.fillRect(0, 0, c.width, c.height); g.drawImage(img, 0, 0, c.width, c.height);
            const blob = await new Promise((ok) => c.toBlob(ok, 'image/jpeg', 0.88)), list = new DataTransfer();
            list.items.add(new File([blob], 'item.jpg', { type: 'image/jpeg' })); input.files = list.files;
            shown.src = URL.createObjectURL(blob); shown.hidden = false; if (remove) remove.checked = false;
        } catch { input.value = ''; error.hidden = false; }
    });
    const make = document.getElementById('make-barcode'), field = document.getElementById('barcode');
    make.addEventListener('click', async () => {
        if (field.value && !confirm(make.dataset.sure)) return;
        make.disabled = true;
        try { const r = await fetch(make.dataset.url, { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content } }); if (r.ok) field.value = (await r.json()).barcode; } catch {}
        make.disabled = false;
    });
})();

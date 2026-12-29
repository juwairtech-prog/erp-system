<script>
    // سعر الصرف المقترح حسب العملة والتاريخ، ويمكن تعديله
    (() => {
        const base = @json($branch->currency_code), rates = @json($rates), cur = document.getElementById('currency_code'), rate = document.getElementById('exchange_rate'), date = document.getElementById('date');
        if (! rate) return;
        const sync = (reset) => {
            const foreign = cur.value !== base; rate.closest('div').classList.toggle('hidden', ! foreign);
            if (! foreign) rate.value = ''; else if (reset || ! rate.value) rate.value = rates.filter(r => r.currency === cur.value && r.date <= date.value).at(-1)?.rate ?? '';
        };
        cur.addEventListener('change', () => sync(true)); date.addEventListener('change', () => sync(true)); sync(false);
        const due = document.getElementById('due_date'), customer = document.getElementById('customer_id'), days = @json($customers->pluck('credit_days', 'id'));
        if (! due) return;
        const set = () => { if (! date.value) return; const d = new Date(date.value + 'T00:00:00Z'); d.setUTCDate(d.getUTCDate() + (days[customer?.value ?? due.dataset.customer] ?? 0)); due.value = d.toISOString().slice(0, 10); };
        customer?.addEventListener('change', set); date.addEventListener('change', set); if (! due.value) set();
    })();
</script>

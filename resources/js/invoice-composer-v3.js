export function digits(value) {
    return String(value ?? '').replace(/[۰-۹٠-٩]/g, c => '۰۱۲۳۴۵۶۷۸۹'.includes(c) ? '۰۱۲۳۴۵۶۷۸۹'.indexOf(c) : '٠١٢٣٤٥٦٧٨٩'.indexOf(c)).trim();
}

export function quantity(value, stock) {
    const text = digits(value);
    if (text === '') return 0;
    if (!/^\d{1,7}$/.test(text) || Number(text) > 1000000) throw new Error('تعداد باید عدد صحیح از صفر تا یک میلیون باشد.');
    const result = Number(text);
    if (result > stock) throw new Error('تعداد از موجودی انبار بیشتر است.');
    return result;
}

export function pasteQuantities(text, rows, current) {
    const result = { ...current };
    const seen = new Set();
    const lines = text.trim().split(/\r?\n/);
    if (!text.trim()) throw new Error('دو ستون کد تنوع و تعداد را وارد کنید.');
    if (lines.length > 10000) throw new Error('تعداد ردیف‌های ورودی زیاد است.');
    lines.forEach((line, index) => {
        const parts = line.split('\t').map(digits);
        const row = rows.find(row => digits(row.sku) === parts[0]);
        try {
            if (parts.length !== 2 || !row) throw new Error('کد متعلق به این کالا نیست یا ساختار دو ستون صحیح نیست.');
            if (seen.has(row.id)) throw new Error('کد تکراری است.');
            seen.add(row.id);
            result[row.id] = quantity(parts[1], row.stock);
        } catch (error) { throw new Error(`ردیف ${index + 1}: ${error.message}`); }
    });
    return result;
}

export function createVariantDraft(wire, rows, seed) {
    return {
        rows, quantities: Object.fromEntries(rows.map(row => [row.id, seed[row.id] ?? ''])), search: '', size: '', color: '', selectedOnly: false,
        pasteOpen: false, pasteText: '', error: '', busy: false,
        matches(row) {
            const term = digits(this.search).toLocaleLowerCase('fa');
            return (!this.size || row.size === this.size) && (!this.color || row.color === this.color)
                && (!this.selectedOnly || Number(digits(this.quantities[row.id])) > 0)
                && (!term || digits([row.name, row.sku, row.size, row.color, ...Object.values(row.options)].join(' ')).toLocaleLowerCase('fa').includes(term));
        },
        get visible() { return this.rows.filter(row => this.matches(row)); },
        get sizes() { return [...new Set(this.rows.map(row => row.size).filter(Boolean))]; },
        get colors() { return [...new Set(this.rows.map(row => row.color).filter(Boolean))]; },
        get totals() {
            let count = 0, units = 0, amount = 0n, invalid = false;
            for (const row of this.rows) {
                try { const n = quantity(this.quantities[row.id], row.stock); if(n) { count++; units += n; amount += BigInt(row.price) * BigInt(n); } }
                catch { invalid = true; }
            }
            return { count, units, amount: invalid ? '—' : amount.toLocaleString('fa-IR'), invalid };
        },
        toggle(row) { this.quantities[row.id] = Number(digits(this.quantities[row.id])) > 0 ? 0 : (row.stock > 0 ? 1 : 0); },
        selected(row) { return Number(digits(this.quantities[row.id])) > 0; },
        change(row, direction) { this.quantities[row.id] = Math.max(0, Math.min(row.stock, (Number(digits(this.quantities[row.id])) || 0) + direction)); },
        selectResults() { this.visible.filter(row => row.stock > 0).forEach(row => { if (!Number(digits(this.quantities[row.id]))) this.quantities[row.id] = 1; }); },
        clear() { this.rows.forEach(row => this.quantities[row.id] = 0); },
        paste() { try { this.quantities = pasteQuantities(this.pasteText, this.rows, this.quantities); this.error = ''; this.pasteOpen = false; } catch (error) { this.error = error.message; } },
        async apply() {
            this.error = '';
            try { this.rows.forEach(row => quantity(this.quantities[row.id], row.stock)); }
            catch (error) { this.error = error.message + ' ردیف‌های پنهان‌شده را هم بررسی کنید.'; return; }
            this.busy = true;
            try { await wire.applyVariants(this.quantities); } finally { this.busy = false; }
        },
        next(event) {
            const inputs = [...event.target.closest('tbody').querySelectorAll('input[data-variant-quantity]')].filter(input => input.getClientRects().length);
            const next = inputs[inputs.indexOf(event.target) + 1];
            next?.focus(); next?.select();
        },
    };
}

export function invoiceComposer() {
    return {
        customerOpen: false, customerActive: -1, origin: null,
        open(dialog) { if (!dialog.open) { this.origin = document.activeElement; dialog.showModal(); } },
        async close(dialog) {
            if (!dialog.open || dialog.dataset.closing) return;
            dialog.dataset.closing = 'true';
            try {
                if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                    await dialog.animate([
                        { opacity: 1, transform: 'translateX(0)' },
                        { opacity: 0, transform: dialog.classList.contains('ic-drawer') ? 'translateX(28px)' : 'translateY(8px)' },
                    ], { duration: 150, easing: 'ease-in', fill: 'forwards' }).finished;
                }
            } finally {
                dialog.close();
                dialog.getAnimations().forEach(animation => animation.cancel());
                delete dialog.dataset.closing;
            }
        },
        restore() { if (this.origin?.isConnected) this.origin.focus(); else this.$refs.addProducts?.focus(); },
        customerKey(event) {
            const buttons = [...this.$refs.customerResults?.querySelectorAll('button[data-customer]') ?? []];
            if (event.key === 'Escape') { this.customerOpen = false; return; }
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault(); this.customerOpen = true;
                this.customerActive = Math.max(0, Math.min(buttons.length - 1, this.customerActive + (event.key === 'ArrowDown' ? 1 : -1)));
                buttons[this.customerActive]?.focus();
            }
        },
    };
}

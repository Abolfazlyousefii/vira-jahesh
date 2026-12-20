export const latin = (value) =>
    String(value ?? '')
        .replace(/[۰-۹]/g, (c) => '۰۱۲۳۴۵۶۷۸۹'.indexOf(c))
        .replace(/[٠-٩]/g, (c) => '٠١٢٣٤٥٦٧٨٩'.indexOf(c));
export const normalized = (v) =>
    latin(v)
        .replace(/ي/g, 'ی')
        .replace(/ك/g, 'ک')
        .replace(/[\s‌]/g, '')
        .toLowerCase();
export function amount(v) {
    const s = latin(v).trim();
    if (!/^(?:\d+|\d{1,3}(?:[,٬]\d{3})+)$/.test(s)) return null;
    const value = Number(s.replace(/[,٬]/g, ''));
    // Mirrors Ledger::MAX_AMOUNT, so even the sum of all 100 shares is exact.
    return value > 0 &&
        value <= 1_000_000_000_000 &&
        Number.isSafeInteger(value)
        ? value
        : null;
}
export function allocation(rows, party, total) {
    if (!Number.isSafeInteger(total) || total <= 0) return null;
    const items = rows
        .filter((x) => x.eligible && x.party === party)
        .sort((a, b) => a.date.localeCompare(b.date) || a.id - b.id);
    const result = [];
    for (const x of items) {
        const part = Math.min(x.open, total);
        result.push({ sale_id: x.id, amount: part });
        total -= part;
        if (!total || result.length === 100) break;
    }
    return total ? null : result;
}
export function filtered(rows, { mode, party, q, order }) {
    const text = normalized(q);
    return rows
        .filter((x) => {
            if (party && x.party !== party) return false;
            if (
                text &&
                !normalized(
                    [x.invoice, x.customer, x.seller ?? x.cashier].join(' '),
                ).includes(text)
            )
                return false;
            switch (mode) {
                case 'open':
                    return x.eligible;
                case 'cheques':
                    return x.cheques > 0;
                case 'paid':
                case 'review':
                    return x.status === mode;
                default:
                    return true;
            }
        })
        .sort((a, b) =>
            order === 'amount'
                ? (b.open ?? b.amount) - (a.open ?? a.amount) || b.id - a.id
                : (order === 'old' ? 1 : -1) *
                  (a.date.localeCompare(b.date) || a.id - b.id),
        );
}
// JavaScript enumerates numeric IDs before the empty placeholder key.
export function optionEntries(options) {
    const entries = Object.entries(options);
    if (!Object.hasOwn(options, '')) return entries;
    return [['', options['']], ...entries.filter(([key]) => key !== '')];
}

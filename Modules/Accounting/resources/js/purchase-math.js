export const methods = {
    bank: 'حواله بانکی',
    cash: 'نقدی',
    cheque: 'چک پرداختی',
};
export const digits = (s) =>
    String(s ?? '').replace(/[۰-۹٠-٩]/g, (d) => d.charCodeAt(0) % 16);
export const norm = (s) =>
    digits(s)
        .replace(/[يى]/g, 'ی')
        .replace(/ك/g, 'ک')
        .replace(/[\s\u200c,٬-]/g, '')
        .toLowerCase();
export const sum = (rows, fn) => rows.reduce((v, r) => v + fn(r), 0);
export const empty = (vendor, today) => ({
    id: null,
    version: 0,
    vendor,
    ref: '',
    date: today,
    due: today,
    links: [],
    lines: [],
    discount: 0,
    freight: 0,
    tax: 0,
    posted: false,
    note: '',
    payments: [],
    events: [],
});
function receivedItems(db, links) {
    const map = new Map();
    for (const id of links) {
        const rec = db.receiptIndex
            ? db.receiptIndex.get(id)
            : db.receipts.find((x) => x.id === id);
        if (!rec) throw Error('رسید پیدا نشد.');
        for (const row of rec.lines) {
            if (!map.has(row.sku))
                map.set(row.sku, { ...row, qty: 0, value: 0 });
            const group = map.get(row.sku);
            group.qty += row.qty;
            group.value += row.qty * row.price;
        }
    }
    return map;
}
export function fromReceipts(db, links) {
    return [...receivedItems(db, links).values()].map(
        ({ sku, qty, value, price }) => ({
            sku,
            qty,
            price: value % qty === 0 ? value / qty : price,
        }),
    );
}
export function totals(r) {
    const subtotal = sum(r.lines, (l) => l.qty * l.price);
    const stock = subtotal - r.discount + r.freight;
    const total = stock + r.tax,
        paid = sum(r.payments, (p) => p.amount);
    return {
        subtotal,
        stock,
        total,
        paid,
        open: Math.max(0, total - paid - (r.returned || 0)),
    };
}
export function match(db, r) {
    const received = receivedItems(db, r.links);
    const orderedSkus = new Set(r.lines.map((l) => l.sku));
    const details = r.lines.map((l) => {
        const { qty = 0, value = 0 } = received.get(l.sku) ?? {};
        return {
            ...l,
            got: qty,
            delta: l.qty - qty,
            diff: qty * l.price - value,
        };
    });
    const extra = [...received.values()].filter((g) => !orderedSkus.has(g.sku));
    const complete =
        details.length > 0 &&
        orderedSkus.size === details.length &&
        details.every((l) => l.delta === 0) &&
        extra.length === 0;
    const ordered = details.length,
        got = details.filter((l) => l.got === l.qty).length;
    return {
        details,
        extra,
        complete,
        ordered,
        got,
        priceDiff: details.some((l) => l.diff !== 0),
        over: extra.length > 0 || details.some((l) => l.delta < 0),
    };
}

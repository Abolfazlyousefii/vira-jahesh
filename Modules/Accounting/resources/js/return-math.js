import { latin, normalized } from './collection-math.js';

export function quantity(raw, max) {
    const text = latin(raw).trim();
    if (!/^\d+$/.test(text)) return null;
    const value = Number(text);
    return Number.isSafeInteger(value) && value > 0 && value <= max
        ? value
        : null;
}
export function returnLimit(line) {
    return Math.max(0, Math.min(line.free, line.remaining));
}
export function selectedLines(lines, values) {
    const result = [];
    for (const [index, line] of lines.entries()) {
        const raw = latin(values[index]).trim();
        if (!raw || /^0+$/.test(raw)) continue;
        const qty = quantity(raw, returnLimit(line));
        if (!qty) return null;
        result.push({ product: line.product, qty });
    }
    return result.length ? result : null;
}
export function findRows(rows, { mode, origin, journal, q }) {
    const text = normalized(q);
    return rows.filter((x) => {
        if (
            (mode && x.status !== mode) ||
            (origin && x.origin !== origin) ||
            (journal && x.journal !== journal)
        )
            return false;
        return (
            !text ||
            [
                x.customer,
                x.supplier,
                x.invoice,
                x.sku,
                x.product,
                x.number,
                x.reference,
                x.reason,
                x.warehouse,
                x.receipt,
                ...(x.lines || []).flatMap((l) => [l.name, l.sku]),
            ].some((value) => normalized(value).includes(text))
        );
    });
}

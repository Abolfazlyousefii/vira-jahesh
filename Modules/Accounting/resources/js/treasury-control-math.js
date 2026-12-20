import { normalized } from './collection-math.js';

export function matchState(amount, lines, ids) {
    const chosen = new Set(ids);
    const candidates = lines.filter((x) => chosen.has(x.id));
    const total = candidates.reduce((n, x) => n + x.amount, 0);
    return {
        valid:
            ids.length > 0 &&
            ids.length <= 100 &&
            candidates.length === ids.length &&
            chosen.size === ids.length &&
            candidates.every(
                (x) => !x.match && Math.sign(x.amount) === Math.sign(amount),
            ) &&
            total === amount,
        total,
        diff: amount - total,
    };
}
export function lookup(fields, q) {
    const clean = (v) => normalized(v).replace(/[,٬]/g, '');
    return clean(fields.join(' ')).includes(clean(q));
}
export function filterLines(lines, row, q) {
    const suggested = new Set(row.suggested);
    return lines
        .filter(
            (x) =>
                !x.match &&
                Math.sign(x.amount) === Math.sign(row.amount) &&
                Math.abs(x.amount) <= Math.abs(row.amount) &&
                lookup(
                    [x.description, x.reference, x.number, x.date, x.amount],
                    q,
                ),
        )
        .sort(
            (a, b) => Number(suggested.has(b.id)) - Number(suggested.has(a.id)),
        );
}

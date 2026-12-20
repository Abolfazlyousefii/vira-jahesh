import test from 'node:test';
import assert from 'node:assert/strict';
import { empty, fromReceipts, match, norm, totals } from '../../Modules/Accounting/resources/js/purchase-math.js';

const db = {
    receipts: [
        { id: 1, lines: [{ sku: '001', qty: 3, price: 100 }, { sku: '002', qty: 2, price: 150 }] },
        { id: 2, lines: [{ sku: '001', qty: 1, price: 200 }] },
    ],
};
const invoice = () => ({
    ...empty(1, '1405/09/20'),
    lines: fromReceipts(db, [1, 2]),
    links: [1, 2],
});

test('matched items merge by exact SKU with a weighted price and retain leading zeroes', () => {
    const row = invoice();
    assert.deepEqual(row.lines[0], { sku: '001', qty: 4, price: 125 });
    assert.equal(match(db, row).priceDiff, false);
    assert.equal(match(db, row).complete, true);
    row.lines[0].price = 126;
    assert.equal(match(db, row).priceDiff, true);
    assert.equal(match(db, row).details[0].diff, 4);
    assert.throws(() => fromReceipts(db, [9]), /رسید/);
});

test('missing, duplicate or swapped items fail even with unchanged total quantity', () => {
    const row = invoice();
    row.lines[0].qty--;
    row.lines[1].qty++;
    assert.equal(match(db, row).complete, false);
    row.lines.pop();
    assert.equal(match(db, row).extra.length, 1);
    const duplicate = invoice();
    duplicate.lines.push(duplicate.lines[0]);
    assert.equal(match(db, duplicate).complete, false);
});

test('discount, seller delivery, tax and partial payments remain separate', () => {
    const row = { ...invoice(), discount: 10, freight: 20, tax: 30, payments: [{ amount: 105 }, { amount: 50 }] };
    assert.deepEqual(totals(row), { subtotal: 800, stock: 810, total: 840, paid: 155, open: 685 });
    assert.equal(norm('ف-١٢۳'), norm('ف 123'));
});

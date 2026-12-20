import test from 'node:test';
import assert from 'node:assert/strict';
import { totals } from '../../Modules/Accounting/resources/js/purchase-math.js';
import {
    quantity,
    returnLimit,
    findRows,
    selectedLines,
} from '../../Modules/Accounting/resources/js/return-math.js';

test('purchase refunds never turn a supplier credit into another payable', () => {
    const row = {
        lines: [{ qty: 10, price: 200 }],
        payments: [{ amount: 1800 }],
        discount: 0,
        freight: 0,
        tax: 0,
    };
    assert.equal(totals({ ...row, returned: 70 }).open, 130);
    assert.equal(totals({ ...row, returned: 250 }).open, 0);
    assert.equal(totals({ ...row, returned: 250 }).total, 2000);
});
test('return quantities respect both receipt remainder and unreserved units, including Persian digits', () => {
    const lines = [
        { product: 8, free: 5, remaining: 2 },
        { product: 9, free: 1, remaining: 7 },
    ];
    assert.equal(returnLimit(lines[1]), 1);
    assert.deepEqual(selectedLines(lines, ['۲', '']), [{ product: 8, qty: 2 }]);
    assert.deepEqual(selectedLines(lines, ['0', '١']), [
        { product: 9, qty: 1 },
    ]);
    for (const invalid of ['-1', '1.1', '2e1', '۳', 'abc'])
        assert.equal(selectedLines(lines, [invalid, '1']), null);
    assert.equal(quantity('۰', 2), null);
    assert.equal(selectedLines(lines, ['', '']), null);
});
test('return search combines origin, tab and Persian SKU or invoice, including receipt lines', () => {
    const rows = [
        {
            invoice: 'PI-00001',
            origin: 1,
            status: 'posted',
            journal: 11,
            lines: [{ sku: '7681' }],
        },
        {
            invoice: 'PI-00002',
            origin: 2,
            status: 'posted',
            journal: 12,
            customer: 'مشتری',
        },
    ];
    assert.deepEqual(findRows(rows, { mode: 'posted', q: '۷۶۸۱' }), [rows[0]]);
    assert.deepEqual(
        findRows(rows, { mode: 'posted', q: 'مشتري', origin: 1 }),
        [],
    );
    assert.deepEqual(findRows(rows, { mode: 'posted', journal: 12 }), [
        rows[1],
    ]);
    assert.deepEqual(findRows(rows, { mode: 'pending' }), []);
});

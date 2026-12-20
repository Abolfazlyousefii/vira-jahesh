import test from 'node:test';
import assert from 'node:assert/strict';
import {
    allocation,
    amount,
    filtered,
    optionEntries,
} from '../../Modules/Accounting/resources/js/collection-math.js';
test('exact tomans accept grouped Persian numbers and reject malformed amounts, signs, decimals and overflow', () => {
    assert.equal(amount('۱٬۲۰۰٬۰۰۰'), 1200000);
    assert.equal(amount('٥٠٠'), 500);
    assert.equal(amount('۱۰۰۰۰۰۰۰۰۰۰۰۰'), 1_000_000_000_000);
    for (const bad of [
        '',
        '1,50',
        '-1',
        '1.2',
        '۹۰۰۷۱۹۹۲۵۴۷۴۰۹۹۳',
        '+5',
        '1e4',
        '۱۰۰۰۰۰۰۰۰۰۰۰۱',
        '۰',
    ])
        assert.equal(amount(bad), null);
});
const rows = [
    {
        id: 2,
        invoice: '00002',
        date: '1405/02/02',
        customer: 'شرکت کیان',
        party: 5,
        status: 'partial',
        open: 60,
        eligible: true,
        cheques: 10,
    },
    {
        id: 1,
        invoice: '00001',
        date: '1405/02/01',
        customer: 'شرکت کیان',
        party: 5,
        status: 'open',
        open: 100,
        eligible: true,
        cheques: 0,
    },
    {
        id: 3,
        party: 6,
        customer: 'موج',
        status: 'paid',
        open: 0,
        eligible: false,
        cheques: 0,
    },
];
test('oldest first allocation does not consume an unrelated invoice and rejects excess', () => {
    assert.deepEqual(allocation(rows, 5, 120), [
        { sale_id: 1, amount: 100 },
        { sale_id: 2, amount: 20 },
    ]);
    assert.equal(allocation(rows, 5, 180), null);
    assert.equal(allocation(rows, 6, 1), null);
});
test('partial invoices with a held cheque are available under both filters, search normalizes digits and letters', () => {
    assert.equal(filtered(rows, { mode: 'cheques', q: 'كيان' }).length, 1);
    assert.equal(filtered(rows, { mode: 'open', q: '۰۰۰۰۱' }).length, 1);
    assert.equal(filtered(rows, { mode: 'open', q: 'موج' }).length, 0);
});
test('a numeric terminal does not become an implicit choice when its placeholder is supplied first', () => {
    assert.deepEqual(optionEntries({ '': 'انتخاب کنید', 12: 'پایانه نمونه' }), [
        ['', 'انتخاب کنید'],
        ['12', 'پایانه نمونه'],
    ]);
    assert.deepEqual(
        optionEntries({ cash: 'نقدی', bank: 'بانک' }).map(([k]) => k),
        ['cash', 'bank'],
    );
});

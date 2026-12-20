import test from 'node:test';
import assert from 'node:assert/strict';
import {
    sample,
    calculate,
    add,
    post,
    resolveCost,
    groupSales,
    allocate,
    dispatch,
} from './cost.mjs';

test('moving average on one variant, distinct from other colours and warehouses', () => {
    const b = sample(),
        a = calculate(b);
    const row = a.stock.find((x) => x.key === '0:0');
    assert.deepEqual([row.qty, row.value, row.avg], [150, 18000000, 120000]);
    const sale = a.sales.find((x) => x.item === 0);
    assert.deepEqual(
        [sale.cost, sale.revenue, sale.revenue - sale.cost],
        [6000000, 10000000, 4000000],
    );
    assert.equal(a.stock.find((x) => x.key === '1:0').qty, 40);
});
test('pricing posts exactly once without changing physical inventory; mix of blocked and eligible is atomic', () => {
    const b = sample(),
        a = calculate(b),
        id = a.sales.find((x) => x.item === 0).id;
    const blocked = a.sales.find((x) => x.cost === null);
    assert.throws(() => post(b, [id, blocked.id]));
    assert.deepEqual(b, sample());
    assert.throws(() => post(b, [id, id]));
    const j = post(b, [id]);
    assert.equal(j.amount, 6000000);
    assert.throws(() => post(b, [id]));
    assert.equal(calculate(b).gap, a.gap - 6000000);
    assert.deepEqual(calculate(b).stock, a.stock);
});
test('missing basis leaves downstream cost unknown, then catches up and balances book', () => {
    const b = sample(),
        a = calculate(b);
    for (const x of a.missing) resolveCost(b, x.id, 60000);
    const c = calculate(b);
    assert.equal(c.missing.length, 0);
    assert.ok(c.sales.every((x) => x.cost > 0));
    post(
        b,
        c.sales.filter((x) => !x.journal).map((x) => x.id),
    );
    const final = calculate(b);
    assert.equal(final.gap, 0);
    assert.equal(final.confirmed, final.estimated);
    assert.throws(() => resolveCost(b, a.missing[0].id, 70000));
});
test('transfer carries value without profit, and sale without cost is excluded from known margins', () => {
    const b = sample(),
        a = calculate(b);
    add(b, { kind: 'transfer', wh: 0, item: 0, qty: 10, to: 1 });
    const c = calculate(b);
    assert.equal(c.value, a.value);
    assert.equal(c.confirmed, a.confirmed);
    assert.equal(c.stock.find((x) => x.key === '1:0').qty, 50);
    assert.throws(() =>
        add(b, { kind: 'transfer', wh: 0, item: 0, qty: 1, to: 0 }),
    );
    assert.throws(() =>
        add(b, { kind: 'sale', wh: 0, item: 0, qty: 141, price: 200000 }),
    );
    for (const key of ['item', 'category', 'customer', 'seller', 'invoice']) {
        const groups = groupSales(c.sales, key);
        assert.equal(
            groups.reduce((a, x) => a + x.profit, 0),
            c.estimated,
        );
    }
});
test('purchase costs include freight less discount, excluding recoverable tax, with integer residual on liquidation', () => {
    const b = sample();
    add(b, {
        kind: 'buy',
        wh: 0,
        item: 0,
        qty: 2,
        price: 100000,
        freight: 1001,
        discount: 2000,
        tax: 20000,
    });
    assert.equal(
        calculate(b).stock.find((x) => x.key === '0:0').value,
        18199001,
    );
    assert.equal(allocate(10, 3, 1), 3);
    assert.equal(allocate(7, 2, 2), 7);
    assert.equal(allocate(888888888888881, 7575, 7575), 888888888888881);
    assert.throws(() =>
        add(b, {
            kind: 'buy',
            wh: 0,
            item: 0,
            qty: 1,
            price: 10,
            discount: 11,
        }),
    );
});
test('a pending invoice can only issue stock once', () => {
    const b = sample(),
        p = b.waiting[0],
        a = calculate(b);
    dispatch(b, p.id);
    assert.equal(calculate(b).sales.length, a.sales.length + 1);
    assert.throws(() => dispatch(b, p.id));
});

test('a new receipt cannot bury an unknown opening cost or dilute reconciliation', () => {
    const b = sample();
    assert.throws(() =>
        add(b, { kind: 'buy', wh: 0, item: 5, qty: 1, price: 300 }),
    );
    assert.equal(
        calculate(b).gap,
        calculate(b).pending.reduce((s, x) => s + x.cost, 0),
    );
});
test('independent missing sales remain excluded from profit and new openings cannot overwrite prior movements', () => {
    const b = sample(),
        s = calculate(b);
    assert.equal(s.unknown.length, 1);
    assert.throws(() =>
        add(b, { kind: 'opening', wh: 0, item: 0, qty: 10, price: 100 }),
    );
    add(b, { kind: 'opening', wh: 1, item: 5, qty: 20, price: 100 });
    assert.equal(calculate(b).gap, s.gap);
});

import assert from 'node:assert/strict';
import test from 'node:test';
import { createDemo, changeOrder, formatBalance } from './workflow.js';

test('finance must cover the amount and register a journal before warehouse sees an order', () => {
    const orders = createDemo();
    const order = orders.find(item => item.number === '10481');
    assert.throws(() => changeOrder(order, 'approve'), /دریافت/);
    assert.throws(() => changeOrder(order, 'payment', { kind: 'cheque', amount: 1 }), /شماره/);
    const balance = formatBalance(order).remaining;
    assert.throws(() => changeOrder(order, 'payment', { kind: 'cash', amount: balance + 1 }), /مانده/);
    changeOrder(order, 'payment', { kind: 'cheque', amount: balance, ref: '21004023', due: '1405/10/15' });
    assert.equal(formatBalance(order).remaining, 0);
    assert.equal(formatBalance(order).cheques, balance);
    assert.throws(() => changeOrder(order, 'approve'), /حسابداری/);
    changeOrder(order, 'journal');
    changeOrder(order, 'approve');
    assert.equal(order.stage, 'pick');
    assert.equal(order.outbound, null);
    assert.throws(() => changeOrder(order, 'approve'), /مرحله/);
});

test('pick shortage blocks packing and dispatch creates a single outbound document', () => {
    const order = createDemo().find(item => item.stage === 'pick');
    changeOrder(order, 'shortage', { reason: 'کسری یک قلم' });
    assert.throws(() => changeOrder(order, 'finishPick'), /کسری/);
    changeOrder(order, 'resolveShortage');
    assert.throws(() => changeOrder(order, 'finishPick'), /اقلام/);
    order.items.forEach((_, index) => changeOrder(order, 'pickItem', { index, checked: true }));
    changeOrder(order, 'finishPick');
    assert.throws(() => changeOrder(order, 'pack', { boxes: 0 }), /بسته/);
    changeOrder(order, 'pack', { boxes: 2 });
    assert.equal(order.outbound, null);
    assert.throws(() => changeOrder(order, 'ship', { method: 'courier' }), /رهگیری/);
    changeOrder(order, 'ship', { method: 'courier', ref: 'QA-108' });
    assert.equal(order.stage, 'done');
    assert.ok(order.outbound.number.startsWith('WH-'));
    assert.throws(() => changeOrder(order, 'ship', { method: 'pickup' }), /مرحله/);
});

test('finance can return an unposted document with a reason and accept it back', () => {
    const order = createDemo().find(item => item.stage === 'finance');
    assert.throws(() => changeOrder(order, 'return'), /دلیل/);
    changeOrder(order, 'return', { reason: 'نیاز به اصلاح مبلغ' });
    assert.equal(order.stage, 'returned');
    changeOrder(order, 'resubmit');
    assert.equal(order.stage, 'finance');
    assert.equal(order.history.at(-1).title, 'ارسال مجدد به مالی');
});

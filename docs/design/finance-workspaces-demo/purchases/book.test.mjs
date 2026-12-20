import test from 'node:test';
import assert from 'node:assert/strict';
import * as B from './book.mjs';

const sample = () => {
    const db = B.fixture();
    return [db, structuredClone(db.invoices[0])];
};
test('partial deliveries stay out of the book, three receipts reconcile once without new stock', () => {
    const [db, row] = sample(),
        original = structuredClone(db.receipts);
    assert.equal(B.totals(row).total, 100000000);
    assert.equal(B.match(db, row).complete, false);
    assert.throws(() => B.post(db, row, []), /تحویل/);
    row.links.push(318);
    assert.equal(B.match(db, row).complete, true);
    const payments = B.example();
    const posted = B.post(db, row, payments);
    assert.equal(B.totals(posted).open, 30000000);
    assert.deepEqual(db.receipts, original);
    assert.throws(() => B.post(db, row, payments), /قطعی/);
    assert.equal(
        B.journal(posted).reduce((a, r) => a + r.debit - r.credit, 0),
        0,
    );
    assert.equal(B.journal(posted).filter((r) => r.code === '2102')[0].credit, 40000000);
});
test('receipts must be unique, available, from the right supplier and match by SKU', () => {
    const [db, row] = sample();
    row.links.push(row.links[0]);
    assert.throws(() => B.validate(db, row), /تکراری/);
    row.links = [db.invoices[1].links[0]];
    assert.throws(() => B.validate(db, row), /تأمین‌کننده|استفاده/);
    row.links = [318];
    row.lines[0].sku = 'invalid';
    assert.equal(B.match(db, row).complete, false);
    row.lines = B.fromReceipts(db, [318]);
    row.id = 999;
    row.ref = 'جدید';
    B.save(db, row);
    const next = structuredClone(db.invoices.find((x) => x.id === 128));
    next.links.push(318);
    assert.throws(() => B.validate(db, next), /استفاده/);
});
test('duplicates, bad dates, excess payment and missing check details are refused', () => {
    const [db, row] = sample();
    row.links.push(318);
    assert.throws(() => B.validate(db, { ...row, id: 0, links: [], ref: ' ۴۵۸۱ ' }), /تکراری/);
    assert.throws(() => B.validate(db, { ...row, date: '1405/07/31' }), /تاریخ/);
    assert.throws(() => B.validate(db, { ...row, discount: 100000001 }), /تخفیف/);
    assert.throws(() => B.post(db, row, [{ method: 'cash', amount: 100000001 }]), /بیشتر/);
    assert.throws(() => B.post(db, row, [{ method: 'cheque', amount: 100, bank: B.banks[0] }]), /چک/);
    assert.equal(db.invoices[0].posted, false);
});
test('posting separates eligible tax and later payments do not duplicate the purchase', () => {
    const [db, row] = sample();
    row.links.push(318);
    Object.assign(row, { tax: 2500, discount: 4500, freight: 1000 });
    const p = B.post(db, row, []);
    const id = p.id;
    assert.equal(B.totals(p).open, 99999000);
    assert.equal(B.journal(p)[0].debit, 99996500);
    assert.equal(B.journal(p)[1].debit, 2500);
    const settled = B.settle(db, id, [{ method: 'cash', amount: 99999000 }]);
    assert.equal(B.totals(settled).open, 0);
    assert.equal(B.journal(settled).filter((r) => r.code === '1301').length, 1);
    assert.throws(() => B.settle(db, id, [{ method: 'cash', amount: 1 }]), /بیشتر/);
});
test('price discrepancy needs an explanation, matched quantities alone are insufficient', () => {
    const db = B.fixture(),
        row = structuredClone(db.invoices.find((i) => !i.posted && B.match(db, i).priceDiff));
    assert.throws(() => B.post(db, row, []), /اختلاف/);
    row.note = 'تخفیف توافقی در فاکتور نهایی';
    assert.ok(B.post(db, row, []).posted);
});

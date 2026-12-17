import test from 'node:test';
import assert from 'node:assert/strict';
import { expenseSummary } from '../../Modules/Accounting/resources/assets/expense-summary.js';

test('expense preview requires valid whole tomans and reads both local digit sets', () => {
    const preview = expenseSummary();
    assert.equal(preview.money('۱۲۳٬۴۵۶'), 123456);
    assert.equal(preview.money('١٢٠٠'), 1200);
    for (const bad of ['12,34', '0', '-1', '1e5', '12.3', '1000000000001', '']) {
        assert.equal(preview.money(bad), null);
    }
});

test('split remainder and over-allocation are distinct from an unfinished row', () => {
    const ui = expenseSummary();
    const form = {amount: '۹۵۰۰۰', split: [{amount: '40000'}, {amount: ''}]};
    assert.equal(ui.difference(form), null);
    form.split[1].amount = '۵۰٬۰۰۰';
    assert.equal(ui.difference(form), 5000);
    form.split[1].amount = '۵۵٬۰۰۰';
    assert.equal(ui.difference(form), 0);
    form.split[1].amount = '۶۰٬۰۰۰';
    assert.equal(ui.difference(form), -5000);
});

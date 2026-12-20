import test from 'node:test';
import assert from 'node:assert/strict';
import {
    matchState,
    lookup,
    filterLines,
} from '../../Modules/Accounting/resources/js/treasury-control-math.js';

test('bulk reconciliation rejects stale, repeated and wrong direction entries', () => {
    const rows = [
        { id: 1, amount: 42 },
        { id: 2, amount: 57 },
        { id: 3, amount: -42 },
        { id: 4, amount: 42, match: 8 },
    ];
    assert.deepEqual(matchState(99, rows, [1, 2]), {
        valid: true,
        total: 99,
        diff: 0,
    });
    assert.equal(matchState(99, rows, [2]).diff, 42);
    for (const ids of [[1, 1], [4], [5], [1, 3], [2, 3], []])
        assert.equal(matchState(42, rows, ids).valid, false);
    assert.equal(matchState(-42, rows, [3]).valid, true);
});
test('search unifies Persian characters, numerals and formatting without searching hidden fields', () => {
    assert.ok(lookup(['بانك', '۰۰۴۴', 120000], 'بانک 0044'));
    assert.ok(lookup([120000], '۱۲۰٬۰۰۰'));
    const lines = [
        { id: 3, amount: 50, description: 'فروش' },
        { id: 1, amount: -60 },
        { id: 2, amount: 60, match: 1 },
        { id: 5, amount: 120, reference: '0077' },
    ];
    assert.deepEqual(
        filterLines(lines, { amount: 120, suggested: [5] }, '').map(
            (l) => l.id,
        ),
        [5, 3],
    );
    assert.equal(filterLines(lines, { amount: 120 }, 'فروش')[0].id, 3);
});

import test from 'node:test';
import assert from 'node:assert/strict';
import { catalogMatrix } from '../../resources/js/catalog-matrix.js';
test('new products start blank, value picks build a precise group and individual edits survive review', () => {
    const axes = [
        ['A12', 'A14'],
        ['سبز', 'آبی'],
        ['بزرگ', 'کوچک'],
    ].map((values, i) => ({ name: String(i), values }));
    const ui = catalogMatrix({ axes, selected: [], locked: [] });
    ui.startGroups();
    assert.equal(ui.chosen.size, 0);
    assert.equal(ui.nextAxis, '0');
    ui.pick(0, 0);
    ui.pick(1, 0);
    assert.equal(ui.nextAxis, '2');
    ui.pickAll(2, true);
    assert.deepEqual([...ui.chosen], ['0:0:0', '0:0:1']);
    ui.pickAll(0, true);
    ui.pickAll(1, true);
    assert.equal(ui.chosen.size, 8);
    ui.setExact(true);
    ui.filter = 'a۱۲ سبز';
    assert.equal(ui.filteredPoints.length, 2);
    ui.togglePoints(ui.filteredPoints, false);
    assert.equal(ui.chosen.size, 6);
    ui.setExact(false);
    assert.equal(ui.chosen.size, 6);
    assert.equal(ui.kept.size, 6);
    ui.pick(0, 0);
    ui.pick(1, 0);
    ui.pick(2, 1);
    assert.equal(ui.chosen.size, 7);
    const saved = catalogMatrix({
        axes,
        selected: [[0, 0, 0]],
        locked: [[0, 0, 0]],
    });
    saved.startGroups();
    saved.allCombinations();
    assert.equal(saved.chosen.size, 8);
    saved.clearPicks();
    assert.deepEqual([...saved.chosen], ['0:0:0']);
    saved.togglePoints(saved.filteredPoints, false);
    assert.equal(saved.chosen.size, 1);
    assert.equal(
        catalogMatrix({
            axes: Array(12).fill(axes[0]),
            selected: [],
            locked: [],
        }).compact,
        false,
    );
});
const axis = (n) => ({
    name: 'درجه',
    values: Array.from({ length: n }, (_, i) => String(i)),
});
test('reopening a selection with exceptions shows the actual ticks even in a large catalog', () => {
    for (const n of [3, 1000]) {
        const selected = [
            [0, 0],
            [1, 0],
            [1, n - 1],
        ];
        const ui = catalogMatrix({
            axes: [axis(n), axis(n)],
            selected,
            locked: [],
        });
        ui.initPicker();
        assert.equal(ui.exact, true);
        assert.equal(ui.onlyChosen, true);
        assert.deepEqual(ui.filteredPoints, selected);
        ui.setExact(false);
        assert.equal(ui.kept.size, 3);
        assert.equal(ui.ready, true);
        ui.pick(0, 2);
        assert.equal(ui.ready, false);
        ui.pick(1, 1);
        assert.equal(ui.chosen.size, 4);
        assert.ok(!ui.chosen.has('0:' + (n - 1)));
    }
});
test('large catalogs filter values by Persian digits and never expand an oversized selection', async () => {
    const ui = catalogMatrix({
        axes: [axis(1000), axis(1000)],
        selected: [],
        locked: [],
    });
    ui.startGroups();
    ui.queries[0] = '۹۹۹';
    ui.pickAll(0, true);
    ui.pickAll(1, true);
    assert.equal(ui.chosen.size, 1000);
    ui.queries[0] = '';
    ui.pickAll(0, true);
    assert.equal(ui.chosen.size, 1000);
    assert.equal(ui.picks[0].size, 1);
    assert.ok(ui.message);
    ui.queries[1] = '۰';
    ui.pickAll(1, false);
    assert.ok(!ui.chosen.has('999:0'));
    assert.ok(ui.chosen.has('999:1'));
    const before = ui.chosen.size;
    await ui.apply({
        applyMatrix: async (rows) => assert.equal(rows.length, before),
    });
});
test('reopening pricing restores exact choices and a new private value joins the current set', async () => {
    const ui = catalogMatrix({
        axes: [axis(3)],
        selected: [[0], [1]],
        locked: [],
    });
    ui.startGroups();
    assert.deepEqual([...ui.picks[0]], [0, 1]);
    ui.pick(0, 1);
    ui.newValue = 'تازه';
    await ui.append({ appendMatrixValue: async () => ({ value: 'تازه' }) });
    assert.deepEqual([...ui.chosen], ['0', '3']);
    ui.clearPicks();
    let called = false;
    await ui.apply({
        applyMatrix: async () => {
            called = true;
        },
    });
    assert.equal(called, false);
});
test('matrix keeps saved rows, selects only matches across pages and separates slices', () => {
    const ui = catalogMatrix({
        axes: [axis(80), axis(4), axis(2)],
        selected: [[0, 1, 0]],
        locked: [[0, 1, 0]],
    });
    ui.bulk(false);
    assert.equal(ui.chosen.size, 1);
    ui.slice[0] = 1;
    ui.toggleGroup(null, 2);
    assert.equal(ui.chosen.size, 81);
    ui.filter = '۲';
    ui.bulk(false);
    assert.equal(ui.chosen.size, 64);
    assert.ok(ui.chosen.has('0:1:0'));
    assert.ok(!ui.chosen.has('2:2:1'));
});
test('oversized selections are atomic, one-dimensional zero and copies are retained', async () => {
    const ui = catalogMatrix({
        axes: [axis(1000), axis(1000)],
        selected: [],
        locked: [],
    });
    ui.bulk(true);
    assert.equal(ui.chosen.size, 0);
    assert.ok(ui.message);
    const one = catalogMatrix({ axes: [axis(5)], selected: [[0]], locked: [] });
    one.source = '1';
    await one.copy({ copyCoordinates: async () => [[0], [4]] });
    assert.equal(one.chosen.size, 2);
    assert.deepEqual(one.rows, [0, 1, 2, 3, 4]);
    assert.equal(one.key(0, 0), '0');
});

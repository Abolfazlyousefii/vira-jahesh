import test from 'node:test';
import assert from 'node:assert/strict';
import { catalogMatrix } from '../../resources/js/catalog-matrix.js';
test('compact selection supports every axis, combined search and locked combinations', () => {
    const axes = [
        ['A12', 'A14'],
        ['سبز', 'آبی'],
        ['بزرگ', 'کوچک'],
    ].map((values, i) => ({ name: String(i), values }));
    const ui = catalogMatrix({ axes, selected: [], locked: [] });
    ui.startGroups();
    assert.equal(ui.chosen.size, 8);
    ui.filter = 'a۱۲ سبز';
    assert.equal(ui.filteredPoints.length, 2);
    ui.togglePoints(ui.filteredPoints, false);
    assert.equal(ui.chosen.size, 6);
    const saved = catalogMatrix({
        axes,
        selected: [[0, 0, 0]],
        locked: [[0, 0, 0]],
    });
    saved.startGroups();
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
    await one.copy({ copyCoordinates: async () => [[0], [4]] });
    assert.equal(one.chosen.size, 2);
    assert.deepEqual(one.rows, [0, 1, 2, 3, 4]);
    assert.equal(one.key(0, 0), '0');
});

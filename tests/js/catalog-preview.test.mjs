import test from 'node:test';
import assert from 'node:assert/strict';
import '../../Modules/Catalog/resources/assets/preview/model.js';

test('one attribute forms one group and a price being typed is never overwritten by a bulk update', async () => {
    const preview = { viraPreviewModel: globalThis.viraPreviewModel, ViraPreviewArt: { url: () => '' } };
    globalThis.window = preview;
    try {
        await import('../../Modules/Catalog/resources/assets/preview/workspace.js');
        const editor = preview.viraCatalogPreview();
        editor.tell = () => {};
        editor.form.kind = 'variants';
        editor.axisName = 'گنجایش';
        editor.axisValues = '۲۵۰، ۳۵۰، ۴۵۰';
        editor.addAxis();
        assert.equal(editor.groups.length, 1);
        assert.equal(editor.groups[0].name, 'گنجایش');
        editor.onlyEmpty = true;
        const first = editor.selected[0];
        editor.focusedPrice = editor.keyOf(first.options);
        first.price = '۲۷۵۰۰۰';
        assert.equal(editor.visiblePrices.length, 3);
        assert.equal(editor.priceRows.length, 2);
        editor.focusedPrice = '';
        assert.equal(editor.visiblePrices.length, 2);
        editor.bulk = '۳۳۵۰۰۰';
        editor.fillPrices();
        assert.deepEqual(
            editor.selected.map((row) => editor.amount(row.price)),
            [275000, 335000, 335000],
        );
    } finally {
        delete globalThis.window;
    }
});

const { samples, combinations, normalize, amount, balance } = globalThis.viraPreviewModel;

test('seven independent demo families, stable codes, accurate available stock', () => {
    const products = samples();
    const rows = products.flatMap((p) => p.rows);
    assert.equal(products.length, 7);
    assert.equal(rows.length, 302);
    assert.equal(new Set(rows.map((r) => r.code)).size, rows.length);
    assert.ok(rows.every((r) => balance([r], '').free >= 0));
    const isLow = (product) =>
        product.rows.some((row) => {
            const { free } = balance([row], '');
            return free > 0 && free <= product.min;
        });
    assert.ok(products.some(isLow));
    assert.ok(products.some((p) => p.rows.length > 1 && !isLow(p) && balance(p.rows, '').free > 0));
    const fixture = [
        {
            stock: [
                [20, 2, 5],
                [5, 0, 0],
            ],
        },
    ];
    assert.deepEqual(balance(fixture, '0'), { physical: 20, blocked: 2, reserved: 5, free: 13 });
    assert.equal(balance(fixture, '').free, 18);
    products[0].rows.pop();
    assert.equal(samples().flatMap((p) => p.rows).length, 302);
});

test('combinations are dynamic, bounded, and do not depend on specific attribute names', () => {
    const axes = [
        ['a', 'b'],
        ['S', 'M', 'L'],
        ['0', '1'],
    ].map((values, i) => ({ name: String(i), values }));
    assert.equal(combinations(axes).length, 12);
    assert.equal(combinations([{ values: [] }]).length, 0);
    assert.equal(combinations(Array(11).fill({ values: ['x', 'y'] })).length, 0);
    assert.equal(normalize('  كد ۰۱٢  '), 'کد 012');
    assert.equal(amount('۰'), 0);
    assert.equal(amount('۳۴۵٬۰۰۰'), 345000);
    for (const text of ['', '-1', '1.5', '3a', '9999999999999999999999']) assert.equal(amount(text), null);
});

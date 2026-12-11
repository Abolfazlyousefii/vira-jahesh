import test from 'node:test';
import assert from 'node:assert/strict';
import { productMenuPlacement, productRowMenu } from '../../resources/js/product-row-menu.js';

test('operations stay below their trigger, even near the viewport bottom', () => {
    const placement = productMenuPlacement({ left: 140, bottom: 560 }, 1280, 650);
    assert.equal(placement.top, 566);
    assert.equal(placement.left, 140);
    assert.equal(placement.maxHeight, 76);
});

test('operations fit horizontally on narrow screens without moving above the button', () => {
    const placement = productMenuPlacement({ left: 330, bottom: 220 }, 390, 844);
    assert.equal(placement.left, 162);
    assert.equal(placement.top, 226);
    assert.equal(placement.width, 220);
    assert.ok(placement.top + placement.maxHeight <= 836);
});

test('page scrolling dismisses a detached menu while scrolling its own options does not', () => {
    const ui = productRowMenu();
    ui.$refs = { menu: { contains: target => target === 'option' } };
    ui.open = true;
    ui.onScroll({ target: 'option' });
    assert.equal(ui.open, true);
    ui.onScroll({ target: 'page' });
    assert.equal(ui.open, false);
});

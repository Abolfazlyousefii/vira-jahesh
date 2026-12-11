import test from 'node:test';
import assert from 'node:assert/strict';
import { commerceDialog, preserveCommerceDialogFocus } from '../../resources/js/commerce-dialogs.js';

test('opening a commerce dialog captures its opener once and restores focus without scrolling', () => {
    const ui = commerceDialog();
    let restored = null;
    const opener = { isConnected: true, focus(options) { restored = options; } };
    const dialog = { open: false, ownerDocument: { activeElement: opener }, showModal() { this.open = true; } };
    ui.open(dialog);
    dialog.ownerDocument.activeElement = { isConnected: true, focus() { throw new Error('Do not replace the real opener'); } };
    ui.open(dialog);
    ui.restore();
    assert.deepEqual(restored, { preventScroll: true });
    assert.equal(ui.opener, null);
});

test('removing a conditional dialog restores its connected opener and detached openers are safe', () => {
    const ui = commerceDialog();
    let focused = false;
    ui.opener = { isConnected: true, focus() { focused = true; } };
    ui.destroy();
    assert.equal(focused, true);
    ui.opener = { isConnected: false, focus() { throw new Error('Detached opener'); } };
    assert.doesNotThrow(() => ui.restore());
});

test('focus recovery prefers the invalid field and otherwise honors autofocus before the close button', () => {
    for (const selector of ['[aria-invalid="true"]', '[autofocus]']) {
        let focused = '';
        const desired = { focus() { focused = selector; } };
        const firstControl = { focus() { focused = 'close'; } };
        const dialog = { contains: () => false, querySelector(query) { return query === selector ? desired : query.includes('button') ? firstControl : null; } };
        preserveCommerceDialogFocus({ querySelectorAll: () => [dialog], activeElement: {} });
        assert.equal(focused, selector);
    }
});

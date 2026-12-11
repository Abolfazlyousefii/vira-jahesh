import test from 'node:test';
import assert from 'node:assert/strict';
import { commerceDialog, preserveCommerceDialogFocus, trapCommerceDialogTab } from '../../resources/js/commerce-dialogs.js';

test('restores focus inside the top commerce dialog after a response replaces a focused control', () => {
    let focused = false;
    const target = { focus() { focused = true; } };
    const lower = { contains: () => false, querySelector() { throw new Error('Background dialog must stay inactive'); } };
    const upper = { contains: () => false, querySelector: () => target };
    preserveCommerceDialogFocus({ querySelectorAll: () => [lower, upper], activeElement: {} });
    assert.equal(focused, true);
});

test('keeps focus on an existing form control and ignores pages without an open commerce dialog', () => {
    preserveCommerceDialogFocus({ querySelectorAll: () => [], activeElement: {} });
    preserveCommerceDialogFocus({ querySelectorAll: () => [{ contains: () => true, querySelector() { throw new Error('Do not steal active focus'); } }], activeElement: {} });
});

test('Tab and Shift+Tab wrap inside the active commerce dialog', () => {
    let focus = '';
    const first = { getClientRects: () => [1], focus() { focus = 'first'; } };
    const last = { getClientRects: () => [1], focus() { focus = 'last'; } };
    const root = { activeElement: first, querySelectorAll: () => [{ querySelectorAll: () => [first, last] }] };
    let prevented = false;
    trapCommerceDialogTab({ key: 'Tab', shiftKey: true, preventDefault() { prevented = true; } }, root);
    assert.equal(focus, 'last');
    assert.equal(prevented, true);
    root.activeElement = last;
    trapCommerceDialogTab({ key: 'Tab', shiftKey: false, preventDefault() {} }, root);
    assert.equal(focus, 'first');
});

test('async dialog restores the captured trigger even if a pending request disabled it', () => {
    let focused = false;
    const trigger = { isConnected: true, focus() { focused = true; } };
    const dialog = { open: false, ownerDocument: { activeElement: {} }, showModal() { this.open = true; } };
    const state = commerceDialog();
    state.open(dialog, trigger);
    state.restore();
    assert.equal(focused, true);
    assert.equal(state.opener, null);
});

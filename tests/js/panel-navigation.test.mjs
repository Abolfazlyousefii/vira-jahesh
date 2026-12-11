import test from 'node:test';
import assert from 'node:assert/strict';
import { panelNavigation, trapPanelNavigationTab } from '../../resources/js/panel-navigation.js';

test('mobile navigation wraps focus at both ends and ignores hidden or inert controls', () => {
    let focused = '';
    const first = { disabled: false, getClientRects: () => [1], closest: () => null, focus() { focused = 'first'; } };
    const last = { ...first, focus() { focused = 'last'; } };
    const hidden = { ...first, getClientRects: () => [] };
    const root = { ownerDocument: { activeElement: last }, querySelectorAll: () => [first, hidden, last] };
    let prevented = false;
    trapPanelNavigationTab({ shiftKey: false, preventDefault() { prevented = true; } }, root);
    assert.equal(focused, 'first');
    assert.equal(prevented, true);
    root.ownerDocument.activeElement = first;
    trapPanelNavigationTab({ shiftKey: true, preventDefault() {} }, root);
    assert.equal(focused, 'last');
});

test('empty navigation and middle controls do not intercept Tab', () => {
    const event = { preventDefault() { throw new Error('Unexpected interception'); } };
    trapPanelNavigationTab(event, { querySelectorAll: () => [], ownerDocument: {} });
});

test('search focuses the shared input and restores only a visible mobile trigger', () => {
    const previousWindow = globalThis.window;
    try {
        for (const width of [390, 1440]) {
            globalThis.window = { innerWidth: width };
            const ui = panelNavigation();
            let inputFocused = false;
            let triggerFocused = false;
            ui.$nextTick = callback => callback();
            ui.$refs = { searchInput: { focus() { inputFocused = true; } }, mobileSearchToggle: { focus() { triggerFocused = true; } } };
            ui.quickOpen = true;
            ui.openSearch();
            assert.equal(inputFocused, true);
            assert.equal(ui.quickOpen, false);
            assert.equal(ui.mobileSearch, width <= 920);
            ui.closeSearch();
            assert.equal(ui.searchOpen, false);
            assert.equal(triggerFocused, width <= 920);
        }
    } finally {
        if (previousWindow === undefined) delete globalThis.window;
        else globalThis.window = previousWindow;
    }
});

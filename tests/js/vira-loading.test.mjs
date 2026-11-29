import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';

function harness({ ready = 'complete', present = true } = {}) {
    const source = readFileSync(new URL('../../public/js/vira-loading.js', import.meta.url), 'utf8');
    const attributes = new Map();
    const overlay = {
        setAttribute(key, value) { attributes.set(key, value); },
        removeAttribute(key) { attributes.delete(key); },
    };
    const listeners = new Map();
    const on = (name, callback) => {
        if (!listeners.has(name)) listeners.set(name, []);
        listeners.get(name).push(callback);
    };
    let clock = 0;
    let nextId = 0;
    const timers = new Map();
    const document = {
        readyState: ready,
        getElementById: () => present ? overlay : null,
        addEventListener: on,
    };
    const window = {
        location: new URL('http://localhost:8000/panel/customers'),
        addEventListener: on,
        setTimeout(callback, delay) { timers.set(++nextId, { at: clock + delay, callback }); return nextId; },
        clearTimeout(id) { timers.delete(id); },
    };
    runInNewContext(source, { document, window, URL, queueMicrotask: (callback) => callback() });
    const emit = (name, event = {}) => (listeners.get(name) || []).forEach((callback) => callback(event));
    const click = (href, extra = {}, attrs = {}) => {
        const link = {
            href: new URL(href, window.location).href,
            getAttribute: (key) => attrs[key] ?? null,
            hasAttribute: (key) => Object.hasOwn(attrs, key),
            closest: () => null,
        };
        emit('click', { button: 0, target: { closest: () => link }, ...extra });
    };

    return {
        emit, click,
        visible: () => attributes.get('data-active') === 'true',
        ariaHidden: () => attributes.get('aria-hidden'),
        advance(ms) {
            const end = clock + ms;
            while (true) {
                const next = [...timers.entries()].filter(([, task]) => task.at <= end).sort((a, b) => a[1].at - b[1].at)[0];
                if (!next) break;
                timers.delete(next[0]);
                clock = next[1].at;
                next[1].callback();
            }
            clock = end;
        },
    };
}

test('initial loading appears only after 180 ms and clears when DOM is ready', () => {
    const page = harness({ ready: 'loading' });
    page.advance(179);
    assert.equal(page.visible(), false);
    page.advance(1);
    assert.equal(page.visible(), true);
    assert.equal(page.ariaHidden(), 'false');
    page.emit('DOMContentLoaded');
    assert.equal(page.visible(), false);
    assert.equal(page.ariaHidden(), 'true');
});

test('fast navigation does not flash the loading screen', () => {
    const page = harness();
    page.click('/panel/sales');
    page.advance(100);
    page.emit('pageshow');
    page.advance(200);
    assert.equal(page.visible(), false);
});

test('slow navigation shows the loader and the watchdog releases a stalled page', () => {
    const page = harness();
    page.click('/panel/sales');
    page.advance(180);
    assert.equal(page.visible(), true);
    page.advance(15000);
    assert.equal(page.visible(), false);
});

test('local updates, anchors, downloads, external links and modified clicks do not show the loader', () => {
    const page = harness();
    page.click('#details');
    page.click('/panel/customers#details');
    page.click('/panel/customers/transfers/1/attachments/3');
    page.click('/panel/reports/export');
    page.click('/panel/sales', {}, { download: '' });
    page.click('/panel/sales', {}, { target: '_blank' });
    page.click('https://example.com');
    page.click('/panel/sales', { ctrlKey: true });
    page.click('/panel/sales', { defaultPrevented: true });
    page.click('/panel/sales', {}, { 'data-vira-no-loader': '' });
    page.emit('livewire:request');
    page.advance(300);
    assert.equal(page.visible(), false);
});

test('Livewire navigation clears after completion and back-forward cache restores an idle screen', () => {
    const page = harness();
    page.emit('livewire:navigate');
    page.advance(180);
    assert.equal(page.visible(), true);
    page.emit('livewire:navigated');
    assert.equal(page.visible(), false);
    page.click('/panel/sales');
    page.advance(180);
    page.emit('pagehide');
    page.emit('pageshow');
    assert.equal(page.visible(), false);
});

test('pages without a loader are unaffected', () => {
    const page = harness({ present: false });
    page.click('/panel/sales');
    page.advance(300);
    assert.equal(page.visible(), false);
});

test('native form navigation shows the loader but Livewire submissions do not', () => {
    const page = harness();
    const form = {
        tagName: 'FORM',
        action: 'http://localhost:8000/login',
        closest: () => null,
        getAttribute: () => null,
        getAttributeNames: () => ['method', 'action'],
    };
    page.emit('submit', { target: { ...form, getAttributeNames: () => ['wire:submit'] } });
    page.advance(200);
    assert.equal(page.visible(), false);
    page.emit('submit', { target: form });
    page.advance(180);
    assert.equal(page.visible(), true);
});

test('a cancelled Livewire navigation does not show the loading screen', () => {
    const page = harness();
    page.emit('livewire:navigate', { defaultPrevented: true });
    page.advance(300);
    assert.equal(page.visible(), false);
});

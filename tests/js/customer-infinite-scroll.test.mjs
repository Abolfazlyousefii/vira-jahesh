import test from 'node:test';
import assert from 'node:assert/strict';
import { createCustomerInfiniteScroll } from '../../resources/js/customer-infinite-scroll.js';

function createObserverHarness() {
    let callback;
    let observerOptions;
    const observed = new Set();
    const observer = {
        observe(element) {
            observed.add(element);
        },
        unobserve(element) {
            observed.delete(element);
        },
        disconnect() {
            observed.clear();
        },
    };

    return {
        factory(nextCallback, options) {
            callback = nextCallback;
            observerOptions = options;

            return observer;
        },
        trigger(element) {
            callback([{ target: element, isIntersecting: true }]);
        },
        observed,
        options: () => observerOptions,
    };
}

test('loads the next customer batch when the sentinel enters the prefetch area', async () => {
    const harness = createObserverHarness();
    const sentinel = { isConnected: true };
    let resolveLoad;
    let calls = 0;
    const wire = {
        loadMore() {
            calls += 1;

            return new Promise((resolve) => {
                resolveLoad = resolve;
            });
        },
    };
    const scroll = createCustomerInfiniteScroll(wire, harness.factory);

    scroll.observe(sentinel);

    assert.equal(harness.options().rootMargin, '300px 0px 300px 0px');
    assert.equal(harness.observed.has(sentinel), true);

    harness.trigger(sentinel);
    harness.trigger(sentinel);

    assert.equal(calls, 1);
    assert.equal(harness.observed.has(sentinel), false);

    resolveLoad();
    await Promise.resolve();
    await Promise.resolve();

    assert.equal(harness.observed.has(sentinel), true);

    harness.trigger(sentinel);
    assert.equal(calls, 2);

    scroll.destroy();
    assert.equal(harness.observed.size, 0);
});

test('does not reattach a sentinel that was removed after the final batch', async () => {
    const harness = createObserverHarness();
    const sentinel = { isConnected: true };
    const wire = { loadMore: async () => undefined };
    const scroll = createCustomerInfiniteScroll(wire, harness.factory);

    scroll.observe(sentinel);
    harness.trigger(sentinel);
    sentinel.isConnected = false;

    await Promise.resolve();
    await Promise.resolve();

    assert.equal(harness.observed.has(sentinel), false);

    scroll.destroy();
});

test('disconnects the observer and ignores late intersection events after teardown', async () => {
    const harness = createObserverHarness();
    const sentinel = { isConnected: true };
    let calls = 0;
    const scroll = createCustomerInfiniteScroll({
        loadMore: async () => {
            calls += 1;
        },
    }, harness.factory);

    scroll.observe(sentinel);
    scroll.destroy();
    harness.trigger(sentinel);

    await Promise.resolve();

    assert.equal(calls, 0);
    assert.equal(harness.observed.size, 0);
});

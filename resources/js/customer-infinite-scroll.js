const defaultObserverFactory = (callback, options) => new IntersectionObserver(callback, options);

export function createCustomerInfiniteScroll(wire, observerFactory = defaultObserverFactory) {
    let observer = null;
    let sentinel = null;
    let loading = false;
    let destroyed = false;

    const observeSentinel = () => {
        if (!destroyed && observer && sentinel?.isConnected) {
            observer.observe(sentinel);
        }
    };

    return {
        observe(element) {
            if (!element || typeof wire?.loadMore !== 'function') {
                return;
            }

            sentinel = element;

            if (observerFactory === defaultObserverFactory && typeof IntersectionObserver === 'undefined') {
                return;
            }

            observer = observerFactory((entries) => {
                if (
                    destroyed
                    || loading
                    || !sentinel?.isConnected
                    || sentinel.hidden
                    || !entries.some((entry) => entry.isIntersecting)
                ) {
                    return;
                }

                loading = true;
                observer.unobserve(sentinel);

                let request;

                try {
                    request = wire.loadMore();
                } catch (error) {
                    request = Promise.reject(error);
                }

                Promise.resolve(request)
                    .catch(() => undefined)
                    .finally(() => {
                        loading = false;
                        queueMicrotask(observeSentinel);
                    });
            }, {
                rootMargin: '300px 0px 300px 0px',
                threshold: 0,
            });

            observeSentinel();
        },

        destroy() {
            destroyed = true;
            observer?.disconnect();
            observer = null;
            sentinel = null;
        },
    };
}

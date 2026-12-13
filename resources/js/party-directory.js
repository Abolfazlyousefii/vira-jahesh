const scrollKey = 'vira-party-directory';

function viewportScroller(element) {
    for (let parent = element.parentElement; parent; parent = parent.parentElement) {
        if (['auto', 'scroll'].includes(getComputedStyle(parent).overflowY) && parent.scrollHeight > parent.clientHeight) {
            return parent;
        }
    }
    return document.scrollingElement;
}

function savedPosition() {
    try {
        return JSON.parse(sessionStorage.getItem(scrollKey) || 'null');
    } catch {
        return null;
    }
}

export function partyDirectory() {
    return {
        message: '',
        timer: null,
        observer: null,
        restoring: false,

        async init() {
            const url = new URL(location.href);
            if (!url.searchParams.has('restore')) return;

            this.restoring = true;
            const saved = savedPosition();
            if (saved?.path === url.pathname && typeof saved.search === 'string') {
                const expected = new URLSearchParams(saved.search);
                url.searchParams.delete('restore');
                if (url.searchParams.toString() !== expected.toString()) {
                    expected.set('restore', '1');
                    location.replace(url.pathname + '?' + expected);
                    return;
                }
                if (Number.isInteger(saved.limit) && saved.limit > 24) {
                    await this.$wire.restoreRows(saved.limit);
                }
                requestAnimationFrame(() => { viewportScroller(this.$el).scrollTop = Number(saved.scroll) || 0; });
            }
            url.searchParams.delete('restore');
            history.replaceState(history.state, '', url.pathname + url.search);
            this.restoring = false;
        },

        remember() {
            const url = new URL(location.href);
            sessionStorage.setItem(scrollKey, JSON.stringify({
                path: url.pathname, search: url.search, scroll: viewportScroller(this.$el).scrollTop,
                limit: Number(this.$el.querySelector('[data-party-limit]')?.dataset.partyLimit) || 24,
            }));
        },

        observe(button) {
            this.observer?.disconnect();
            this.observer = new IntersectionObserver(entries => {
                if (entries[0]?.isIntersecting && !button.disabled && !this.restoring) {
                    this.observer.disconnect();
                    button.click();
                }
            });
            this.observer.observe(button);
        },

        async copy(value) {
            try {
                await navigator.clipboard.writeText(value);
                this.message = 'شماره تماس کپی شد.';
            } catch {
                this.message = 'کپی تماس انجام نشد.';
            }
            clearTimeout(this.timer);
            this.timer = setTimeout(() => { this.message = ''; }, 2500);
        },

        destroy() {
            this.observer?.disconnect();
            clearTimeout(this.timer);
        },
    };
}

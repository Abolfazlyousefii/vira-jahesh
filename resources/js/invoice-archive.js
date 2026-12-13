export function createInvoiceArchive(wire, observerFactory) {
    return createArchiveScroll(() => wire.loadMoreInvoices(), observerFactory);
}

export function createArchiveScroll(loadMore, observerFactory = (callback, options) => new IntersectionObserver(callback, options)) {
    let observer;
    let sentinel;
    let destroyed = false;
    return {
        loading: false,
        failed: false,
        observe(element) {
            observer?.disconnect();
            sentinel = element;
            if (typeof IntersectionObserver === 'undefined') return;
            observer = observerFactory((entries) => {
                if (!this.failed && entries.some((entry) => entry.isIntersecting)) this.load();
            }, { rootMargin: '120px', threshold: 0 });
            observer.observe(sentinel);
        },
        async load() {
            if (this.loading || destroyed) return;
            this.loading = true;
            this.failed = false;
            observer?.disconnect();
            try {
                await loadMore();
            } catch {
                this.failed = true;
            } finally {
                this.loading = false;
                if (!destroyed && !this.failed && sentinel?.isConnected) observer?.observe(sentinel);
            }
        },
        destroy() {
            destroyed = true;
            observer?.disconnect();
        },
    };
}

export function createInvoiceActions() {
    return {
        open: false,
        toggle(menu, button) {
            if (menu.matches(':popover-open')) {
                menu.hidePopover();
                return;
            }
            const rect = button.getBoundingClientRect();
            menu.showPopover();
            const height = menu.offsetHeight;
            menu.style.left = `${Math.max(12, Math.min(rect.left, innerWidth - menu.offsetWidth - 12))}px`;
            menu.style.top = `${Math.max(12, rect.bottom + height + 12 > innerHeight ? rect.top - height - 6 : rect.bottom + 6)}px`;
            menu.querySelector('a,button')?.focus();
            const restoreFocus = (event) => {
                if (event.newState !== 'closed') return;
                menu.removeEventListener('toggle', restoreFocus);
                if (menu.contains(document.activeElement) || document.activeElement === document.body) button.focus({ preventScroll: true });
            };
            menu.addEventListener('toggle', restoreFocus);
        },
    };
}

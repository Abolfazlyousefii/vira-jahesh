export function trapPanelNavigationTab(event, root) {
    const controls = [...root.querySelectorAll('a[href],button,input,select,textarea,[tabindex="0"]')]
        .filter(control => !control.disabled && control.getClientRects().length && !control.closest('[inert]'));
    if (!controls.length) return;
    const first = controls[0];
    const last = controls.at(-1);
    const active = root.ownerDocument.activeElement;
    if (event.shiftKey && active === first) {
        event.preventDefault();
        last.focus();
    } else if (!event.shiftKey && active === last) {
        event.preventDefault();
        first.focus();
    }
}

export function panelNavigation() {
    return {
        smallScreen: window.innerWidth <= 920,
        menu: false,
        mobileSearch: false,
        openMenu() {
            this.mobileSearch = false;
            this.searchOpen = false;
            this.quickOpen = false;
            this.menu = true;
            this.$nextTick(() => this.$refs.mobileClose.focus());
        },
        closeMenu() {
            this.menu = false;
            this.$nextTick(() => this.$refs.mobileToggle.focus({ preventScroll: true }));
        },
        openSearch() {
            this.mobileSearch = this.smallScreen;
            this.quickOpen = false;
            this.searchOpen = true;
            this.$nextTick(() => this.$refs.searchInput.focus());
        },
        closeSearch() {
            this.mobileSearch = false;
            this.searchOpen = false;
            if (this.smallScreen) this.$nextTick(() => this.$refs.mobileSearchToggle.focus({ preventScroll: true }));
        },
        trapMenu(event) { if (this.smallScreen && this.menu) trapPanelNavigationTab(event, this.$refs.navigation); },
    };
}

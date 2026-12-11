export function productMenuPlacement(trigger, viewportWidth, viewportHeight) {
    const gap = 6;
    const edge = 8;
    const width = Math.min(220, viewportWidth - edge * 2);
    const top = trigger.bottom + gap;
    return {
        top,
        left: Math.max(edge, Math.min(trigger.left, viewportWidth - width - edge)),
        width,
        maxHeight: Math.max(0, viewportHeight - top - edge),
    };
}

export function productRowMenu() {
    let scrollListener;
    let resizeListener;
    return {
        open: false,
        placement: { top: 0, left: 0, width: 220, maxHeight: 0 },
        init() {
            scrollListener = event => this.onScroll(event);
            resizeListener = () => { this.open = false; };
            document.addEventListener('scroll', scrollListener, true);
            window.addEventListener('resize', resizeListener);
        },
        toggle() {
            if (this.open) { this.open = false; return; }
            const button = this.$refs.toggle;
            // Make room below a low row instead of flipping the menu over its trigger.
            if (window.innerHeight - button.getBoundingClientRect().bottom < 166) {
                button.scrollIntoView({ block: 'center', inline: 'nearest', behavior: 'instant' });
            }
            this.placement = productMenuPlacement(button.getBoundingClientRect(), window.innerWidth, window.innerHeight);
            this.open = true;
        },
        onScroll(event) {
            if (this.open && !this.$refs.menu.contains(event.target)) this.open = false;
        },
        closeAndFocus() {
            this.open = false;
            this.$refs.toggle.focus({ preventScroll: true });
        },
        destroy() {
            document.removeEventListener('scroll', scrollListener, true);
            window.removeEventListener('resize', resizeListener);
        },
    };
}

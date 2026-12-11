export function commerceDialog() {
    return {
        opener: null,
        isOpen: false,
        open(dialog, opener = null) {
            if (dialog.open) return;
            this.opener = opener ?? dialog.ownerDocument.activeElement;
            dialog.showModal();
            this.isOpen = true;
        },
        restore() {
            const opener = this.opener;
            this.opener = null;
            this.isOpen = false;
            if (opener?.isConnected) opener.focus({ preventScroll: true });
        },
        destroy() { this.restore(); },
    };
}

export function preserveCommerceDialogFocus(root) {
    const dialog = [...root.querySelectorAll('dialog[data-commerce-dialog][open]')].at(-1);
    if (!dialog || dialog.contains(root.activeElement)) return;
    const target = dialog.querySelector('[aria-invalid="true"]')
        ?? dialog.querySelector('[data-commerce-dialog-error]')
        ?? dialog.querySelector('[autofocus]')
        ?? dialog.querySelector('input:not([disabled]), select:not([disabled]), textarea:not([disabled]), button:not([disabled])');
    target?.focus({ preventScroll: true });
}

export function trapCommerceDialogTab(event, root) {
    if (event.key !== 'Tab') return;
    const dialog = [...root.querySelectorAll('dialog[data-commerce-dialog][open]')].at(-1);
    if (!dialog) return;
    const controls = [...dialog.querySelectorAll('button:not(:disabled), input:not(:disabled):not([type=hidden]), select:not(:disabled), textarea:not(:disabled), a[href], summary, [tabindex]:not([tabindex="-1"])')]
        .filter((element) => element.getClientRects().length > 0);
    const target = event.shiftKey && root.activeElement === controls[0] ? controls.at(-1)
        : !event.shiftKey && root.activeElement === controls.at(-1) ? controls[0] : null;
    if (target) {
        event.preventDefault();
        target.focus();
    }
}

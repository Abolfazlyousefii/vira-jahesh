(() => {
    const id = 'vira-loading-screen';
    if (!document.getElementById(id) || window.viraLoadingInitialized) return;
    window.viraLoadingInitialized = true;

    const delay = 180;
    const timeout = 15000;
    let revealTimer = null;
    let recoveryTimer = null;
    let pending = false;

    function setVisible(visible) {
        const overlay = document.getElementById(id);
        if (!overlay) return;
        if (visible) overlay.setAttribute('data-active', 'true');
        else overlay.removeAttribute('data-active');
        overlay.setAttribute('aria-hidden', visible ? 'false' : 'true');
    }

    function stop() {
        window.clearTimeout(revealTimer);
        window.clearTimeout(recoveryTimer);
        revealTimer = recoveryTimer = null;
        pending = false;
        setVisible(false);
    }

    function start() {
        if (pending || !document.getElementById(id)) return;
        pending = true;
        revealTimer = window.setTimeout(() => setVisible(true), delay);
        recoveryTimer = window.setTimeout(stop, timeout);
    }

    function pageUrl(value) {
        try {
            const url = new URL(value, window.location.href);
            if (url.origin !== window.location.origin || !['http:', 'https:'].includes(url.protocol)) return null;
            if (/\/(?:attachments|download|export|print)(?:\/|$)/i.test(url.pathname)
                || /\.(?:pdf|csv|xlsx|zip|png|jpe?g|webp|svg)$/i.test(url.pathname)) return null;
            return url;
        } catch {
            return null;
        }
    }

    window.addEventListener('click', (event) => {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        const link = event.target?.closest?.('a[href]');
        if (!link || link.hasAttribute('download') || link.hasAttribute('data-vira-no-loader')
            || link.closest('[data-vira-no-loader]')) return;
        const target = link.getAttribute('target');
        if (target && target.toLowerCase() !== '_self') return;
        const url = pageUrl(link.href);
        if (!url || (url.pathname === window.location.pathname && url.search === window.location.search)) return;
        queueMicrotask(() => { if (!event.defaultPrevented) start(); });
    });

    window.addEventListener('submit', (event) => {
        const form = event.target;
        if (event.defaultPrevented || form?.tagName !== 'FORM' || form.closest('[data-vira-no-loader]')
            || form.getAttributeNames().some((name) => name.startsWith('wire:submit'))) return;
        const submitter = event.submitter;
        const target = submitter?.getAttribute('formtarget') || form.getAttribute('target');
        const method = submitter?.getAttribute('formmethod') || form.getAttribute('method');
        if ((target && target.toLowerCase() !== '_self') || method?.toLowerCase() === 'dialog') return;
        if (!pageUrl(submitter?.getAttribute('formaction') || form.action)) return;
        queueMicrotask(() => { if (!event.defaultPrevented) start(); });
    });

    document.addEventListener('livewire:navigate', (event) => {
        if (event.defaultPrevented) return;
        start();
        queueMicrotask(() => { if (event.defaultPrevented) stop(); });
    });
    document.addEventListener('livewire:navigated', stop);
    window.addEventListener('pageshow', stop);
    window.addEventListener('pagehide', stop);
    document.addEventListener('DOMContentLoaded', stop, { once: true });

    if (document.readyState === 'loading') start();
})();

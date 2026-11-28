const persianDigits = '۰۱۲۳۴۵۶۷۸۹';
const excludedText = 'input, textarea, script, style, pre, code, kbd, samp, [contenteditable="true"], [data-number-format="latin"]';

export function toPersianDigits(value) {
    return String(value).replace(/[0-9\u0660-\u0669]/g, (digit) => {
        const code = digit.charCodeAt(0);
        const index = code >= 0x0660 ? code - 0x0660 : code - 0x30;

        return persianDigits[index];
    });
}

function localizeTextNode(node) {
    if (node.nodeType !== Node.TEXT_NODE || !node.parentElement) {
        return;
    }

    if (node.parentElement.closest(excludedText)) {
        return;
    }

    const localized = toPersianDigits(node.nodeValue);

    if (localized !== node.nodeValue) {
        node.nodeValue = localized;
    }
}

export function localizePersianDigits(root) {
    if (!root) {
        return;
    }

    if (root.nodeType === Node.TEXT_NODE) {
        localizeTextNode(root);

        return;
    }

    if (root.nodeType !== Node.ELEMENT_NODE && root.nodeType !== Node.DOCUMENT_FRAGMENT_NODE) {
        return;
    }

    if (root.matches?.(excludedText)) {
        return;
    }

    const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT, {
        acceptNode(node) {
            return node.parentElement?.closest(excludedText)
                ? NodeFilter.FILTER_REJECT
                : NodeFilter.FILTER_ACCEPT;
        },
    });

    let node;

    while ((node = walker.nextNode())) {
        localizeTextNode(node);
    }
}

export function observePersianDigits(root) {
    if (!root || root.dataset.persianDigitsObserver === 'true') {
        return null;
    }

    localizePersianDigits(root);

    const observer = new MutationObserver((records) => {
        for (const record of records) {
            if (record.type === 'characterData') {
                localizeTextNode(record.target);

                continue;
            }

            for (const node of record.addedNodes) {
                if (node.nodeType === Node.TEXT_NODE) {
                    localizeTextNode(node);
                } else if (node.nodeType === Node.ELEMENT_NODE) {
                    localizePersianDigits(node);
                }
            }
        }
    });

    observer.observe(root, {
        childList: true,
        characterData: true,
        subtree: true,
    });

    root.dataset.persianDigitsObserver = 'true';

    return observer;
}

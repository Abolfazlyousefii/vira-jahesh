const persianLetter = /(?=\p{L})\p{Script=Arabic}/u;

export function validationMessage(field) {
    const { validity, type, dataset } = field;
    if (validity.customError && persianLetter.test(field.validationMessage)) return field.validationMessage;
    if (validity.valueMissing) {
        if (dataset.requiredMessage) return dataset.requiredMessage;
        if (type === 'checkbox') return 'برای ادامه، این گزینه را تأیید کنید.';
        if (type === 'file') return 'یک فایل انتخاب کنید.';
        if (type.startsWith('select') || type === 'radio') return 'یک گزینه را انتخاب کنید.';
        return 'این فیلد را تکمیل کنید.';
    }
    if (validity.typeMismatch && type === 'email') return 'یک نشانی ایمیل معتبر وارد کنید.';
    if (validity.typeMismatch && type === 'url') return 'یک نشانی وب معتبر وارد کنید.';
    if (validity.badInput) return type === 'number' ? 'یک عدد معتبر وارد کنید.' : 'مقدار واردشده معتبر نیست.';
    if (validity.rangeOverflow) return 'مقدار واردشده بیشتر از حد مجاز است.';
    if (validity.rangeUnderflow) return 'مقدار واردشده کمتر از حد مجاز است.';
    if (validity.tooShort) return 'مقدار واردشده کوتاه‌تر از حد مجاز است.';
    if (validity.tooLong) return 'مقدار واردشده طولانی‌تر از حد مجاز است.';
    if (validity.stepMismatch) return 'مقدار را با گام مجاز وارد کنید.';
    if (validity.patternMismatch) return dataset.patternMessage || 'قالب مقدار واردشده معتبر نیست.';
    return 'مقدار واردشده معتبر نیست.';
}

function installFormFeedback() {
    const errors = new WeakMap();
    let sequence = 0;
    let firstInvalid;

    function clearError(field) {
        const error = errors.get(field);
        if (!error) return;
        error.element.remove();
        const descriptions = (field.getAttribute('aria-describedby') || '').split(/\s+/).filter(id => id && id !== error.element.id);
        if (descriptions.length) field.setAttribute('aria-describedby', descriptions.join(' '));
        else field.removeAttribute('aria-describedby');
        if (error.originalInvalid === null) field.removeAttribute('aria-invalid');
        else field.setAttribute('aria-invalid', error.originalInvalid);
        field.removeAttribute('data-vira-invalid');
        errors.delete(field);
    }

    function showError(field, announce = false) {
        let error = errors.get(field);
        if (!error?.element.isConnected) {
            clearError(field);
            const element = document.createElement('span');
            element.id = `vira-validation-${++sequence}`;
            element.className = 'vira-native-error';
            element.lang = 'fa';
            element.dir = 'rtl';
            if (announce) element.setAttribute('role', 'alert');
            const anchor = field.closest('label') || field;
            anchor.insertAdjacentElement('afterend', element);
            error = { element, originalInvalid: field.getAttribute('aria-invalid') };
            errors.set(field, error);
        }
        error.element.textContent = validationMessage(field);
        field.setAttribute('aria-invalid', 'true');
        field.setAttribute('data-vira-invalid', '');
        const descriptions = new Set((field.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean));
        descriptions.add(error.element.id);
        field.setAttribute('aria-describedby', [...descriptions].join(' '));
    }

    document.addEventListener('invalid', event => {
        const field = event.target;
        if (!field.form || !field.matches('input, select, textarea')) return;
        event.preventDefault();
        showError(field, !firstInvalid);
        if (firstInvalid) return;
        firstInvalid = field;
        requestAnimationFrame(() => {
            if (firstInvalid?.isConnected) firstInvalid.focus();
            firstInvalid = null;
        });
    }, true);

    const refresh = ({ target: field }) => {
        if (field.type === 'radio' && field.name && field.form) {
            [...field.form.elements].filter(control => control.type === 'radio' && control.name === field.name && control.validity.valid).forEach(clearError);
        }
        if (!errors.has(field)) return;
        if (field.validity.valid) clearError(field);
        else showError(field);
    };
    document.addEventListener('input', refresh, true);
    document.addEventListener('change', refresh, true);
    for (const event of ['reset', 'submit']) {
        document.addEventListener(event, ({ target }) => {
            if (target instanceof HTMLFormElement) Array.from(target.elements).forEach(clearError);
        }, true);
    }
}

function installLivewireFeedback() {
    let expired = false;
    window.Livewire.interceptRequest(({ onError }) => {
        onError(({ response, body, preventDefault }) => {
            if (response.status === 419) {
                preventDefault();
                if (expired) return;
                expired = true;
                if (window.confirm('نشست شما منقضی شده است. صفحه دوباره بارگذاری شود؟')) window.location.reload();
                return;
            }
            if (response.ok && !body.trim()) {
                preventDefault();
                if (window.confirm('سامانه پاسخ معتبری نداد. صفحه دوباره بارگذاری شود؟')) window.location.reload();
            }
        });
    });
}

if (typeof document !== 'undefined') {
    installFormFeedback();
    document.addEventListener('livewire:init', installLivewireFeedback, { once: true });
}

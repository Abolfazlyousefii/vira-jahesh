import { changeOrder, createDemo, formatBalance } from './workflow.js';

const screens = {
    finance: { nav: 'بررسی مالی', title: 'کارتابل بررسی مالی', queue: 'فاکتورهای در انتظار مالی', icon: 'wallet-cards', description: 'دریافت‌ها و سند حسابداری را تکمیل و سفارش را برای انبار آزاد کنید.', badge: 'در انتظار مالی' },
    pick: { nav: 'جمع‌آوری', title: 'کارتابل جمع‌آوری انبار', queue: 'سفارش‌های تأییدشدهٔ مالی', icon: 'clipboard-list', description: 'اقلام فاکتور را بررسی و سفارش جمع‌آوری‌شده را به بسته‌بندی تحویل دهید.', badge: 'آمادهٔ جمع‌آوری' },
    pack: { nav: 'بسته‌بندی', title: 'کارتابل بسته‌بندی', queue: 'سفارش‌های آمادهٔ بسته‌بندی', icon: 'package-check', description: 'اقلام جمع‌آوری‌شده را کنترل و تعداد بسته‌های آماده را ثبت کنید.', badge: 'در انتظار بسته‌بندی' },
    ship: { nav: 'ارسال', title: 'کارتابل ارسال سفارش', queue: 'مرسوله‌های آمادهٔ ارسال', icon: 'truck', description: 'تحویل مرسوله را ثبت کنید تا حوالهٔ خروج از روی همان فاکتور صادر شود.', badge: 'آمادهٔ ارسال' },
    returned: { nav: 'بازگشت به فروش', title: 'فاکتورهای نیازمند اصلاح', queue: 'برگشتی‌های مالی', icon: 'corner-up-right', description: 'دلیل برگشت را بخوانید و درخواست اصلاح‌شده را دوباره به مالی بفرستید.', badge: 'نیازمند اصلاح' },
    done: { nav: 'ارسال‌شده‌ها', title: 'آرشیو ارسال‌ها', queue: 'حواله‌های خروج ثبت‌شده', icon: 'archive', description: 'اطلاعات تحویل، شمارهٔ حوالهٔ خروج و سابقهٔ هر سفارش را مرور کنید.', badge: 'ارسال‌شده' },
};
const path = ['finance', 'pick', 'pack', 'ship'];
const paymentKinds = { mixed: 'نقد و چک', cash: 'نقدی', cheque: 'چکی' };
const shippingMethods = { courier: 'پیک', freight: 'باربری', pickup: 'تحویل حضوری' };
const fa = new Intl.NumberFormat('fa-IR');
const invoiceCode = new Intl.NumberFormat('fa-IR', { useGrouping: false });
const byId = id => document.getElementById(id);
const controls = { search: byId('search'), paymentType: byId('payment-type'), list: byId('queue-list'), detail: byId('detail'), modal: byId('modal'), form: byId('modal-form'), toast: byId('toast') };

let orders = createDemo();
let stage = 'finance';
let selected = orders[0].number;
let tab = 'payments';
let modalConfig;
let modalOpener;
let toastTimeout;

const icon = name => `<i data-lucide="${name}" aria-hidden="true"></i>`;
const safe = value => String(value ?? '').replace(/[&<>"']/g, char => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[char]);
const digits = value => String(value ?? '').replace(/[۰-۹٠-٩]/g, digit => String(digit.charCodeAt(0) % 16));
const selectedOrder = () => orders.find(order => order.number === selected);
const quantity = order => order.items.reduce((sum, item) => sum + item.qty, 0);
const moneyCode = amount => `<bdi>${fa.format(amount)}</bdi>`;
const refCode = code => `<bdi dir="ltr">${safe(code)}</bdi>`;

function enrichIcons() {
    window.lucide?.createIcons({ attrs: { 'aria-hidden': 'true', 'focusable': 'false' } });
}

function status(stageKey, text = screens[stageKey].badge, iconName = null) {
    return `<span class="badge tone-${stageKey}">${iconName ? icon(iconName) : ''}${safe(text)}</span>`;
}

function button(text, action, { type = 'button', tone = '', symbol = '', disabled = false } = {}) {
    return `<button type="${type}" class="button ${tone}" data-action="${action}" ${disabled ? 'disabled' : ''}>${symbol ? icon(symbol) : ''}<span>${safe(text)}</span></button>`;
}

function renderNavigation() {
    const list = keys => keys.map(key => {
        const info = screens[key];
        const count = orders.filter(order => order.stage === key).length;
        return `<li><button type="button" class="nav-link tone-${key}" data-stage="${key}" ${stage === key ? 'aria-current="page"' : ''}>${icon(info.icon)}<span>${info.nav}</span><b class="nav-count">${fa.format(count)}</b></button></li>`;
    }).join('');
    byId('navigation').innerHTML = `<p class="nav-title">کارتابل‌ها</p><ul class="nav-list">${list(path)}</ul><ul class="nav-list nav-secondary">${list(['returned', 'done'])}</ul>`;
}

function renderOverview() {
    const info = screens[stage];
    const queued = orders.filter(order => order.stage === stage);
    const metrics = stage === 'finance'
        ? [['در صف بررسی', queued.length, 'فاکتور'], ['ارزش فاکتورهای صف', queued.reduce((sum, order) => sum + formatBalance(order).total, 0), 'تومان']]
        : [['در این کارتابل', queued.length, 'سفارش'], ['تعداد اقلام', queued.reduce((sum, order) => sum + quantity(order), 0), 'عدد']];
    byId('overview').innerHTML = `<div class="overview-copy"><span class="stage-symbol">${icon(info.icon)}</span><div><h1 id="page-title" tabindex="-1">${info.title}</h1><p>${info.description}</p></div></div>
        <dl class="overview-metrics">${metrics.map(([label, count, unit]) => `<div class="stat"><dt>${label}</dt><dd>${moneyCode(count)}<small>${unit}</small></dd></div>`).join('')}</dl>`;
}

function renderList() {
    const term = digits(controls.search.value).trim().replace(/ي/g, 'ی').replace(/ك/g, 'ک');
    const mode = controls.paymentType.value;
    const finance = stage === 'finance';
    const relevant = orders.filter(order => order.stage === stage);
    const matches = relevant.filter(order => `${order.number} ${order.customer} ${order.seller}`.includes(term) && (!finance || !mode || mode === order.plan));
    byId('queue-title').textContent = screens[stage].queue;
    byId('queue-count').textContent = `${fa.format(matches.length)} از ${fa.format(relevant.length)} سفارش`;
    byId('method-filter').hidden = !finance;
    if (!matches.some(order => order.number === selected)) {
        selected = matches[0]?.number;
        tab = 'payments';
    }
    if (matches.length === 0) {
        controls.list.innerHTML = `<div class="queue-empty">${icon('inbox')}<b>${relevant.length ? 'نتیجه‌ای پیدا نشد' : 'کارتابل خالی است'}</b><p>${relevant.length ? 'عبارت جست‌وجو یا روش پرداخت را تغییر دهید.' : 'سفارشی در این مرحله وجود ندارد.'}</p></div>`;
        return;
    }
    controls.list.innerHTML = `<div aria-hidden="true" class="queue-columns"><span>شماره / ساعت</span><span>مشتری</span><span>${finance ? 'مبلغ / روش پرداخت' : 'اقلام / وضعیت'}</span><span></span></div>`
        + matches.map(order => `<button type="button" class="order-row" data-order="${order.number}" aria-pressed="${order.number === selected}">
            <span><strong class="order-id"><bdi>${invoiceCode.format(order.number)}</bdi></strong><small>${order.time}</small></span>
            <span><strong>${safe(order.customer)}</strong><small>${safe(order.seller)}</small></span>
            ${finance ? `<span><strong>${moneyCode(formatBalance(order).total)} <small class="visually-hidden">تومان</small></strong><small>${paymentKinds[order.plan]}</small></span>` : `<span><strong>${moneyCode(quantity(order))} عدد</strong><small>${order.shortage ? 'دارای کسری' : screens[stage].badge}</small></span>`}
            <i class="row-arrow" data-lucide="chevron-left" aria-hidden="true"></i></button>`).join('');
}

function renderTrail(order) {
    const current = path.indexOf(stage);
    return `<ol class="trail" aria-label="مراحل فاکتور">${path.map((key, index) => {
        const complete = stage === 'done' || (current >= 0 && index < current);
        return `<li${index === current ? ' aria-current="step"' : ''}${complete ? ' class="is-complete"' : ''}><span class="trail-mark">${icon(complete ? 'check' : screens[key].icon)}</span><span>${screens[key].nav}</span></li>`;
    }).join('')}</ol>`;
}

function renderItems(order, canPick = false) {
    return `<ul class="entry-list">${order.items.map((item, index) => `<li class="entry"><span class="entry-text"><span class="entry-icon">${icon('package')}</span><span><strong>${safe(item.name)}</strong><small>${refCode(item.sku)}</small></span></span>
        ${canPick ? `<label class="item-check">${moneyCode(item.qty)} عدد <input type="checkbox" data-item="${index}" aria-label="جمع‌آوری ${safe(item.name)}" ${item.checked ? 'checked' : ''}></label>` : `<b class="entry-amount">${moneyCode(item.qty)} عدد</b>`}</li>`).join('')}</ul>`;
}

function renderFinance(order) {
    const amounts = formatBalance(order);
    const canApprove = amounts.remaining === 0 && Boolean(order.journal);
    const payments = order.payments.length ? `<ul class="entry-list">${order.payments.map(payment => `<li class="entry">
        <span class="entry-text"><span class="entry-icon">${icon(payment.kind === 'cash' ? 'banknote' : 'credit-card')}</span><span><strong>${payment.kind === 'cash' ? 'دریافت نقدی' : 'چک در انتظار وصول'}</strong><small>${payment.ref ? refCode(payment.ref) : ''}${payment.due ? ` · سررسید ${refCode(payment.due)}` : ''}</small></span></span><b class="entry-amount">${moneyCode(payment.amount)} <small>تومان</small></b></li>`).join('')}</ul>` : '<p class="entry-empty">هنوز دریافتی یا چکی ثبت نشده است.</p>';
    return `<div class="detail-main"><dl class="money-summary" aria-label="خلاصهٔ مبالغ به تومان">
        <div><dt>مبلغ فاکتور</dt><dd>${moneyCode(amounts.total)}</dd></div><div><dt>نقد و چک ثبت‌شده</dt><dd>${moneyCode(amounts.cash + amounts.cheques)}</dd></div><div class="${amounts.remaining ? 'outstanding' : 'covered'}"><dt>ماندهٔ ثبت</dt><dd>${moneyCode(amounts.remaining)}</dd></div></dl>
        <div class="detail-tabs" role="group" aria-label="محتوای فاکتور"><button type="button" data-tab="payments" aria-pressed="${tab === 'payments'}">دریافت‌ها</button><button type="button" data-tab="items" aria-pressed="${tab === 'items'}">اقلام فاکتور <b>${fa.format(order.items.length)}</b></button></div>
        ${tab === 'payments' ? payments : renderItems(order)}
        <div class="actions payment-actions">${button('ثبت نقد', 'cash', { symbol: 'plus', disabled: amounts.remaining === 0 })}${button('ثبت چک', 'cheque', { symbol: 'plus', disabled: amounts.remaining === 0 })}</div>
        <div class="journal"><span class="entry-text"><span class="entry-icon">${icon('file-check-2')}</span><span><b>سند حسابداری</b><small>${order.journal ? `${refCode(order.journal)} · نمونه` : 'در انتظار ثبت'}</small></span></span>
        ${order.journal ? status('done', 'ثبت شد', 'check') : button('ثبت سند نمونه', 'journal', { disabled: amounts.remaining > 0 })}</div></div>
        <div class="detail-footer"><p class="ready-text">${canApprove ? 'دریافت‌ها و سند نمونه ثبت شدند. فاکتور آمادهٔ تحویل به انبار است.' : 'برای تحویل به انبار، دریافت‌ها و سند حسابداری را تکمیل کنید.'}</p><div class="actions">${button('تأیید و تحویل به انبار', 'approve', { tone: 'primary', symbol: 'arrow-left', disabled: !canApprove })}${button('بازگشت به فروش', 'return', { tone: 'quiet', disabled: Boolean(order.journal) })}</div></div>`;
}

function renderApproved(order) {
    return `<div class="notice tone-done approved-notice">${icon('shield-check')}<div><strong>تأیید مالی شد</strong><span>${safe(order.approved.actor)} · ${safe(order.approved.time)} · سند ${refCode(order.journal)}</span></div></div>`;
}

function renderFulfillment(order) {
    const checked = order.items.filter(item => item.checked).length;
    const items = renderItems(order, stage === 'pick');
    const shortage = order.shortage ? `<div class="notice tone-returned shortage">${icon('triangle-alert')}<div><strong>کسری ثبت‌شده</strong><p>${safe(order.shortage)}</p>${button('رفع کسری', 'resolveShortage')}</div></div>` : '';
    const forms = {
        pick: `<div class="detail-main">${renderApproved(order)}<p class="detail-meta">انبار مرکزی · ${fa.format(checked)} از ${fa.format(order.items.length)} ردیف جمع‌آوری شده</p>${items}${shortage}</div>
            <div class="detail-footer"><div class="actions">${button('تحویل به بسته‌بندی', 'finishPick', { tone: 'primary', symbol: 'arrow-left', disabled: Boolean(order.shortage) || checked !== order.items.length })}${button('ثبت کسری', 'shortage', { tone: 'quiet' })}</div></div>`,
        pack: `<form id="pack-form" novalidate><div class="detail-main">${renderApproved(order)}${items}<div class="ship-fields"><label class="field">تعداد بسته<input name="boxes" inputmode="numeric" value="1" maxlength="2" aria-label="تعداد بسته"></label></div><p class="form-error" role="alert" hidden></p></div>
            <div class="detail-footer"><div class="actions">${button('تأیید بسته‌بندی و تحویل به ارسال', 'pack', { tone: 'primary', symbol: 'package-check', type: 'submit' })}</div></div></form>`,
        ship: `<form id="ship-form" novalidate><div class="detail-main">${renderApproved(order)}<p class="detail-meta">${fa.format(order.boxes)} بستهٔ آماده · انبار مرکزی</p>${items}
            <div class="form-grid ship-fields"><label class="field">روش تحویل<select name="method"><option value="courier">پیک</option><option value="freight">باربری</option><option value="pickup">تحویل حضوری</option></select></label><label class="field">کد رهگیری یا بارنامه<input name="ref" type="text" dir="ltr" maxlength="40" placeholder="QA-10481"></label></div><p class="form-error" role="alert" hidden></p></div>
            <div class="detail-footer"><p class="ready-text">حوالهٔ خروج نمونه با تأیید تحویل مرسوله صادر می‌شود.</p><div class="actions">${button('ثبت خروج و تحویل مرسوله', 'ship', { tone: 'primary', symbol: 'truck', type: 'submit' })}</div></div></form>`,
        done: order.outbound ? `<div class="detail-main">${renderApproved(order)}<div class="notice tone-done">${icon('circle-check')}<div><strong>حوالهٔ خروج ${refCode(order.outbound.number)}</strong><span>${shippingMethods[order.outbound.method]} · ${fa.format(order.boxes)} بسته${order.outbound.ref ? ` · رهگیری ${refCode(order.outbound.ref)}` : ''}</span></div></div>${items}</div><div class="detail-footer"></div>` : '',
    };
    return forms[stage];
}

function renderDetails() {
    const order = selectedOrder();
    if (!order) {
        controls.detail.innerHTML = `<div class="empty-detail">${icon('file-search')}<h2 id="detail-title">جزئیات سفارش</h2><p>سفارشی برای نمایش وجود ندارد.</p></div>`;
        return;
    }
    const body = stage === 'finance' ? renderFinance(order) : stage === 'returned'
        ? `<div class="detail-main"><div class="notice tone-returned">${icon('message-square')}<div><strong>دلیل بازگشت از مالی</strong>${safe(order.returnReason)}</div></div>${renderItems(order)}</div><div class="detail-footer"><div class="actions">${button('ارسال مجدد نمونه به مالی', 'resubmit', { tone: 'primary', symbol: 'arrow-left' })}</div></div>`
        : renderFulfillment(order);
    const history = order.history.toReversed().map(event => `<li>${safe(event.title)}<small>${safe(event.actor)} · ${safe(event.time)}</small></li>`).join('');
    controls.detail.innerHTML = `<button type="button" class="button mobile-back" data-action="back-list">${icon('arrow-right')}بازگشت به صف</button>
        <header class="detail-heading"><div><p>فاکتور <bdi>${invoiceCode.format(order.number)}</bdi></p><h2 id="detail-title" tabindex="-1">${safe(order.customer)}</h2><p>فروشنده ${safe(order.seller)}</p></div>${status(stage, order.shortage ? 'دارای کسری' : screens[stage].badge)}</header>
        ${renderTrail(order)}${body}<details class="history"><summary>سابقهٔ رسیدگی</summary><ul>${history}</ul></details>`;
}

function render() {
    renderNavigation();
    renderOverview();
    renderList();
    renderDetails();
    enrichIcons();
}

function switchStage(next, order = null) {
    stage = next;
    selected = order;
    tab = 'payments';
    controls.search.value = '';
    controls.paymentType.value = '';
    render();
}

function notify(text) {
    clearTimeout(toastTimeout);
    controls.toast.hidden = false;
    controls.toast.textContent = text;
    toastTimeout = setTimeout(() => { controls.toast.hidden = true; }, 3400);
}

function errorText(container, message) {
    const error = container.querySelector('.form-error');
    error.textContent = message;
    error.hidden = false;
}

function updateOrder(action, data = {}) {
    const order = selectedOrder();
    const next = changeOrder(order, action, data);
    if (order.stage !== stage) {
        switchStage(order.stage, order.number);
        focusDetail();
        notify(`${invoiceCode.format(order.number)} · ${next}`);
    } else {
        if (action === 'shortage' || action === 'resolveShortage') renderList();
        renderDetails();
        enrichIcons();
    }
}

function openDialog(trigger, action) {
    const order = selectedOrder();
    const remaining = order ? formatBalance(order).remaining : 0;
    const amountInput = `<label class="field">مبلغ به تومان<input name="amount" inputmode="numeric" dir="ltr" maxlength="13" value="${remaining}" autofocus></label>`;
    const options = {
        reset: { title: 'بازنشانی دمو', submit: 'بازنشانی', content: '<p>تغییرهای این جلسه پاک می‌شوند و داده‌های آزمایشی اولیه بازمی‌گردند.</p>' },
        cash: { title: 'ثبت دریافت نقدی', submit: 'ثبت دریافت', content: `${amountInput}<label class="field">شماره مرجع دریافت<input name="ref" dir="ltr" maxlength="40" placeholder="RC-2351"></label>` },
        cheque: { title: 'ثبت چک دریافتی', submit: 'ثبت چک', content: `${amountInput}<div class="form-grid"><label class="field">شماره چک<input name="ref" inputmode="numeric" dir="ltr" maxlength="16" placeholder="۲۱۰۰۴۰۲۳"></label><label class="field">سررسید شمسی<input name="due" type="text" dir="ltr" maxlength="10" placeholder="۱۴۰۵/۱۰/۱۵"></label></div>` },
        return: { title: 'بازگشت به فروش', submit: 'بازگرداندن فاکتور', content: '<label class="field">دلیل درخواست اصلاح<textarea name="reason" maxlength="200" placeholder="موردی را که فروشنده باید اصلاح کند بنویسید…" autofocus></textarea></label>' },
        shortage: { title: 'ثبت کسری جمع‌آوری', submit: 'ثبت کسری', content: '<label class="field">کالا و مقدار کسری<textarea name="reason" maxlength="200" placeholder="نام کالا و تعداد موجود را بنویسید…" autofocus></textarea></label>' },
    };
    modalConfig = { action, ...options[action] };
    modalOpener = trigger;
    controls.form.innerHTML = `<header class="dialog-head"><h2 id="modal-title">${modalConfig.title}</h2><button class="icon-button" type="button" data-action="close-modal" aria-label="بستن">${icon('x')}</button></header>
        <div class="dialog-body">${modalConfig.content}<p class="form-error" role="alert" hidden></p></div><footer class="dialog-foot">${button('انصراف', 'close-modal')}${button(modalConfig.submit, 'save-modal', { type: 'submit', tone: 'primary' })}</footer>`;
    enrichIcons();
    controls.modal.showModal();
}

function focusDetail() {
    byId('detail-title').focus({ preventScroll: true });
    if (matchMedia('(max-width: 680px)').matches) controls.detail.scrollIntoView({ block: 'start' });
}

function selectRow(row) {
    selected = row.dataset.order;
    tab = 'payments';
    controls.list.querySelector('[aria-pressed="true"]')?.setAttribute('aria-pressed', 'false');
    row.setAttribute('aria-pressed', 'true');
    renderDetails();
    enrichIcons();
    if (matchMedia('(max-width: 680px)').matches) focusDetail();
}

document.addEventListener('click', event => {
    const trigger = event.target.closest('button');
    if (!trigger || trigger.disabled || trigger.type === 'submit') return;
    const { stage: target, order, tab: panel, action } = trigger.dataset;
    if (target) {
        switchStage(target);
        byId('navigation').querySelector('[aria-current="page"]').focus({ preventScroll: true });
    } else if (order) {
        selectRow(trigger);
    } else if (panel) {
        tab = panel;
        renderDetails();
        enrichIcons();
        controls.detail.querySelector(`[data-tab="${panel}"]`).focus({ preventScroll: true });
    } else if (['cash', 'cheque', 'return', 'shortage', 'reset'].includes(action)) {
        openDialog(trigger, action);
    } else if (action === 'close-modal') {
        controls.modal.close();
    } else if (action === 'back-list') {
        controls.list.querySelector('[aria-pressed="true"]')?.focus();
    } else if (action) {
        updateOrder(action);
        if (action === 'journal' || action === 'resolveShortage') {
            controls.detail.querySelector(`[data-action="${action === 'journal' ? 'approve' : 'finishPick'}"]:not(:disabled)`)?.focus();
        }
    }
});

document.addEventListener('change', event => {
    if (event.target.dataset.item === undefined) return;
    const index = Number(event.target.dataset.item);
    updateOrder('pickItem', { index, checked: event.target.checked });
    controls.detail.querySelector(`[data-item="${index}"]`).focus({ preventScroll: true });
});

document.addEventListener('submit', event => {
    const form = event.target;
    if (!['modal-form', 'pack-form', 'ship-form'].includes(form.id)) return;
    event.preventDefault();
    const data = Object.fromEntries(new FormData(form));
    try {
        if (form.id === 'pack-form') {
            updateOrder('pack', { boxes: Number(digits(data.boxes)) });
        } else if (form.id === 'ship-form') {
            updateOrder('ship', data);
        } else {
            const { action } = modalConfig;
            if (action === 'reset') {
                orders = createDemo();
                switchStage('finance');
                notify('داده‌های آزمایشی بازنشانی شدند.');
            } else if (action === 'cash' || action === 'cheque') {
                const rawAmount = digits(data.amount).replace(/[٬,\s]/g, '');
                updateOrder('payment', { kind: action, amount: /^\d+$/.test(rawAmount) ? Number(rawAmount) : NaN, ref: digits(data.ref).trim(), due: digits(data.due).trim() });
                notify(action === 'cheque' ? 'چک ثبت شد و در انتظار وصول است.' : 'دریافت نقدی ثبت شد.');
            } else {
                updateOrder(action, data);
            }
            controls.modal.close();
        }
    } catch (error) {
        errorText(form, error.message);
    }
});

controls.modal.addEventListener('close', () => {
    if (modalOpener?.isConnected && !modalOpener.disabled) {
        modalOpener.focus();
    } else {
        const nextControl = controls.detail.querySelector('[data-action="journal"]:not(:disabled)') ?? byId('detail-title');
        nextControl?.focus({ preventScroll: true });
    }
});

function filterList() {
    renderList();
    renderDetails();
    enrichIcons();
}
controls.search.addEventListener('input', filterList);
controls.paymentType.addEventListener('change', filterList);

render();

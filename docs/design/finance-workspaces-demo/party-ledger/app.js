const icons = {
    book: '<path d="M4 19V5a2 2 0 0 1 2-2h13v17H6a2 2 0 0 1 0-4h13M8 7h7m-7 4h7"/>',
    users: '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2m20 0v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/><circle cx="9" cy="7" r="4"/>',
    person: '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
    building: '<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M9 7h.01M15 7h.01M9 11h.01M15 11h.01M10 21v-5h4v5"/>',
    package: '<path d="m12 22 9-5V7l-9-5-9 5v10l9 5zm0 0V12M3 7l9 5 9-5M7.5 4.5l9 5"/>',
    flask: '<path d="M9 3h6m-5 0v7l-5 8a2 2 0 0 0 1.7 3h10.6a2 2 0 0 0 1.7-3l-5-8V3M8 15h8"/>',
    left: '<path d="m15 6-6 6 6 6"/>',
    right: '<path d="m9 6 6 6-6 6"/>',
    close: '<path d="m18 6-12 12M6 6l12 12"/>',
    printer: '<path d="M6 9V3h12v6M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><path d="M6 14h12v8H6z"/>',
    sheet: '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zm0 0v6h6M8 12h8m-8 4h8m-4-4v7"/>',
    search: '<circle cx="11" cy="11" r="6.5"/><path d="m20 20-4-4"/>',
    calendar: '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18m-13 5h.01m4 0h.01m4 0h.01"/>',
    down: '<path d="m6 9 6 6 6-6"/>',
    up: '<path d="m6 15 6-6 6 6"/>',
    sort: '<path d="m8 9 4-4 4 4m-8 6 4 4 4-4"/>',
    incoming: '<path d="M18 6 6 18M6 8v10h10"/>',
    outgoing: '<path d="M6 18 18 6M8 6h10v10"/>',
    check: '<path d="M20 12v5a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h10m-7 9 3 3 8-8"/>',
};

const fa = new Intl.NumberFormat('fa-IR');
const nameSort = new Intl.Collator('fa-IR');
const formatNumber = value => fa.format(value);
const numeric = value => String(value).replace(/[۰-۹٠-٩]/g, digit => String(digit.charCodeAt(0) & 15));
const persian = value => String(value).replace(/\d/g, digit => '۰۱۲۳۴۵۶۷۸۹'[digit]);
const normalize = value => numeric(value).toLowerCase().replace(/ي/g, 'ی').replace(/ك/g, 'ک').replace(/[\s\u200c\-]+/g, '');
const code = value => `<bdi dir="ltr">${persian(value)}</bdi>`;
const iso = (year, month, day) => `${year}/${String(month).padStart(2, '0')}/${String(day).padStart(2, '0')}`;

const dayLimit = (year, month) => month < 7 ? 31 : month < 12 ? 30 : 29;
const fullYear = year => [iso(year, 1, 1), iso(year, 12, dayLimit(year, 12))];
const years = ['1405', '1404'];
const defaultRange = fullYear(years[0]);
const state = { year: years[0], start: defaultRange[0], end: defaultRange[1], role: 'all', search: '', side: 'all', sort: 'code', direction: 'ascending', kinds: 'all' };
const rowNames = ['همهٔ اشخاص', 'مشتریان', 'تأمین‌کنندگان', 'هر دو نقش'];
const roleValues = ['all', 'customer', 'supplier', 'dual'];
const ledgerColumns = [['شخص', 'name'], ['نقش'], ['ماندهٔ اول بازه', 'opening'], ['گردش بدهکار', 'debit'], ['گردش بستانکار', 'credit'], ['ماندهٔ پایان', 'closing'], ['عملیات']];
const statementColumns = ['تاریخ', 'سند', 'شرح و مرجع', 'بدهکار', 'بستانکار', 'مانده پس از ثبت'];
const sideLabel = number => number > 0 ? 'بدهکار' : number < 0 ? 'بستانکار' : 'تسویه';
const sideClass = number => number > 0 ? 'debit' : number < 0 ? 'credit' : 'zero';

let current = { mode: 'list' };
let lastPartyLink = null;
let dialogOpener = null;
let notificationTimer;

function svg(name) {
    return `<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${icons[name]}</svg>`;
}

function hydrateIcons() {
    document.querySelectorAll('[data-icon]').forEach(element => { element.innerHTML = svg(element.dataset.icon); });
}

function balance(value) {
    return `<span class="balance ${sideClass(value)}"><strong>${formatNumber(Math.abs(value))}</strong><span class="secondary">${sideLabel(value)}</span></span>`;
}

function money(value) {
    return value ? formatNumber(value) : '<span class="amount-zero" aria-label="صفر">–</span>';
}

function summarize(person, role, start = state.start, end = state.end) {
    const transactions = demoEntries.filter(entry => entry.party === person.code && entry.role === role && entry.status === 'posted')
        .sort((a, b) => a.date.localeCompare(b.date) || a.number.localeCompare(b.number));
    let opening = person.accounts[role];
    let debit = 0;
    let credit = 0;
    let closing = opening;
    const rows = [];
    for (const entry of transactions) {
        if (entry.date > end) break;
        closing += entry.debit - entry.credit;
        if (entry.date < start) {
            opening = closing;
            continue;
        }
        debit += entry.debit;
        credit += entry.credit;
        rows.push({ ...entry, running: closing });
    }
    return { person, role, opening, debit, credit, closing, rows };
}

function filteredAccounts() {
    const search = normalize(state.search.trim());
    const result = people.flatMap(person => {
        const roles = Object.keys(person.accounts);
        if (search && ![person.name, person.code, person.city, person.phone].some(value => normalize(value).includes(search))) return [];
        if (state.role === 'dual' && roles.length < 2) return [];
        return roles.filter(role => ['all', 'dual', role].includes(state.role)).map(role => summarize(person, role));
    }).filter(row => state.side === 'all' || sideClass(row.closing) === state.side);

    return result.sort((a, b) => {
        const order = state.sort === 'name' ? nameSort.compare(a.person.name, b.person.name)
            : state.sort === 'code' ? a.person.code.localeCompare(b.person.code)
            : a[state.sort] - b[state.sort];
        return (state.direction === 'ascending' ? order : -order) || a.person.code.localeCompare(b.person.code) || a.role.localeCompare(b.role);
    });
}

function totals(rows) {
    return rows.reduce((total, row) => ({
        debit: total.debit + row.debit, credit: total.credit + row.credit,
        debitBalance: total.debitBalance + Math.max(0, row.closing), creditBalance: total.creditBalance + Math.max(0, -row.closing),
    }), { debit: 0, credit: 0, debitBalance: 0, creditBalance: 0 });
}

function rangeText() {
    return `${code(state.start)} تا ${code(state.end)}`;
}

function numberOfPeople(accounts) {
    return new Set(accounts.map(row => row.person.code)).size;
}

function routeFor(person, role) {
    return `#person/${person.code}/${role}`;
}

function metric(label, number, icon, tone, unit = 'تومان') {
    return `<div class="metric"><span class="metric-icon" data-tone="${tone}">${svg(icon)}</span><div><span class="label">${label}</span><strong>${formatNumber(Math.abs(number))}</strong> <span class="unit">${unit}</span></div></div>`;
}

function hero(title, description, icon, person = false) {
    return `<header class="hero"><div class="hero-title"><span class="hero-icon">${svg(icon)}</span><div><h1>${title}</h1>${description}</div></div>
        <div class="hero-actions"><button class="button quiet" type="button" data-action="preview">${svg('printer')} ${person ? 'چاپ صورت‌حساب' : 'چاپ فهرست'}</button>
        <button class="button export" type="button" data-action="excel">${svg('sheet')} خروجی اکسل</button></div></header>`;
}

function periodButton() {
    return `<button type="button" class="button" data-action="range" aria-haspopup="dialog">${svg('calendar')} <span>سال ${persian(state.year)}</span> <span class="period-divider" aria-hidden="true">·</span> <span>${rangeText()}</span> ${svg('down')}</button>`;
}

function roleTag(role) {
    return `<span class="tag" data-tone="${role === 'customer' ? 'blue' : 'teal'}">${accountRoles[role].label}</span>`;
}

function reportCaption(showCount) {
    return `<div class="register-head"><div class="register-caption"><h2>${showCount ? 'فهرست طرف‌حساب‌ها' : 'دفتر گردش'}</h2><span class="count" id="row-count" aria-live="polite"></span></div>${periodButton()}</div>`;
}

function emptyMessage(head, sub, reset = false) {
    return `<div class="empty"><span class="metric-icon">${svg('search')}</span><h3>${head}</h3><p>${sub}</p>${reset ? '<button class="button" type="button" data-action="reset">پاک کردن فیلترها</button>' : ''}</div>`;
}

function ledger() {
    return `${hero('گردش حساب اشخاص', '<p>مرور مانده و ریز گردش مشتریان و تأمین‌کنندگان</p>', 'book')}
        <section class="summary" id="summary" aria-label="خلاصهٔ مانده‌ها"></section>
        <section class="surface" aria-label="فهرست طرف‌حساب‌ها">${reportCaption(true)}
        <div class="register-tools"><div class="segments" aria-label="نوع طرف‌حساب">${roleValues.map((role, index) => `<button type="button" data-role="${role}" aria-pressed="${state.role === role}">${rowNames[index]}</button>`).join('')}</div>
        <div class="tool-group"><label class="search">${svg('search')}<span class="sr-only">جست‌وجوی شخص</span><input id="party-search" type="search" placeholder="نام، کد یا موبایل…" autocomplete="off"></label>
        <select id="balance-filter" aria-label="وضعیت مانده"><option value="all">همهٔ مانده‌ها</option><option value="debit">بدهکار</option><option value="credit">بستانکار</option><option value="zero">تسویه</option></select></div></div>
        <div id="results" class="table-zone"></div><footer class="register-footer"><span>${svg('check')} مبنا، ردیف‌های قطعی دفتر است</span><span>واحد مبالغ: تومان</span></footer></section>`;
}

function ledgerHeader() {
    return ledgerColumns.map(([label, key], index) => {
        const active = state.sort === key;
        const arrow = state.direction === 'ascending' ? 'up' : 'down';
        const content = key ? `<button type="button" class="head-sort" data-sort="${key}">${label}${svg(active ? arrow : 'sort')}</button>` : label;
        const align = index >= 2 && index < 6 ? ' class="num"' : '';
        return `<th scope="col"${align}${active ? ` aria-sort="${state.direction}"` : ''}>${content}</th>`;
    }).join('');
}

function tableRow(row) {
    const { person, role } = row;
    const dual = Object.keys(person.accounts).length > 1;
    const tone = dual ? 'violet' : role === 'supplier' ? 'teal' : 'blue';
    const link = routeFor(person, role);
    return `<tr><td><div class="identity"><span class="avatar" data-tone="${tone}">${svg(person.type === 'legal' ? 'building' : 'person')}</span>
        <div><h3><a href="${link}" data-party-link>${person.name}</a></h3><span class="secondary">${code(person.code)} · ${person.city}</span></div></div></td>
        <td class="role-column">${roleTag(role)}</td><td class="num" data-label="ماندهٔ اول بازه">${balance(row.opening)}</td>
        <td class="num" data-label="گردش بدهکار">${money(row.debit)}</td><td class="num" data-label="گردش بستانکار">${money(row.credit)}</td>
        <td class="num end-balance" data-label="ماندهٔ پایان">${balance(row.closing)}</td><td><a class="row-action" href="${link}" data-party-link aria-label="ریز گردش ${person.name}، ${accountRoles[role].label}">ریز گردش ${svg('left')}</a></td></tr>`;
}

function refreshLedger(focusSort) {
    const accounts = filteredAccounts();
    const amounts = totals(accounts);
    const peopleCount = numberOfPeople(accounts);
    document.querySelector('#summary').innerHTML = metric('مانده‌های بدهکار', amounts.debitBalance, 'incoming', 'blue')
        + metric('مانده‌های بستانکار', amounts.creditBalance, 'outgoing', 'rose')
        + metric('طرف‌حساب در نتیجه', peopleCount, 'users', 'teal', 'شخص');
    document.querySelector('#row-count').textContent = `${formatNumber(peopleCount)} شخص · ${formatNumber(accounts.length)} حساب`;
    document.querySelector('#results').innerHTML = accounts.length ? `<table class="data-table party-report" aria-label="گردش و ماندهٔ طرف‌حساب‌ها"><thead><tr>${ledgerHeader()}</tr></thead>
        <tbody>${accounts.map(tableRow).join('')}</tbody><tfoot><tr><td colspan="3">جمع گردش بازه</td><td class="num">${formatNumber(amounts.debit)}</td>
        <td class="num">${formatNumber(amounts.credit)}</td><td colspan="2"></td></tr></tfoot></table>`
        : emptyMessage('طرف‌حسابی پیدا نشد', 'جست‌وجو یا وضعیت مانده را تغییر دهید.', true);
    document.querySelectorAll('button[data-role]').forEach(item => item.setAttribute('aria-pressed', String(item.dataset.role === state.role)));
    document.querySelectorAll('.rail-nav a').forEach(item => item.removeAttribute('aria-current'));
    const navLocation = state.role === 'customer' ? '#parties/customers' : state.role === 'supplier' ? '#parties/suppliers' : '#parties';
    document.querySelector(`.rail-nav a[href="${navLocation}"]`).setAttribute('aria-current', 'page');
    if (focusSort) document.querySelector(`[data-sort="${focusSort}"]`)?.focus();
}

function statement(person, role) {
    const account = summarize(person, role);
    const otherRoles = Object.keys(person.accounts).filter(value => value !== role);
    const description = `<p class="profile-meta"><span>${accountRoles[role].label}</span><span>کد ${code(person.code)}</span><span>${person.city}</span></p>`;
    const otherLinks = otherRoles.map(other => `<a class="button" href="${routeFor(person, other)}">حساب ${accountRoles[other].label} همین شخص ${svg('left')}</a>`).join('');
    const kindOptions = Object.entries(eventTypes).map(([key, event]) => `<option value="${key}">${event.label}</option>`).join('');
    return `<a class="back-line" href="#parties">${svg('right')} بازگشت به فهرست اشخاص</a>${hero(person.name, description, 'person', true)}
        <section class="summary four" aria-label="خلاصهٔ صورت‌حساب">${metric('ماندهٔ اول بازه', account.opening, 'book', 'blue', sideLabel(account.opening))}
        ${metric('گردش بدهکار', account.debit, 'incoming', 'blue')}${metric('گردش بستانکار', account.credit, 'outgoing', 'rose')}
        ${metric('ماندهٔ پایان', account.closing, 'check', account.closing < 0 ? 'rose' : 'teal', sideLabel(account.closing))}</section>
        <section class="surface" aria-label="صورت‌حساب">${reportCaption(false)}
            <div class="register-tools"><div class="account-line"><span class="tag" data-tone="blue">${code(accountRoles[role].code)}</span><strong>${accountRoles[role].account}</strong>${otherLinks}</div>
            <select id="event-filter" aria-label="نوع رویداد"><option value="all">همهٔ رویدادها</option>${kindOptions}</select></div>
            <div id="results" class="table-zone"></div><footer class="register-footer"><span>${svg('check')} مانده‌ها بر پایهٔ کل گردش بازه‌اند</span><span>واحد مبالغ: تومان</span></footer>
        </section>`;
}

function visibleMovements(report) {
    return report.rows.filter(entry => state.kinds === 'all' || entry.kind === state.kinds);
}

function statementRow(entry) {
    const event = eventTypes[entry.kind];
    return `<tr><td>${code(entry.date)}</td><td><button class="doc-link" type="button" data-document="${entry.number}" aria-haspopup="dialog">سند ${code(entry.number)}</button></td>
        <td><span class="movement-description">${entry.description}</span><span class="secondary"><span class="tag" data-tone="${event.tone}">${event.label}</span> ${code(entry.source)}</span></td>
        <td class="num" data-label="بدهکار">${money(entry.debit)}</td><td class="num" data-label="بستانکار">${money(entry.credit)}</td>
        <td class="num" data-label="مانده">${balance(entry.running)}</td></tr>`;
}

function refreshStatement() {
    const account = summarize(current.person, current.role);
    const rows = visibleMovements(account);
    document.querySelector('#row-count').textContent = `${formatNumber(rows.length)} رویداد`;
    const opening = `<tr class="opening-row"><td colspan="5">ماندهٔ پیش از ${code(state.start)}</td><td class="num">${balance(account.opening)}</td></tr>`;
    document.querySelector('#results').innerHTML = `<table class="data-table movement-report" aria-label="ردیف‌های گردش حساب"><thead><tr>${statementColumns.map((label, index) => `<th scope="col"${index > 2 ? ' class="num"' : ''}>${label}</th>`).join('')}</tr></thead>
        <tbody>${opening}${rows.map(statementRow).join('')}</tbody></table>`
        + (rows.length ? '' : emptyMessage('گردشی در این نما وجود ندارد', 'بازه یا نوع رویداد را تغییر دهید.'));
}

function readRoute(restoreFocus = false, focusHeading = false) {
    const [page, key, role] = location.hash.slice(1).split('/');
    const person = people.find(item => item.code === key);
    const workspace = document.querySelector('#workspace');
    if (page === 'person' && person && Object.hasOwn(person.accounts, role)) {
        current = { mode: 'person', person, role };
        workspace.innerHTML = statement(person, role);
        document.querySelector('#event-filter').value = state.kinds;
        refreshStatement();
    } else {
        if (key === 'customers') state.role = 'customer';
        if (key === 'suppliers') state.role = 'supplier';
        current = { mode: 'list' };
        workspace.innerHTML = ledger();
        document.querySelector('#party-search').value = state.search;
        document.querySelector('#balance-filter').value = state.side;
        refreshLedger();
    }
    document.querySelector('#trail-current').textContent = current.mode === 'person' ? 'صورت‌حساب شخص' : 'گردش حساب اشخاص';
    hydrateIcons();
    const restored = restoreFocus && lastPartyLink && Array.from(workspace.querySelectorAll('[data-party-link]')).find(link => link.getAttribute('href') === lastPartyLink);
    if (restored) restored.focus();
    else if (focusHeading) {
        window.scrollTo(0, 0);
        workspace.focus({ preventScroll: true });
    }
}

function notify(message) {
    const element = document.querySelector('#notification');
    clearTimeout(notificationTimer);
    element.textContent = message;
    element.hidden = false;
    notificationTimer = setTimeout(() => { element.hidden = true; }, 2800);
}

function showDialog(id, opener) {
    const dialog = document.querySelector(id);
    dialogOpener = opener;
    dialog.showModal();
    dialog.querySelector('input, select, [data-close]')?.focus();
}

function presetDates(form, preset) {
    const year = form.elements.year.value;
    const [start, end] = preset === 'month' ? [iso(year, 9, 1), iso(year, 9, 30)] : fullYear(year);
    form.elements.start.value = persian(start);
    form.elements.end.value = persian(end);
    clearDateError();
}

function parseDate(value, year) {
    const match = numeric(value).trim().match(/^(\d{4})[/-](\d{1,2})[/-](\d{1,2})$/);
    if (!match || match[1] !== year) return null;
    const month = Number(match[2]);
    const day = Number(match[3]);
    if (month < 1 || month > 12 || day < 1 || day > dayLimit(year, month)) return null;
    return iso(year, month, day);
}

function clearDateError() {
    document.querySelector('#date-error').hidden = true;
    document.querySelectorAll('#range-form [aria-invalid]').forEach(field => field.removeAttribute('aria-invalid'));
}

function dateError(field, message) {
    const error = document.querySelector('#date-error');
    field.setAttribute('aria-invalid', 'true');
    error.textContent = message;
    error.hidden = false;
    field.focus();
}

function openRange(opener) {
    const form = document.querySelector('#range-form');
    form.elements.year.value = state.year;
    form.elements.start.value = persian(state.start);
    form.elements.end.value = persian(state.end);
    clearDateError();
    showDialog('#range-dialog', opener);
    form.elements.year.focus();
}

function submitRange(event) {
    event.preventDefault();
    clearDateError();
    const form = event.target;
    const year = form.elements.year.value;
    const start = parseDate(form.elements.start.value, year);
    const end = parseDate(form.elements.end.value, year);
    if (!start) return dateError(form.elements.start, 'تاریخ شروع را شمسی و در سال مالی انتخاب‌شده وارد کنید.');
    if (!end) return dateError(form.elements.end, 'تاریخ پایان را شمسی و در سال مالی انتخاب‌شده وارد کنید.');
    if (start > end) return dateError(form.elements.end, 'تاریخ پایان باید بعد از تاریخ شروع یا برابر آن باشد.');
    Object.assign(state, { year, start, end });
    form.closest('dialog').close();
    readRoute();
    document.querySelector('[data-action="range"]').focus();
}

function openDocument(trigger) {
    const entry = demoEntries.find(item => item.number === trigger.dataset.document && item.status === 'posted');
    if (!entry || current.mode !== 'person') return;
    const event = eventTypes[entry.kind];
    const role = accountRoles[entry.role];
    document.querySelector('#document-title').innerHTML = `سند حسابداری ${code(entry.number)}`;
    document.querySelector('#document-subtitle').innerHTML = entry.description;
    document.querySelector('#document-content').innerHTML = `<dl class="doc-meta"><div><dt>تاریخ سند</dt><dd>${code(entry.date)}</dd></div>
        <div><dt>مدرک مبدأ</dt><dd>${event.label} ${code(entry.source)}</dd></div><div><dt>وضعیت</dt><dd><span class="tag" data-tone="teal">قطعی</span></dd></div></dl>
        <div class="table-zone" tabindex="0" aria-label="ردیف‌های سند"><table><thead><tr><th scope="col">حساب معین</th><th scope="col">تفصیلی</th><th scope="col" class="num">بدهکار</th><th scope="col" class="num">بستانکار</th></tr></thead>
        <tbody><tr><td>${role.account} ${code(role.code)}</td><td>${current.person.name}</td><td class="num">${money(entry.debit)}</td><td class="num">${money(entry.credit)}</td></tr>
        <tr><td>${event.opposing}</td><td>—</td><td class="num">${money(entry.credit)}</td><td class="num">${money(entry.debit)}</td></tr></tbody>
        <tfoot><tr><td colspan="2">جمع سند · تومان</td><td class="num">${formatNumber(entry.debit + entry.credit)}</td><td class="num">${formatNumber(entry.debit + entry.credit)}</td></tr></tfoot></table></div>`;
    showDialog('#document-dialog', trigger);
}

function exportedReport() {
    if (current.mode === 'person') {
        const report = summarize(current.person, current.role);
        const events = visibleMovements(report);
        const opening = ['', '', `ماندهٔ ابتدای بازه (${sideLabel(report.opening)})`, '', '', '', '', report.opening];
        const rows = events.map(entry => [entry.date, entry.number, entry.description, eventTypes[entry.kind].label,
            entry.source, entry.debit, entry.credit, entry.running]);
        const closing = ['', '', `ماندهٔ پایان بازه (${sideLabel(report.closing)})`, '', '', report.debit, report.credit, report.closing];
        return {
            title: `صورت‌حساب ${current.person.name} · ${accountRoles[current.role].label}`,
            notes: state.kinds === 'all' ? 'همهٔ رویدادها' : `فیلتر نمایش: ${eventTypes[state.kinds].label} · مانده و جمع بر مبنای کل بازه`,
            headings: ['تاریخ شمسی', 'شماره سند', 'شرح', 'نوع', 'مدرک مبدأ', 'بدهکار', 'بستانکار', 'مانده'],
            rows: [opening, ...rows, closing],
        };
    }
    const rows = filteredAccounts().map(row => [row.person.code, row.person.name, accountRoles[row.role].label,
        row.opening, row.debit, row.credit, row.closing, sideLabel(row.closing)]);
    return {
        title: 'فهرست گردش حساب اشخاص',
        notes: `${rowNames[roleValues.indexOf(state.role)]} · ${formatNumber(rows.length)} حساب`,
        headings: ['کد شخص', 'طرف‌حساب', 'نقش', 'ماندهٔ اول بازه', 'گردش بدهکار', 'گردش بستانکار', 'ماندهٔ پایان', 'وضعیت مانده'],
        rows,
    };
}

function openPrint(opener) {
    const report = exportedReport();
    const columns = report.headings.map(label => `<th scope="col">${label}</th>`).join('');
    const rows = report.rows.map(row => `<tr>${row.map(cell => typeof cell === 'number' ? `<td class="num">${formatNumber(cell)}</td>` : `<td>${persian(cell)}</td>`).join('')}</tr>`).join('');
    document.querySelector('#report-preview').innerHTML = `<div class="report-heading"><h3>${report.title}</h3><span>ویرا · نمونهٔ آزمایشی</span></div>
        <p class="report-info">${rangeText()} · واحد مبالغ: تومان · ${report.notes}</p><table><thead><tr>${columns}</tr></thead><tbody>${rows}</tbody></table>`;
    showDialog('#print-dialog', opener);
}

function saveExcel() {
    const report = exportedReport();
    const rows = [[report.title], [`${state.start} تا ${state.end} · تومان · نمونهٔ آزمایشی`], [report.notes], report.headings, ...report.rows];
    const file = new Blob(buildXlsx(rows), { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' });
    const url = URL.createObjectURL(file);
    const link = document.createElement('a');
    link.href = url;
    link.download = `vira-${current.mode === 'person' ? 'statement-' + current.person.code : 'parties'}-${state.year}.xlsx`;
    link.click();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
    notify('فایل اکسل آماده شد.');
}

function resetFilters() {
    Object.assign(state, { role: 'all', search: '', side: 'all' });
    if (location.hash.startsWith('#parties/')) history.replaceState(null, '', '#parties');
    readRoute();
    document.querySelector('#party-search').focus();
}

function clickHandler(event) {
    const target = event.target.closest('button, a');
    if (!target) return;
    if (target.matches('.skip-link')) {
        event.preventDefault();
        document.querySelector('#workspace').focus();
    }
    if (target.matches('[data-party-link]')) {
        lastPartyLink = target.getAttribute('href');
        state.kinds = 'all';
    }
    if (target.matches('.brand, .rail-current')) {
        state.role = 'all';
        if (current.mode === 'list') refreshLedger();
    }
    if (target.matches('[data-close]')) target.closest('dialog').close();
    if (target.dataset.preset) presetDates(target.closest('form'), target.dataset.preset);
    if (target.dataset.document) openDocument(target);
    if (target.dataset.role) {
        state.role = target.dataset.role;
        if (location.hash.startsWith('#parties/')) history.replaceState(null, '', '#parties');
        refreshLedger();
    }
    if (target.dataset.sort) {
        const next = target.dataset.sort;
        state.direction = state.sort === next
            ? (state.direction === 'ascending' ? 'descending' : 'ascending')
            : (next === 'name' ? 'ascending' : 'descending');
        state.sort = next;
        refreshLedger(next);
    }
    const actions = { range: () => openRange(target), reset: resetFilters, preview: () => openPrint(target), excel: saveExcel, print: () => window.print() };
    actions[target.dataset.action]?.();
}

function init() {
    document.addEventListener('click', clickHandler);
    document.addEventListener('input', ({ target }) => {
        if (target.id === 'party-search') {
            state.search = target.value;
            refreshLedger();
        }
        if (target.closest('#range-form') && target.tagName === 'INPUT') clearDateError();
    });
    document.addEventListener('change', ({ target }) => {
        if (target.id === 'balance-filter') { state.side = target.value; refreshLedger(); }
        if (target.id === 'event-filter') { state.kinds = target.value; refreshStatement(); }
        if (target.matches('#range-form select')) presetDates(target.form, 'year');
    });
    document.querySelector('#range-form').addEventListener('submit', submitRange);
    document.querySelectorAll('dialog').forEach(dialog => dialog.addEventListener('close', () => {
        if (dialogOpener?.isConnected) dialogOpener.focus();
        dialogOpener = null;
    }));
    window.addEventListener('hashchange', () => readRoute(current.mode === 'person' && location.hash === '#parties', true));
    readRoute();
}

if (typeof document !== 'undefined') init();

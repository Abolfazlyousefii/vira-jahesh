import {
    amount,
    allocation,
    filtered,
    latin,
    normalized,
    optionEntries,
} from './collection-math.js';
import {
    Wallet,
    FileCheck2,
    ReceiptText,
    Printer,
    Sheet,
    Plus,
    ChevronLeft,
    Search,
    Check,
    X,
    Trash2,
    ArrowLeft,
    History,
    ArrowRight,
    Info,
    UserRound,
    FileText,
    Store,
    Clock3,
} from 'lucide';

const root = document.querySelector('#collections-app');
if (root?.querySelector('#collection-data')) start(root);

function start(root) {
    const $ = (s) => root.querySelector(s),
        main = $('#collection-main'),
        dlg = $('#collection-dialog'),
        url = root.dataset.url;
    let db = JSON.parse($('#collection-data').textContent),
        opener,
        busy = false,
        limit = 60,
        draft,
        quote,
        stage;
    const query = new URLSearchParams(location.search);
    const modes = {
        open: 'مطالبات باز',
        cheques: 'چک در جریان',
        paid: 'تسویه‌شده',
        review: 'نیازمند بررسی',
        all: 'همه فاکتورها',
    };
    if (db.access.pos) modes.pos = 'صف صندوق';
    const filters = {
        q: (query.get('q') || '').slice(0, 100),
        party: Number(query.get('party')) || 0,
        mode: Object.hasOwn(modes, query.get('mode'))
            ? query.get('mode')
            : 'open',
        order: ['old', 'amount'].includes(query.get('order'))
            ? query.get('order')
            : 'new',
    };
    if (filters.party && filters.mode === 'pos') filters.mode = 'all';
    const ways = {
        cash: 'نقدی',
        bank: 'واریز بانکی',
        terminal: 'کارت‌خوان',
        cheque: 'چک دریافتی',
        voucher: 'رسید خزانه',
        received: 'چک قبلی',
        mixed: 'دریافت ترکیبی',
        card: 'کارت‌خوان',
        terms: 'شرایطی',
    };
    const colors = {
        paid: 'green',
        partial: 'blue',
        open: 'amber',
        cheque: 'violet',
        review: 'rose',
    };
    const icon = (data, size = 18) =>
        `<svg width="${size}" height="${size}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${data
            .map(
                ([tag, attr]) =>
                    `<${tag} ${Object.entries(attr)
                        .map(([k, v]) => `${k}="${v}"`)
                        .join(' ')}/>`,
            )
            .join('')}</svg>`;
    const esc = (v) =>
        String(v ?? '').replace(
            /[<>"'&]/g,
            (k) =>
                ({
                    '<': '&lt;',
                    '>': '&gt;',
                    '"': '&quot;',
                    "'": '&#39;',
                    '&': '&amp;',
                })[k],
        );
    const fa = (v) => esc(v).replace(/[0-9]/g, (d) => '۰۱۲۳۴۵۶۷۸۹'[d]);
    const fmt = new Intl.NumberFormat('fa-IR'),
        money = (n) => `<bdi dir="ltr">${fmt.format(n)}</bdi>`;
    const sum = (rows, key) =>
        rows.reduce((n, r) => n + BigInt(r[key] || 0), 0n);
    const num = (v) => `<bdi dir="ltr">${fa(v)}</bdi>`;
    const btn = (act, text, i, cls = '', attrs = '') =>
        `<button type="button" class="btn ${cls}" data-action="${act}" ${attrs}>${i ? icon(i) : ''}${text}</button>`;
    const link = (href, text, i, cls = 'link') =>
        `<a href="${esc(href)}" class="btn ${cls}" target="_blank" rel="noopener">${i ? icon(i) : ''}${text}</a>`;
    const doc = (type, id, text) =>
        link(root.dataset[type].replace('_id_', Number(id)), text);
    const select = (key, label, options, val, attr = '') =>
        `<select aria-label="${label}" ${attr || `id="${key}"`}>${optionEntries(
            options,
        )
            .map(
                ([k, t]) =>
                    `<option value="${esc(k)}" ${String(val ?? '') === k ? 'selected' : ''}>${esc(t)}</option>`,
            )
            .join('')}</select>`;
    const hint = (text, cls = 'blue') =>
        `<div class="notice ${cls}">${icon(Info, 17)}<div>${text}</div></div>`;
    const pill = (text, c) =>
        `<span class="pill ${c}"><i></i>${esc(text)}</span>`;
    const status = (x) => pill(db.states[x.status], colors[x.status]);
    const table = (headers, rows, empty = 'موردی پیدا نشد.') =>
        rows.length
            ? `<table class="responsive"><thead><tr>${headers.map((t) => `<th scope="col">${t}</th>`).join('')}</tr></thead><tbody>${rows.map((r) => `<tr>${r.map((v, i) => `<td data-label="${headers[i]}">${v}</td>`).join('')}</tr>`).join('')}</tbody></table>`
            : `<div class="empty">${icon(FileText, 26)}<p>${empty}</p></div>`;
    const invoice = (id) => db.invoices.find((x) => x.id === id);
    const canReceive = () =>
        db.access.write && (db.access.treasury || db.access.cheques);
    const tabs = (mode) =>
        mode === 'pos'
            ? db.pending
            : filtered(db.invoices, { mode, party: filters.party });
    const rows = () =>
        filtered(filters.mode === 'pos' ? db.pending : db.invoices, filters);
    const metric = (title, mode, field, i, color) => {
        const list = tabs(mode);
        return `<button class="metric" data-action="mode:${mode}"><span class="symbol ${color}">${icon(i, 22)}</span><span class="metric-txt"><span>${title}</span><strong>${money(sum(list, field))} <small>تومان</small></strong></span><span class="metric-count">${fa(list.length)} فاکتور ${icon(ChevronLeft, 14)}</span></button>`;
    };
    function render() {
        const customer =
            filters.party &&
            db.invoices.find((x) => x.party === filters.party)?.customer;
        main.innerHTML = `<div class="heading"><div class="title"><span class="symbol">${icon(Wallet, 25)}</span><div><h1>مطالبات و تسویه فروش</h1><p>${customer ? esc(customer) : 'پیگیری دریافت‌ها و ماندهٔ فاکتورهای فروش'}</p></div></div><div class="tools">
      <a class="btn" id="print" target="_blank" rel="noopener">${icon(Printer)}چاپ</a><a class="btn" id="xlsx" download>${icon(Sheet)}اکسل</a>${canReceive() && tabs('open').length ? btn('choose', 'ثبت دریافت', Plus, 'primary') : ''}</div></div>
      <div class="metrics">${metric('ماندهٔ قابل دریافت', 'open', 'open', ReceiptText, 'blue')}${metric('چک در جریان', 'cheques', 'cheques', Clock3, 'violet')}${metric('فاکتورهای تسویه‌شده', 'paid', 'received', FileCheck2, 'green')}</div>
      <section class="panel"><div class="tabs">${Object.entries(modes)
          .map(([k, v]) => [k, tabs(k).length, v])
          .filter(
              ([k, n]) =>
                  !(k === 'review' && !n && filters.mode !== k) &&
                  !(k === 'pos' && filters.party),
          )
          .map(([k, n, t]) =>
              btn(
                  'mode:' + k,
                  t + `<span>${fa(n)}</span>`,
                  k === 'pos' ? Store : null,
                  'tab ' + (k === 'pos' ? 'pos-tab' : ''),
                  `aria-pressed="${filters.mode === k}"`,
              ),
          )
          .join('')}</div>
      <div class="filters"><label class="finder">${icon(Search)}<input type="search" id="search" maxlength="100" placeholder="شماره فاکتور، مشتری یا فروشنده…" aria-label="جست‌وجو در فاکتورها" value="${esc(filters.q)}"></label>${select('order', 'مرتب‌سازی', { new: 'جدیدترین', old: 'قدیمی‌ترین', amount: filters.mode === 'pos' ? 'بیشترین مبلغ' : 'بیشترین مانده' }, filters.order)}
      ${select('year', 'سال صدور سند فروش', db.years, db.year)}${filters.party ? btn('allParties', 'همه مشتریان', X, 'link') : ''}<span class="unit">مبالغ به تومان</span></div>
      <div id="results"></div></section><footer>${icon(Info, 16)}<span>${filters.mode === 'pos' ? 'فروش‌های جدید صندوق پس از تأیید مالی به دفتر می‌روند. موجودی دوباره کم نمی‌شود.' : 'فاکتورهای دارای سند فروش در سال انتخابی با آخرین وضعیت دریافت تا امروز. چک در جریان از مانده کسر شده و هنوز وصول نشده است.'}</span></footer>`;
        updateList();
    }
    function updateList() {
        const all = rows(),
            display = all.slice(0, limit),
            pos = filters.mode === 'pos';
        const params = new URLSearchParams({ ...filters, year: db.year });
        if (!filters.party) params.delete('party');
        for (const f of ['print', 'xlsx'])
            $('#' + f).href = url + '/output/' + f + '?' + params;
        const person = (x) =>
            `<div class="identity"><span class="avatar ${pos ? 'violet' : 'blue'}">${icon(pos ? Store : UserRound, 17)}</span><div><strong>${esc(x.customer)}</strong><small>${esc(pos ? x.cashier : x.seller)}</small></div></div>`;
        const info = (x) =>
            `<strong>${num(x.invoice)}</strong><small>${num(x.date)}</small>`;
        const empty = filters.q
            ? 'نتیجه‌ای با این جست‌وجو پیدا نشد. ' +
              btn('clear', 'پاک کردن جست‌وجو', null, 'link')
            : {
                  open: 'در این سال فاکتور بازی برای دریافت وجود ندارد.',
                  pos: 'فروشی در انتظار تأیید صندوق نیست.',
                  cheques: 'چک در جریانی برای این فاکتورها ثبت نشده است.',
              }[filters.mode] || 'فاکتوری با این وضعیت پیدا نشد.';
        $('#results').innerHTML =
            table(
                pos
                    ? [
                          'مشتری / صندوقدار',
                          'فاکتور / تاریخ',
                          'روش پرداخت',
                          'مبلغ فروش',
                          'مرجوعی',
                          'عملیات',
                      ]
                    : [
                          'مشتری / فروشنده',
                          'فاکتور / تاریخ',
                          'مبلغ کل',
                          'وصول‌شده',
                          'چک در جریان',
                          'مانده',
                          'وضعیت',
                          'عملیات',
                      ],
                display.map((x) =>
                    pos
                        ? [
                              person(x),
                              info(x),
                              ways[x.method],
                              money(x.amount),
                              money(x.returned),
                              btn(
                                  'pos:' + x.id,
                                  db.access.approve ? 'بررسی' : 'مشاهده',
                                  ChevronLeft,
                                  'link',
                              ),
                          ]
                        : [
                              person(x),
                              info(x),
                              money(x.total),
                              money(x.received),
                              x.cheques ? money(x.cheques) : '—',
                              x.reason
                                  ? '—'
                                  : `<strong>${money(x.open)}</strong>`,
                              status(x),
                              `<div class="row-tools">${x.eligible && canReceive() ? btn('pay:' + x.id, 'دریافت', null, 'secondary') : ''}${btn('detail:' + x.id, '', History, 'square quiet', `aria-label="سوابق فاکتور ${fa(x.invoice)}" title="جزئیات و سوابق"`)}</div>`,
                          ],
                ),
                empty,
            ) +
            `<div class="listfoot"><span role="status">${fa(all.length)} فاکتور</span>${all.length > limit ? btn('more', 'نمایش بیشتر', null, 'link') : ''}<span>${pos ? 'مبلغ فروش' : 'ماندهٔ قابل دریافت'}　<b>${money(sum(all, pos ? 'amount' : 'open'))}</b> تومان</span></div>`;
    }
    function show(title, body, foot = '', name = '', wide = true) {
        if (!dlg.open) opener = document.activeElement;
        stage = name;
        dlg.className = wide ? 'wide' : '';
        dlg.innerHTML = `<div class="bar"><h2 id="modal-title" tabindex="-1">${title}</h2>${btn('close', '', X, 'quiet square', 'aria-label="بستن"')}</div><div class="modalbody"><div id="error" role="alert" hidden tabindex="-1"></div>${body}</div>${foot ? `<div class="bar end">${foot}</div>` : ''}`;
        if (!dlg.open) dlg.showModal();
        dlg.scrollTop = 0;
        ($('#collection-dialog [autofocus]') || $('#modal-title')).focus({
            preventScroll: true,
        });
    }
    function close() {
        if (busy) return;
        if (
            ['pay', 'pos', 'review'].includes(stage) &&
            draft?.dirty &&
            !confirm('تغییرات ثبت نشده‌اند. از این فرم خارج می‌شوید؟')
        )
            return;
        dlg.close();
        dlg.innerHTML = '';
        draft = null;
        quote = null;
        stage = '';
        if (opener?.isConnected) opener.focus({ preventScroll: true });
        else main.focus({ preventScroll: true });
    }
    const error = (text) => {
        const el = $('#error');
        el.hidden = false;
        el.textContent = text;
        el.focus({ preventScroll: true });
        dlg.scrollTop = 0;
    };
    const line = (t, v) =>
        `<div><small>${t}</small><strong>${v}</strong></div>`;
    const summary = (x) =>
        `<div class="summary">${line('مبلغ فاکتور', money(x.total))}${line('وصول‌شده', money(x.received))}${line('چک در جریان', money(x.cheques))}${line('ماندهٔ قابل دریافت', x.reason ? '—' : money(x.open))}</div>`;
    function detail(x) {
        const history = x.history.map((h) => [
            num(h.date),
            esc(ways[h.method]),
            money(h.amount),
            pill(
                h.stateLabel,
                h.released
                    ? 'rose'
                    : h.method === 'cheque' && h.state !== 'cleared'
                      ? 'violet'
                      : 'green',
            ),
            h.due ? num(h.due) : '—',
            doc('journal', h.journal, 'سند ' + fa(h.number)) +
                (h.voucher && root.dataset.receipt
                    ? doc('receipt', h.voucher, 'رسید')
                    : ''),
        ]);
        if (x.initial)
            history.unshift([
                num(x.date),
                ways[x.method],
                money(x.initial),
                'هنگام فروش',
                '—',
                doc('journal', x.journal, 'سند ' + fa(x.number)),
            ]);
        show(
            'فاکتور ' + num(x.invoice) + ' · ' + esc(x.customer),
            `<div class="pair">${status(x)}<small>${num(x.date)} · ${fa(x.age)} روز از صدور</small></div>${summary(x)}${x.terms ? hint(esc(x.terms)) : ''}${x.reason ? hint(esc(x.reason) + (x.returned ? ' · بازپرداخت ' + money(x.returned) + ' تومان' : ''), 'amber') : ''}
    <h3>سوابق دریافت و تخصیص <small>تومان</small></h3>${table(['تاریخ', 'روش', 'مبلغ', 'وضعیت', 'سررسید', 'پیگیری'], history, 'دریافتی به این فاکتور تخصیص داده نشده است.')}`,
            doc('invoice', x.id, 'فاکتور فروش') +
                doc('journal', x.journal, 'سند فروش') +
                (x.eligible && canReceive()
                    ? btn('pay:' + x.id, 'ثبت دریافت', Plus, 'primary')
                    : ''),
            'detail',
        );
    }
    function choose() {
        show(
            'انتخاب مشتری',
            `<label class="finder">${icon(Search)}<input id="customer" type="search" autofocus placeholder="نام مشتری یا شماره فاکتور…" aria-label="جست‌وجوی مشتری"></label><div id="choices"></div>`,
            '',
            'choose',
            false,
        );
        choices('');
    }
    function choices(q) {
        const parties = new Map();
        for (const x of tabs('open')) {
            if (!parties.has(x.party))
                parties.set(x.party, { ...x, open: 0n, n: 0, match: false });
            const item = parties.get(x.party);
            item.open += BigInt(x.open);
            item.n++;
            if (normalized(x.customer + x.invoice).includes(normalized(q)))
                item.match = true;
        }
        $('#choices').innerHTML =
            [...parties.values()]
                .filter((x) => x.match)
                .map((x) =>
                    btn(
                        'pay:' + x.id,
                        `<span>${esc(x.customer)}<small>${fa(x.n)} فاکتور باز</small></span><b>${money(x.open)} تومان</b>${icon(ChevronLeft)}`,
                        null,
                        'party-option',
                    ),
                )
                .join('') || '<p class="empty">مشتری پیدا نشد.</p>';
    }

    const field = (k, title, val = '', attr = '', placeholder = '') =>
        `<label>${title}<input data-field="${k}" value="${esc(val)}" ${attr} placeholder="${esc(placeholder)}"></label>`;
    const numeric = 'inputmode="numeric" dir="ltr"';
    const methods = () => ({
        ...(db.access.treasury
            ? { cash: ways.cash, bank: ways.bank, terminal: ways.terminal }
            : {}),
        ...(db.access.cheques ? { cheque: ways.cheque } : {}),
        ...(db.access.existing ? { source: 'دریافت ثبت‌شده' } : {}),
    });
    const payment = (n = 0) => ({
        method: Object.keys(methods())[0],
        amount: n ? fmt.format(n) : '',
    });
    const partTotal = () =>
        draft.items.reduce((s, x) => s + (amount(draft.parts[x.id]) || 0), 0);
    const payTotal = () =>
        draft.payments.reduce((s, x) => s + (amount(x.amount) || 0), 0);
    function pay(x) {
        const items = db.invoices
            .filter((r) => r.party === x.party && r.eligible)
            .sort((a, b) => a.date.localeCompare(b.date) || a.id - b.id);
        draft = {
            x,
            items,
            date: db.today,
            parts: { [x.id]: fmt.format(x.open) },
            syncSale: x.id,
            payments: [payment(x.open)],
            token: crypto.randomUUID(),
            dirty: false,
        };
        editor();
    }
    function editor() {
        const d = draft;
        show(
            'ثبت دریافت · ' + esc(d.x.customer),
            `<div class="grid fields">${field('date', 'تاریخ دریافت یا تخصیص', d.date, 'maxlength="10" dir="ltr"', '۱۴۰۵/۰۱/۰۱')}${field('reference', 'شماره مرجع', d.reference, 'maxlength="80"', 'اختیاری')}${field('note', 'توضیحات', d.note, 'maxlength="500"', 'اختیاری')}</div>
    <div class="pair"><h3>روش‌های دریافت <small>تومان</small></h3>${btn('add', 'روش دیگر', Plus, 'link')}</div>
    <div id="payments"></div>
    <div class="pair"><h3>تخصیص به فاکتورها</h3>${btn('oldest', 'تقسیم از قدیمی‌ترین', null, 'link')}</div>
    <div class="split-rows">${table(
        ['فاکتور / تاریخ', 'ماندهٔ فعلی', 'سهم از دریافت'],
        d.items.map((x) => [
            `<label class="tick"><input type="checkbox" data-use="${x.id}" ${amount(d.parts[x.id]) ? 'checked' : ''}>${num(x.invoice)}<small>${num(x.date)}</small></label>`,
            money(x.open),
            `<input data-part="${x.id}" ${numeric} aria-label="سهم فاکتور ${fa(x.invoice)}" maxlength="20" placeholder="۰" value="${esc(d.parts[x.id])}">`,
        ]),
    )}</div>
    <small>سهم هر فاکتور را وارد کنید یا کل دریافت را به ترتیب تاریخ فاکتورها تقسیم کنید.</small>`,
            `<div id="totals" aria-live="polite"></div>${btn('preview', 'بررسی و ادامه', ArrowLeft, 'primary')}`,
            'pay',
        );
        paintPayments();
        totals();
        const picked = $('.split-rows input:checked');
        if (picked) {
            const box = $('.split-rows');
            const row = picked.closest('tr');
            box.scrollTop =
                row.getBoundingClientRect().top -
                box.getBoundingClientRect().top -
                54;
        }
    }
    function totals() {
        const a = partTotal(),
            p = payTotal();
        $('#totals').innerHTML =
            `<span>دریافت <b>${money(p)}</b></span><span>تخصیص <b>${money(a)}</b></span><span class="${p !== a ? 'diff' : ''}">اختلاف <b>${money(Math.abs(p - a))}</b></span>`;
    }
    function paintPayments() {
        const d = draft;
        $('#payments').innerHTML = d.payments
            .map((r, i) => {
                const method = r.method,
                    bank = method === 'bank',
                    cheque = method === 'cheque',
                    source = method === 'source',
                    terminal = method === 'terminal';
                const f = (k, t, attr = 'maxlength="100"', ph = '') =>
                    field(k, t, r[k], attr, ph);
                let extra = '';
                if (source) {
                    if (d.sources)
                        extra = d.sources.length
                            ? `<label class="full">انتخاب دریافت قبلی${select('', 'سند دریافت', { '': 'انتخاب کنید', ...Object.fromEntries(d.sources.map((x) => [x.method + ':' + x.source_id, ways[x.method] + ' · ' + x.number + ' · ' + x.date + ' · ' + fmt.format(x.amount) + ' تومان'])) }, r.source, 'data-field="source"')}</label><small class="full">برای این مبلغ سند تکراری صادر نمی‌شود.</small>`
                            : hint(
                                  'برای این مشتری دریافتِ قابل تخصیص وجود ندارد.',
                                  'amber',
                              );
                    else
                        extra = `<span class="full" role="status">در حال خواندن دریافت‌های مشتری…</span>`;
                }
                if (bank || terminal)
                    extra = `<label>${bank ? 'حساب بانکی' : 'پایانه'}${select('', 'حساب یا پایانه', { '': 'انتخاب کنید', ...(bank ? db.banks : db.terminals) }, r.bank, 'data-field="bank"')}</label>${f('ref', 'شماره پیگیری', 'maxlength="64" dir="ltr"')}`;
                if (cheque)
                    extra = `${f('ref', 'شناسه صیاد', numeric + ' maxlength="16"', '۱۶ رقم')}${f('issuer', 'صادرکننده', 'maxlength="150"')}${f('bankName', 'نام بانک')}${f('branch', 'شعبه')}${f('series', 'سری', 'maxlength="16"')}${f('serial', 'سریال', numeric + ' maxlength="20"')}${field('issued', 'تاریخ صدور', r.issued ?? d.date, 'dir="ltr" maxlength="10"')}${f('due', 'تاریخ سررسید', 'dir="ltr" maxlength="10"', '۱۴۰۵/۰۱/۰۱')}<label class="tick full"><input type="checkbox" data-field="verified" ${r.verified ? 'checked' : ''}>مشخصات و تأیید چک را در سامانه صیاد بررسی کرده‌ام.</label>`;
                return `<div class="pay-line" data-payment="${i}"><div class="grid pay-top"><label>روش دریافت${select('', 'روش دریافت ' + (i + 1), methods(), method, 'data-field="method"')}</label>${f('amount', 'مبلغ', numeric + ' maxlength="20"', '۰')}${d.payments.length > 1 ? btn('remove:' + i, '', Trash2, 'square quiet', 'aria-label="حذف روش دریافت"') : ''}</div>${extra ? `<div class="grid pay-extra">${extra}</div>` : ''}</div>`;
            })
            .join('');
        if (
            d.payments.some((p) => p.method === 'source') &&
            !d.sources &&
            !d.loading
        )
            loadSources(d);
    }
    async function loadSources(d) {
        d.loading = true;
        try {
            const resp = await request(null, url + '/sources/' + d.x.party);
            d.sources = resp.sources;
            if (draft === d && stage === 'pay') {
                const focus = document.activeElement;
                if (dlg.contains(focus) && focus.closest('[data-payment]')) {
                    const i = focus.closest('[data-payment]').dataset.payment;
                    const field = focus.dataset.field;
                    paintPayments();
                    if (field)
                        $(
                            '[data-payment="' +
                                i +
                                '"] [data-field="' +
                                field +
                                '"]',
                        )?.focus({ preventScroll: true });
                } else paintPayments();
            }
        } catch (e) {
            if (draft === d && stage === 'pay') {
                error(e.message);
                dlg.querySelectorAll('.pay-extra [role=status]').forEach(
                    (node) => {
                        node.innerHTML = btn(
                            'retry',
                            'تلاش دوباره',
                            null,
                            'link',
                        );
                    },
                );
            }
        } finally {
            d.loading = false;
        }
    }
    function payload() {
        const d = draft,
            allocations = [],
            payments = [];
        if (!d.date.trim()) throw Error('تاریخ دریافت را وارد کنید.');
        for (const x of d.items) {
            if (!String(d.parts[x.id] ?? '').trim()) continue;
            const n = amount(d.parts[x.id]);
            if (!n || n > x.open)
                throw Error(
                    'سهم فاکتور ' +
                        x.invoice +
                        ' باید مثبت و حداکثر به اندازهٔ مانده باشد.',
                );
            allocations.push({ sale_id: x.id, amount: n });
        }
        if (!allocations.length || allocations.length > 100)
            throw Error('بین یک تا صد فاکتور انتخاب کنید.');
        for (const [i, r] of d.payments.entries()) {
            const n = amount(r.amount);
            if (!n)
                throw Error(
                    'مبلغ ردیف ' +
                        (i + 1) +
                        ' را به تومان، بدون اعشار و حداکثر یک تریلیون وارد کنید.',
                );
            const p = { ...r, amount: n };
            if (r.method === 'source') {
                const s = d.sources?.find(
                    (x) => x.method + ':' + x.source_id === r.source,
                );
                if (!s || n > s.amount)
                    throw Error('مبلغ و ماندهٔ دریافت قبلی را بررسی کنید.');
                payments.push({
                    method: s.method,
                    source_id: s.source_id,
                    amount: n,
                });
                continue;
            }
            if (p.method === 'cheque') {
                p.issued = latin(p.issued ?? d.date);
                p.due = latin(p.due);
                if (!p.verified) throw Error('بررسی چک در صیاد را تأیید کنید.');
            }
            if (p.ref) p.ref = latin(p.ref.trim());
            payments.push(p);
        }
        if (!Number.isSafeInteger(payTotal()) || partTotal() !== payTotal())
            throw Error('جمع دریافت‌ها باید با جمع سهم فاکتورها برابر باشد.');
        return {
            date: latin(d.date),
            reference: d.reference,
            note: d.note,
            allocations,
            payments,
        };
    }
    function posEditor() {
        const d = draft,
            x = d.x,
            card = x.method === 'card',
            can = db.access.approve;
        show(
            'بررسی فروش صندوق · ' + num(x.invoice),
            `<div class="summary">${line('مشتری', esc(x.customer))}${line('صندوقدار', esc(x.cashier))}${line('تاریخ فروش', num(x.date))}${line(ways[x.method] + ' · تومان', money(x.amount))}</div>
        ${x.returned ? hint('بازپرداخت ' + money(x.returned) + ' تومان است. سند فروش با مبلغ اولیه صادر می‌شود. برگشت از فروش به سند اصلاحی جداگانه نیاز دارد.', 'amber') : ''}
        ${can && card ? `<div class="grid"><label>پایانهٔ کارت‌خوان${select('', 'پایانه', { '': 'انتخاب کنید', ...db.terminals }, d.terminal, 'data-field="terminal"')}</label>${field('reference', 'شماره پیگیری', d.reference, 'maxlength="64" dir="ltr"')}</div>` : ''}
        ${hint(can ? 'این تأیید سند فروش و دریافت اولیه را در تاریخ فروش به دفتر می‌فرستد.' : 'دسترسی ثبت سند صندوق ندارید.')}`,
            doc('invoice', x.id, 'فاکتور فروش') +
                (can
                    ? btn('preview', 'پیش‌نمایش سند', ArrowLeft, 'primary')
                    : ''),
            'pos',
            false,
        );
    }
    function review(q) {
        const d = draft;
        const docs = d.pos ? [{ title: q.label, lines: q.lines }] : q.documents;
        const entries = docs
            .map(
                (doc) =>
                    `<h3>${esc(doc.title)}</h3>${table(
                        ['حساب', 'بدهکار', 'بستانکار'],
                        doc.lines.map((l) => [
                            num(l.code) +
                                ' · ' +
                                esc(l.name) +
                                (l.detail
                                    ? `<small>${esc(l.detail)}</small>`
                                    : ''),
                            l.debit ? money(l.debit) : '—',
                            l.credit ? money(l.credit) : '—',
                        ]),
                    )}`,
            )
            .join('');
        const current = d.pos
            ? ''
            : table(
                  ['فاکتور', 'مانده فعلی', 'مبلغ تخصیص', 'مانده پس از ثبت'],
                  q.allocations.map((r) => [
                      num(r.number),
                      money(r.open),
                      money(r.amount),
                      money(r.remaining),
                  ]),
              );
        const previous = (q.existing || [])
            .map((r) =>
                hint(
                    esc(ways[r.method]) +
                        ' ' +
                        num(r.number) +
                        ' · ' +
                        money(r.amount) +
                        ' تومان، بدون سند جدید',
                ),
            )
            .join('');
        const paymentLabel = (p) => {
            const suffix =
                p.method === 'cheque'
                    ? ' · ' + esc(p.bankName) + ' · سررسید ' + num(p.due)
                    : p.method === 'terminal' || p.method === 'bank'
                      ? ' · پیگیری ' + num(p.ref)
                      : '';
            return `<span>${esc(ways[p.method])}　${money(p.amount)}${suffix}</span>`;
        };
        const payments = d.pos
            ? d.terminal
                ? hint(
                      esc(db.terminals[d.terminal]) +
                          ' · پیگیری ' +
                          num(d.reference),
                  )
                : ''
            : `<div class="sources">${d.input.payments.map(paymentLabel).join('')}</div>`;
        show(
            d.pos ? 'تأیید سند صندوق' : 'تأیید دریافت و تسویه',
            `<div class="pair"><strong>${esc(d.x.customer)} · ${num(q.date)}</strong><b>${money(q.amount)} تومان</b></div>${payments}${current}${previous}${entries}
       ${q.returned ? `<label class="tick warning"><input type="checkbox" id="accept-return">ثبت مبلغ اولیه و لزوم اصلاح جداگانهٔ مرجوعی ${money(q.returned)} تومانی را بررسی کردم.</label>` : ''}
       ${hint(d.pos ? 'فروش و دریافت اولیه در دفتر ثبت می‌شوند. موجودی دوباره کسر نمی‌شود.' : 'سهم فاکتورها به ترتیب بالا از دریافت‌ها تأمین می‌شود. چک تا زمان وصول جداگانه نمایش داده می‌شود.')}`,
            btn('edit', 'بازگشت', ArrowRight) +
                btn('post', 'تأیید و ثبت قطعی', Check, 'primary'),
            'review',
        );
    }
    async function request(data, href = url) {
        let res;
        try {
            res = await fetch(href, {
                method: data ? 'POST' : 'GET',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN':
                        document.querySelector('[name=csrf-token]').content,
                },
                body: data ? JSON.stringify(data) : undefined,
                cache: 'no-store',
            });
        } catch {
            throw Error(
                'ارتباط قطع شد. پیش از تلاش دوباره وضعیت ثبت را بررسی کنید.',
            );
        }
        const result = await res.json().catch(() => null);
        if (!res.ok || !result)
            throw Error(
                (res.status === 422 &&
                    Object.values(result?.errors || {}).flat()[0]) ||
                    {
                        403: 'دسترسی لازم را ندارید.',
                        404: 'فاکتور یا برگه دیگر در دسترس نیست.',
                        419: 'نشست پایان یافته است. صفحه را تازه کنید.',
                        401: 'دوباره وارد ویرا شوید.',
                    }[res.status] ||
                    'پاسخ معتبر دریافت نشد. وضعیت دفتر را بررسی کنید.',
            );
        return result;
    }
    async function submit(confirming) {
        if (busy) return;
        const d = draft;
        if (confirming && $('#accept-return') && !$('#accept-return').checked)
            return error('ابتدا وضعیت برگشت از فروش را بررسی کنید.');
        if (!confirming) {
            try {
                if (d.pos && d.x.method === 'card') {
                    if (!d.terminal)
                        throw Error(
                            'پایانهٔ کارت‌خوان را از فهرست انتخاب کنید.',
                        );
                    if (!d.reference?.trim())
                        throw Error('شماره پیگیری کارت‌خوان را وارد کنید.');
                }
                d.input = d.pos
                    ? {
                          sale_id: d.x.id,
                          terminal: Number(d.terminal) || null,
                          reference: latin(d.reference).trim() || null,
                      }
                    : payload();
            } catch (e) {
                error(e.message);
                return;
            }
        }
        const action = d.pos
            ? confirming
                ? 'posPost'
                : 'posPreview'
            : confirming
              ? 'post'
              : 'preview';
        busy = true;
        dlg.setAttribute('aria-busy', 'true');
        const els = [
            ...dlg.querySelectorAll(
                'button:enabled,input:enabled,select:enabled',
            ),
        ];
        els.forEach((e) => (e.disabled = true));
        const progress = document.createElement('span');
        progress.setAttribute('role', 'status');
        progress.textContent = confirming ? 'در حال ثبت…' : 'در حال بررسی…';
        $('.end').prepend(progress);
        let saved = false;
        try {
            const out = await request({
                ...d.input,
                action,
                ...(confirming ? { token: d.token, digest: quote.digest } : {}),
            });
            if (!confirming) {
                quote = out;
                review(out);
                return;
            }
            saved = true;
            d.dirty = false;
            const next = await request(null, url + '?year=' + db.year);
            if (!next.invoices) throw Error();
            db = next;
            if (!db.access.pos && filters.mode === 'pos') filters.mode = 'all';
            render();

            show(
                d.pos ? 'سند صندوق ثبت شد' : 'تسویه ثبت شد',
                `<div class="pair"><strong>${esc(d.x.customer)}</strong><b>${money(quote.amount)} تومان</b></div>${
                    d.pos
                        ? hint(
                              'فاکتور ' +
                                  num(d.x.invoice) +
                                  ' از صف تأیید خارج شد.',
                              'green',
                          )
                        : table(
                              ['فاکتور', 'مبلغ تخصیص', 'ماندهٔ جدید'],
                              quote.allocations.map((r) => [
                                  num(r.number),
                                  money(r.amount),
                                  money(r.remaining),
                              ]),
                          )
                }`,
                (d.pos
                    ? doc('journal', out.journal, 'مشاهدهٔ سند')
                    : btn(
                          'detail:' + quote.allocations[0].sale_id,
                          'سوابق دریافت',
                          History,
                          'link',
                      )) + btn('close', 'پایان', Check, 'primary'),
                'success',
                false,
            );
        } catch (e) {
            if (saved)
                show(
                    'ثبت انجام شد',
                    hint(
                        'گزارش به‌روز نشد. برای دیدن ماندهٔ جدید صفحه را تازه کنید.',
                        'amber',
                    ),
                    btn('reload', 'تازه‌سازی', null, 'primary'),
                    'done',
                    false,
                );
            else error(e.message);
        } finally {
            busy = false;
            els.forEach((e) => (e.disabled = false));
            progress.remove();
            dlg.removeAttribute('aria-busy');
        }
    }

    function editAmount(p, v) {
        const selected = draft.syncSale && invoice(draft.syncSale);
        p.amount = v;
        if (selected) {
            const id = selected.id;
            const share = Math.min(payTotal(), selected.open);
            draft.parts[id] = share ? fmt.format(share) : '';
            $('[data-use="' + id + '"]').checked = share > 0;
            $('[data-part="' + id + '"]').value = draft.parts[id];
        }
        totals();
    }
    dlg.addEventListener('cancel', (e) => {
        e.preventDefault();
        close();
    });
    root.addEventListener('click', (event) => {
        const el = event.target.closest('[data-action]');
        if (!el || busy) return;
        const [key, v] = el.dataset.action.split(':'),
            id = Number(v);
        switch (key) {
            case 'close':
                close();
                break;
            case 'reload':
                location.reload();
                break;
            case 'mode':
                filters.mode = v;
                limit = 60;
                render();
                $('.tab[data-action="mode:' + v + '"]')?.focus({
                    preventScroll: true,
                });
                break;
            case 'allParties':
                filters.party = 0;
                limit = 60;
                render();
                $('#search').focus();
                break;
            case 'clear':
                filters.q = '';
                $('#search').value = '';
                updateList();
                $('#search').focus();
                break;
            case 'more':
                limit += 60;
                updateList();
                break;
            case 'detail':
                if (invoice(id)) detail(invoice(id));
                else close();
                break;
            case 'choose':
                choose();
                break;
            case 'pay':
                pay(invoice(id));
                break;
            case 'pos':
                draft = {
                    pos: true,
                    x: db.pending.find((x) => x.id === id),
                    dirty: false,
                };
                posEditor();
                break;
            case 'add':
                if (draft.payments.length >= 20)
                    return error('حداکثر ۲۰ روش دریافت در یک ثبت مجاز است.');
                draft.dirty = true;
                draft.payments.push(
                    payment(Math.max(0, partTotal() - payTotal())),
                );
                paintPayments();
                totals();
                $(
                    '[data-payment="' +
                        (draft.payments.length - 1) +
                        '"] select',
                ).focus();
                break;
            case 'remove':
                draft.dirty = true;
                draft.payments.splice(id, 1);
                editAmount(draft.payments[0], draft.payments[0].amount);
                paintPayments();
                totals();
                $('#payments select').focus();
                break;
            case 'retry':
                paintPayments();
                break;
            case 'oldest': {
                const result = allocation(
                    draft.items,
                    draft.x.party,
                    payTotal(),
                );
                if (!result)
                    return error(
                        'مبلغ دریافت را بررسی کنید. تقسیم فقط تا سقف ماندهٔ ۱۰۰ فاکتور امکان دارد.',
                    );
                draft.syncSale = null;
                draft.parts = Object.fromEntries(
                    result.map((p) => [p.sale_id, fmt.format(p.amount)]),
                );
                draft.dirty = true;
                editor();
                $('[data-action="oldest"]').focus();
                break;
            }
            case 'preview':
                submit(false);
                break;
            case 'post':
                submit(true);
                break;
            case 'edit':
                draft.pos ? posEditor() : editor();
                break;
        }
    });
    root.addEventListener('input', (event) => {
        const el = event.target;
        if (el.id === 'search') {
            filters.q = el.value;
            limit = 60;
            updateList();
            return;
        }
        if (el.id === 'customer') {
            choices(el.value);
            return;
        }
        if (!draft || busy || el.tagName === 'SELECT') return;
        const { field, part } = el.dataset;
        if (!part && !field) return;
        draft.dirty = true;
        $('#error').hidden = true;
        if (part) {
            draft.syncSale = null;
            draft.parts[part] = el.value;
            $('[data-use="' + part + '"]').checked = !!amount(el.value);
            totals();
            return;
        }
        const row = el.closest('[data-payment]');
        const obj = row ? draft.payments[row.dataset.payment] : draft;
        if (field === 'amount') editAmount(obj, el.value);
        else obj[field] = el.type === 'checkbox' ? el.checked : el.value;
    });
    root.addEventListener('change', (event) => {
        const el = event.target;
        if (el.id === 'year') {
            const params = new URLSearchParams({ ...filters, year: el.value });
            if (!filters.party) params.delete('party');
            location.assign(url + '?' + params);
            return;
        }
        if (el.id === 'order') {
            filters.order = el.value;
            limit = 60;
            updateList();
            return;
        }
        if (!draft || busy) return;
        const { field, use, part } = el.dataset;
        if (part || field === 'amount') {
            const n = amount(el.value);
            if (n) el.value = fmt.format(n);
            return;
        }
        if (use) {
            draft.dirty = true;
            draft.syncSale = null;
            draft.parts[use] = el.checked
                ? fmt.format(invoice(Number(use)).open)
                : '';
            $('[data-part="' + use + '"]').value = draft.parts[use];
            totals();
            return;
        }
        if (!field || el.tagName !== 'SELECT') return;
        draft.dirty = true;
        $('#error').hidden = true;
        const row = el.closest('[data-payment]');
        if (!row) {
            draft[field] = el.value;
            return;
        }
        const i = row.dataset.payment,
            r = draft.payments[i];
        if (field === 'method') {
            draft.payments[i] = { method: el.value, amount: r.amount };
            paintPayments();
            $('[data-payment="' + i + '"] select').focus({
                preventScroll: true,
            });
            return;
        }
        r[field] = el.value;
        if (field === 'source') {
            const source = draft.sources?.find(
                (x) => x.method + ':' + x.source_id === el.value,
            );
            if (!source) return;
            const n = Math.min(
                source.amount,
                amount(r.amount) || source.amount,
            );
            editAmount(r, fmt.format(n));
            row.querySelector('[data-field="amount"]').value = r.amount;
        }
    });
    render();
    const initial = invoice(Number(query.get('sale')));
    if (initial) detail(initial);
}

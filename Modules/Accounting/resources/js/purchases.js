import * as math from './purchase-math.js';
import {
    ShoppingBag,
    PackageCheck,
    CalendarDays,
    Clock3,
    ChevronLeft,
    ChevronRight,
    BookOpen,
    Check,
    Plus,
    Printer,
    Search,
    X,
    ArrowLeft,
    ArrowRight,
    ArrowUpDown,
    ClipboardList,
    Landmark,
    Wallet,
    ReceiptText,
    FileText,
    Users,
    CircleCheck,
    Info,
    Paperclip,
    Trash2,
    CircleAlert,
    Building2,
    Banknote,
    FileCheck2,
    Eye,
    History,
} from 'lucide';
const icons = {
    ShoppingBag,
    PackageCheck,
    CalendarDays,
    Clock3,
    ChevronLeft,
    ChevronRight,
    BookOpen,
    Check,
    Plus,
    Printer,
    Search,
    X,
    ArrowLeft,
    ArrowRight,
    ArrowUpDown,
    ClipboardList,
    Landmark,
    Wallet,
    ReceiptText,
    FileText,
    Users,
    CircleCheck,
    Info,
    Paperclip,
    Trash2,
    CircleAlert,
    Building2,
    Banknote,
    FileCheck2,
    Eye,
    History,
};

const root = document.querySelector('#purchase-app');
if (root?.querySelector('#purchase-data')) start(root);

function start(root) {
    const $ = (q) => root.querySelector(q),
        main = $('#purchase-main'),
        dlg = $('#purchase-modal');
    const db = JSON.parse($('#purchase-data').textContent);
    const { access, year, closed } = db;
    const canWrite = access.write && !closed;
    const B = {
        ...math,
        goods: db.goods,
        vendors: db.vendors,
        banks: db.banks,
        today: db.today,
    };
    const url = root.dataset.url;
    let proof = null,
        preview = null,
        token,
        busy = false,
        resultIds = [];
    const journalUrl = (id) => url.replace(/purchases$/, 'journals/') + id;
    const icon = (name, size = 18) =>
        `<svg width="${size}" height="${size}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${icons[
            name
        ]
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
                    '&': '&amp;',
                    '<': '&lt;',
                    '>': '&gt;',
                    '"': '&quot;',
                    "'": '&#39;',
                })[k],
        );
    const fa = (x) => esc(x).replace(/[0-9]/g, (d) => '۰۱۲۳۴۵۶۷۸۹'[d]);
    const fmt = new Intl.NumberFormat('fa-IR');
    const money = (n) =>
        Number.isSafeInteger(n)
            ? `<bdi dir="ltr">${fmt.format(n === 0 ? 0 : n)}</bdi>`
            : '—';
    const date = (d) => `<bdi dir="ltr">${fa(d)}</bdi>`;
    const code = (prefix, id) =>
        `<bdi dir="ltr">${prefix}-${fa(String(id).padStart(prefix === 'WH' ? 6 : 5, '0'))}</bdi>`;
    const btn = (a, t, i = '', c = '', rest = '') =>
        `<button type="button" class="btn ${c}" data-action="${a}" ${rest}>${i ? icon(i) : ''}${t}</button>`;
    const square = (a, t, i, c = '') =>
        btn(a, '', i, 'square ' + c, `aria-label="${t}" title="${t}"`);
    const pill = (s, c) => `<span class="pill ${c}"><i></i>${s}</span>`;
    const options = (list, v) =>
        Object.entries(list)
            .map(
                ([i, t]) =>
                    `<option value="${i}" ${String(i) === String(v) ? 'selected' : ''}>${esc(t)}</option>`,
            )
            .join('');
    const sum = B.sum,
        totals = B.totals,
        vendor = (i) => esc(B.vendors[i] || 'انتخاب تأمین‌کننده'),
        price = (rows) => sum(rows, (r) => r.price * r.qty);
    const tabs = {
        queue: 'در انتظار بررسی',
        all: 'فاکتورهای خرید',
        open: 'تسویه‌نشده‌ها',
        due: 'سررسیدها',
    };
    const sections = {
        purchases: ['خرید و تأمین‌کنندگان', 'ShoppingBag'],
        receipts: ['رسیدهای انبار', 'PackageCheck'],
        ledger: ['گردش تأمین‌کنندگان', 'Users'],
        entries: ['اسناد خرید', 'BookOpen'],
    };
    const newFilter = () => ({
        q: '',
        vendor: '',
        order: 'recent',
        only: false,
    });
    let section = 'purchases',
        tab = 'queue',
        filters = newFilter(),
        current = null,
        stage = '',
        payments = [],
        savedScroll = 0,
        opener = null,
        dirty = false,
        toastTimer,
        focusOnClose,
        attachment = null;
    const byId = (id) => db.invoices.find((x) => x.id === +id);
    db.receiptIndex = new Map(db.receipts.map((r) => [r.id, r]));
    const owners = new Map();
    for (const invoice of db.invoices) {
        for (const id of invoice.links) owners.set(id, invoice);
    }
    const linked = (id) => owners.get(id);
    const late = (r) => r.due < B.today && totals(r).open > 0;
    const posted = () => db.invoices.filter((r) => r.posted);
    const avatar = (v) =>
        `<span class="avatar a${v % 5}">${icon('Building2', 19)}</span>`;
    function toast(message) {
        clearTimeout(toastTimer);
        $('#toast').hidden = false;
        $('#toast').textContent = message;
        toastTimer = setTimeout(() => ($('#toast').hidden = true), 3900);
    }
    function modal(title, body, foot = '', cls = '') {
        if (!dlg.open) focusOnClose = document.activeElement;
        dlg.className = cls;
        dlg.innerHTML = `<div class="bar"><h2 id="modal-title">${title}</h2>${square('close', 'بستن', 'X', 'quiet')}</div><div class="modalbody">${body}</div>${foot ? `<div class="end">${foot}</div>` : ''}`;
        if (!dlg.open) dlg.showModal();
        dlg.querySelector('[autofocus],button').focus();
    }
    function close() {
        dlg.close();
        if (focusOnClose?.isConnected)
            focusOnClose.focus({ preventScroll: true });
    }
    function shortcuts() {
        return `<nav class="purchase-links" aria-label="بخش‌های خرید">${Object.entries(
            sections,
        )
            .map(([k, [t, i]]) =>
                btn(
                    'section:' + k,
                    t,
                    i,
                    'quiet',
                    k === section ? 'aria-current="page"' : '',
                ),
            )
            .join('')}
    <select aria-label="بخش خرید" class="section-menu" id="purchase-section">${options(Object.fromEntries(Object.entries(sections).map(([k, [name]]) => [k, name])), section)}</select>
    <select aria-label="سال مالی" id="year">${options(db.years, year)}</select></nav>`;
    }
    const members = (k) =>
        db.invoices.filter((r) =>
            k === 'queue'
                ? !r.posted
                : r.posted && (k === 'all' || totals(r).open > 0),
        );
    function metrics() {
        const a = posted(),
            open = a.filter((r) => totals(r).open > 0),
            overdue = open.filter(late);
        const card = (title, val, i, c, t, caption) =>
            `<button class="metric" data-action="tab:${t}"><span class="symbol ${c}">${icon(i, 21)}</span><span class="metric-txt"><span>${title}</span><strong>${money(val)} <small>تومان</small></strong></span><span class="metric-count">${caption}${icon('ChevronLeft', 14)}</span></button>`;
        return `<div class="metrics">${card(
            'خالص خرید سال',
            sum(a, (r) => totals(r).total - (r.returned || 0)),
            'ShoppingBag',
            'blue',
            'all',
            fa(a.length) + ' فاکتور',
        )}${card(
            'مانده پرداختنی',
            sum(open, (r) => totals(r).open),
            'Wallet',
            'green',
            'open',
            fa(open.length) + ' فاکتور',
        )}${card(
            'سررسید گذشته',
            sum(overdue, (r) => totals(r).open),
            'Clock3',
            'rose',
            'late',
            fa(overdue.length) + ' فاکتور',
        )}</div>`;
    }
    const scrollBox =
        root.closest('.v4-panel-main') || document.scrollingElement;
    function scrollToTop(top) {
        scrollBox.scrollTop = top;
        window.scrollTo(0, top);
    }
    function home(restore = false) {
        current = null;
        stage = '';
        dirty = false;
        payments = [];
        discardPicture();
        const [title, i] = sections[section],
            buying = section === 'purchases';
        main.innerHTML = `<div class="heading"><div class="title"><span class="symbol green">${icon(i, 25)}</span><div><h1>${title}</h1><p>${{ purchases: 'بررسی رسیدها، ثبت خرید و پیگیری مانده فاکتورها', receipts: 'رسیدهای قطعی انبار و فاکتور مرتبط', ledger: 'گردش قطعی حساب پرداختنی در سال مالی انتخاب‌شده', entries: 'سندهای قطعی به تفکیک فاکتور خرید' }[section]}</p></div></div>
      <div class="tools return-tools"><a class="btn" href="${root.dataset.returns}?year=${year}">${icon('History')}برگشت از خرید</a>${buying ? btn('print', 'چاپ فهرست', 'Printer') : ''}${canWrite && db.active.length ? btn('new', 'ثبت فاکتور خرید', 'Plus', 'primary') : ''}</div></div>
      ${buying ? metrics() : ''}${shortcuts()}
      <section class="panel list">
      ${
          buying
              ? `<div class="tabs">${Object.entries(tabs)
                    .map(([k, label]) =>
                        btn(
                            'tab:' + k,
                            `${label}<span>${fa(members(k).length)}</span>`,
                            '',
                            'tab',
                            `aria-pressed="${tab === k}"`,
                        ),
                    )
                    .join(
                        '',
                    )}${btn('unlinked', 'رسیدهای بدون فاکتور <b>' + fa(db.receipts.filter((r) => !linked(r.id)).length) + '</b>', 'PackageCheck', 'unlinked quiet')}</div>`
              : ''
      }
      <div class="filters">
        <label class="finder">${icon('Search')}<input id="query" type="search" aria-label="جست‌وجو" placeholder="${section === 'ledger' ? 'نام تأمین‌کننده…' : 'شماره فاکتور، رسید یا نام تأمین‌کننده…'}" value="${esc(filters.q)}"></label>
        ${section !== 'ledger' ? `<select id="vendor" aria-label="فیلتر تأمین‌کننده"><option value="">همه تأمین‌کنندگان</option>${options(B.vendors, filters.vendor)}</select>` : ''}
        ${buying && tab === 'due' ? `<label class="tick"><input id="only" type="checkbox" ${filters.only ? 'checked' : ''}>فقط معوق</label>` : section === 'receipts' ? `<label class="tick"><input id="only" type="checkbox" ${filters.only ? 'checked' : ''}>بدون فاکتور</label>` : ''}
        ${
            buying
                ? `<label class="sort">${icon('ArrowUpDown', 16)}<select id="order" aria-label="ترتیب فاکتورها">${Object.entries(
                      {
                          recent: 'شماره نزولی',
                          due: 'نزدیک‌ترین سررسید',
                          amount: 'بیشترین مبلغ',
                      },
                  )
                      .map(
                          ([k, l]) =>
                              `<option value="${k}" ${filters.order === k ? 'selected' : ''}>${l}</option>`,
                      )
                      .join('')}</select></label>`
                : ''
        }
        <span class="unit">مبالغ به تومان</span>
      </div>
      <div id="rows"></div></section>
      <footer class="hint">${icon('Info', 16)}${closed ? 'سال خرید بسته است. پرداخت مانده فقط در دورهٔ باز ثبت می‌شود.' : 'ثبت مالی خرید، موجودی رسیدهای قطعی را دوباره افزایش نمی‌دهد.'}</footer>`;
        rows();
        if (restore) {
            scrollToTop(savedScroll);
            if (opener)
                main.querySelector('[data-action="' + opener + '"]')?.focus({
                    preventScroll: true,
                });
        } else {
            scrollToTop(0);
            main.focus({ preventScroll: true });
        }
    }
    function table(headers, body, count, cls = '') {
        return (
            `<table class="${cls}"><thead><tr>${headers.map((t) => `<th scope="col">${t}</th>`).join('')}</tr></thead><tbody>${body}</tbody></table>` +
            (count == null
                ? ''
                : `<div class="listfoot"><span role="status">${fa(count)} نتیجه</span><span>${fa(db.years[year])}</span></div>`)
        );
    }
    function cells(labels, values) {
        return `<tr>${values.map((t, i) => `<td data-label="${labels[i]}">${t}</td>`).join('')}</tr>`;
    }
    function identity(v, sub = '', snapshot = null) {
        return `<div class="identity">${avatar(v)}<div><strong>${snapshot ? esc(snapshot) : vendor(v)}</strong>${sub ? `<small>${sub}</small>` : ''}</div></div>`;
    }
    const go = (a, t) => btn(a, t + icon('ChevronLeft', 15), '', 'link');
    function status(r) {
        const t = totals(r),
            m = B.match(db, r);
        if (!r.posted && !r.lines.length) return pill('بدون اقلام', 'blue');
        if (!r.posted)
            return !m.complete
                ? m.over
                    ? pill('مغایرت تعداد', 'rose')
                    : pill('تحویل ناقص', 'amber')
                : m.priceDiff
                  ? pill('اختلاف قیمت', 'rose')
                  : pill('آماده تأیید', 'green');
        if (r.credit) return pill('طلب از تأمین‌کننده', 'violet');
        return !t.open
            ? pill('تسویه شده', 'green')
            : late(r)
              ? pill('سررسید گذشته', 'rose')
              : r.due === B.today
                ? pill('سررسید امروز', 'amber')
                : pill(t.paid ? 'تسویه بخشی' : 'پرداخت‌نشده', 'blue');
    }
    function rows() {
        const q = B.norm(filters.q);
        const fits = (v, search) =>
            (filters.vendor === '' || +filters.vendor === v) &&
            B.norm(vendor(v) + ' ' + search).includes(q);
        let list, heads, line;
        if (section === 'receipts') {
            list = db.receipts
                .filter(
                    (r) =>
                        fits(
                            r.vendor,
                            `${r.number} ${r.reference || ''} ${linked(r.id)?.ref || ''}`,
                        ) &&
                        (!filters.only || !linked(r.id)),
                )
                .sort((a, b) => b.id - a.id);
            heads = [
                'رسید انبار',
                'تأمین‌کننده',
                'ردیف کالا',
                'مبلغ اقلام',
                'فاکتور مرتبط',
                '',
            ];
            line = (r) => {
                const x = linked(r.id);
                return [
                    btn('receipt:' + r.id, code('WH', r.id), '', 'link') +
                        `<small>${date(r.date)}</small>`,
                    esc(r.name) || vendor(r.vendor),
                    fa(r.lines.length),
                    money(price(r.lines)),
                    x ? code('PI', x.id) : pill('بدون فاکتور', 'amber'),
                    x
                        ? go('view:' + x.id, 'فاکتور')
                        : !canWrite || !db.active.includes(r.vendor)
                          ? '—'
                          : go('from:' + r.id, 'ایجاد فاکتور'),
                ];
            };
        } else if (section === 'ledger') {
            list = Object.keys(B.vendors)
                .map(Number)
                .filter((i) => fits(i, ''));
            heads = [
                'تأمین‌کننده',
                'فاکتور قطعی',
                'گردش بستانکار',
                'گردش بدهکار',
                'مانده حساب',
                '',
            ];
            const counts = new Map();
            for (const invoice of posted())
                counts.set(
                    invoice.vendor,
                    (counts.get(invoice.vendor) ?? 0) + 1,
                );
            line = (v) => {
                const count = counts.get(v) ?? 0;
                return [
                    identity(v),
                    fa(count),
                    money(db.balances[v]?.credit ?? 0),
                    money(db.balances[v]?.debit ?? 0),
                    signed(db.balances[v]?.balance ?? 0),
                    db.balances[v]?.url
                        ? go('statement:' + v, 'ریز گردش')
                        : '—',
                ];
            };
        } else {
            const entry = section === 'entries',
                draft = !entry && tab === 'queue';
            list = members(entry ? 'all' : tab).filter(
                (r) =>
                    fits(
                        r.vendor,
                        [
                            r.ref,
                            r.supplierName,
                            'PI' + String(r.id).padStart(5, '0'),
                            ...r.links.map(
                                (x) => 'WH' + String(x).padStart(6, '0'),
                            ),
                            r.number,
                        ].join(' '),
                    ) &&
                    (!filters.only || late(r)),
            );
            list.sort((a, b) =>
                filters.order === 'amount'
                    ? totals(b).total - totals(a).total
                    : filters.order === 'due'
                      ? a.due.localeCompare(b.due)
                      : b.id - a.id,
            );
            heads = entry
                ? [
                      'سند خرید',
                      'تأمین‌کننده',
                      'فاکتور خرید',
                      'جمع بدهکار',
                      'جمع بستانکار',
                      '',
                  ]
                : [
                      'تأمین‌کننده',
                      'شماره / تاریخ',
                      draft ? 'تطبیق تحویل' : 'سررسید',
                      'مبلغ فاکتور',
                      draft ? 'رسید انبار' : 'مانده',
                      'وضعیت',
                      '',
                  ];
            line = (r) => {
                const t = totals(r),
                    m = B.match(db, r);
                if (entry)
                    return [
                        'سند ' +
                            fa(r.number) +
                            `<small>${date(r.postDate)}</small>`,
                        esc(r.supplierName) || vendor(r.vendor),
                        code('PI', r.id),
                        money(t.total),
                        money(t.total),
                        go('journal:' + r.id, 'نمایش سند'),
                    ];
                const ratio = m.ordered
                    ? Math.floor((100 * m.got) / m.ordered)
                    : 0;
                return [
                    identity(
                        r.vendor,
                        'شماره فروشنده ' + fa(r.ref),
                        r.posted && r.supplierName,
                    ),
                    `<strong>${code('PI', r.id)}</strong><small>${date(r.date)}</small>`,
                    draft
                        ? `<div class="progress ${m.complete ? '' : 'partial'}">${fa(m.got)} از ${fa(m.ordered)} ردیف<span><i style="width:${ratio}%"></i></span></div>`
                        : date(r.due),
                    `<strong>${money(t.total)}</strong>${r.returned ? `<small>برگشت ${money(r.returned)}</small>` : ''}`,
                    draft
                        ? `<span class="recnum">${icon('PackageCheck', 16)}${fa(r.links.length)} رسید</span>`
                        : r.credit
                          ? money(r.credit)
                          : money(t.open),
                    status(r),
                    go('view:' + r.id, draft ? 'بررسی' : 'جزئیات'),
                ];
            };
        }
        resultIds = list.map((r) => r.id);
        $('#rows').innerHTML = list.length
            ? table(
                  heads,
                  list.map((r) => cells(heads, line(r))).join(''),
                  list.length,
                  'responsive',
              )
            : emptyState(section === 'purchases');
    }
    function emptyState(buying) {
        const empty = (iconName, title, detail, action = '') =>
            `<div class="empty" role="status">${icon(iconName, 28)}<h3>${title}</h3>${detail ? `<p>${detail}</p>` : ''}${action}</div>`;
        if (filters.q || filters.vendor !== '' || filters.only)
            return empty(
                'Search',
                'موردی پیدا نشد',
                '',
                btn('clear', 'پاک کردن فیلترها'),
            );
        if (
            canWrite &&
            (section === 'receipts' || (buying && tab === 'queue'))
        ) {
            if (!db.active.length) {
                const link = root.dataset.supplierUrl;
                return empty(
                    'Building2',
                    'هنوز تأمین‌کننده‌ای برای خرید ندارید',
                    'برای شروع، در بخش اشخاص یک طرف‌حساب با نقش تأمین‌کننده تعریف کنید.',
                    link
                        ? `<a class="btn primary" href="${esc(link)}">${icon('Plus')}تعریف تأمین‌کننده</a>`
                        : '',
                );
            }
            if (!db.receipts.length) {
                const link = root.dataset.receiptUrl;
                return empty(
                    'PackageCheck',
                    'هنوز رسید خریدی ثبت نشده است',
                    'می‌توانید فاکتور را پیش‌نویس کنید. برای تأیید مالی به رسید قطعی انبار نیاز دارید.',
                    link
                        ? `<a class="btn" href="${esc(link)}">${icon('Plus')}ثبت رسید خرید در انبار</a>`
                        : '',
                );
            }
            if (
                buying &&
                db.receipts.some(
                    (r) => !linked(r.id) && db.active.includes(r.vendor),
                )
            )
                return empty(
                    'ClipboardList',
                    'رسید آمادهٔ ثبت فاکتور دارید',
                    'با انتخاب رسید، اطلاعات کالاها از انبار خوانده می‌شود.',
                    btn('section:receipts', 'مشاهدهٔ رسیدها', 'PackageCheck'),
                );
        }
        return buying && tab === 'queue'
            ? empty('CircleCheck', 'فاکتوری در انتظار بررسی نیست.', '')
            : empty('Search', 'در این بخش رکوردی وجود ندارد.', '');
    }

    function statement(v) {
        const href = db.balances[v]?.url;
        if (href) window.open(href, '_blank', 'noopener');
        else toast('برای این تأمین‌کننده گردش قطعی موجود نیست.');
    }
    function receiptInfo(id) {
        const rec = db.receiptIndex.get(id);
        const h = ['کالا', 'تعداد', 'بهای واحد', 'مبلغ'];
        modal(
            'رسید ' + code('WH', id),
            `<div class="summaryline">${esc(rec.name) || vendor(rec.vendor)} <span>${date(rec.date)}</span></div><p>${esc(rec.warehouse || 'رسید خرید')} · مبالغ به تومان</p>` +
                table(
                    h,
                    rec.lines
                        .map((l) =>
                            cells(h, [
                                esc(l.name || B.goods[l.sku] || l.sku),
                                fa(l.qty),
                                money(l.price),
                                money(l.qty * l.price),
                            ]),
                        )
                        .join(''),
                    null,
                    'responsive',
                ) +
                `<div class="summaryline">جمع کالاها<strong>${money(price(rec.lines))} تومان</strong></div>`,
            btn('close', 'بازگشت'),
        );
    }
    const safeMoney = (n) =>
        Number.isSafeInteger(n) && n > 0 ? fmt.format(n) : n === 0 ? '۰' : '';
    function field(label, key, v, type = 'text', extra = '') {
        const numeric = type === 'money' || type === 'qty';
        return `<label class="field"><span>${label}</span><input data-field="${key}" type="text" ${numeric ? 'inputmode="numeric"' : ''} data-type="${type}" value="${numeric ? safeMoney(v) : type === 'date' || type === 'ref' ? fa(v) : esc(v)}" ${type === 'text' ? '' : 'dir="ltr"'} ${extra}></label>`;
    }
    const dfield = (label, key, v) =>
        field(
            label,
            key,
            v,
            'date',
            'placeholder="سال/ماه/روز" maxlength="10"',
        );
    const mfield = (label, key, v) =>
        field(label, key, v, 'money', 'maxlength="19"');
    function block(title, i, content, action = '', extra = '') {
        return `<section class="panel ${extra}"><div class="bar"><h2>${icon(i, 19)}${title}</h2>${action}</div>${content}</section>`;
    }
    function cardSummary() {
        const r = current,
            t = totals(r),
            amount = sum(payments, (p) => p.amount),
            diff = t.open - amount - (r.credit || 0);
        return `<div class="sumlines">
        <div><span>جمع کالاها</span>${money(t.subtotal)}</div>
        <div><span>تخفیف</span>${money(-r.discount)}</div>
        <div><span>کرایه حمل</span>${money(r.freight)}</div><div><span>مالیات</span>${money(r.tax)}</div>
        <div class="subtotal"><b>مبلغ فاکتور</b><strong>${money(t.total)}</strong></div>
        ${r.returned ? `<div><span>برگشت از خرید</span>${money(-r.returned)}</div><div><span>خالص خرید</span>${money(t.total - r.returned)}</div>` : ''}
        ${r.posted ? `<div><span>پرداخت ثبت‌شده</span>${money(t.paid)}</div>` : ''}
        ${payments.length ? `<div><span>پرداخت جدید</span>${money(amount)}</div>` : ''}
        <div class="remain ${diff < 0 ? 'minus' : ''}"><span>${r.credit ? 'طلب از تأمین‌کننده' : diff < 0 ? 'مازاد پرداخت' : 'مانده فاکتور'}</span><strong>${money(Math.abs(diff))} <small>تومان</small></strong></div>
    </div>`;
    }
    function matchInfo() {
        const r = current,
            m = B.match(db, r);
        if (!r.lines.length)
            return `<div class="notice blue">${icon('Info')}ابتدا رسید انتخاب کنید یا اقلام فاکتور را وارد کنید.</div>`;
        const suggested =
            !m.complete && !m.over
                ? db.receipts.find(
                      (rec) =>
                          !r.links.includes(rec.id) &&
                          rec.vendor === r.vendor &&
                          (!linked(rec.id) || linked(rec.id).id === r.id) &&
                          B.match(db, { ...r, links: [...r.links, rec.id] })
                              .complete,
                  )
                : null;
        let msg = m.over
            ? 'تعداد دریافتی یا نوع کالا با فاکتور مغایرت دارد.'
            : !m.complete
              ? `${fa(m.ordered - m.got)} ردیف هنوز تطبیق نشده است. رسیدهای مرتبط را بررسی کنید.`
              : m.priceDiff
                ? 'قیمت فاکتور با رسید فرق دارد. دلیل اختلاف را در توضیحات ثبت کنید.'
                : 'تعداد و بهای واحد اقلام با رسیدهای انتخابی تطبیق دارند.';
        if (m.extra.length)
            msg +=
                ' کالای اضافه در رسید‌ ' +
                m.extra
                    .map((x) => esc(x.name || B.goods[x.sku] || x.sku))
                    .join('، ');
        return `<div class="notice ${!m.complete || m.priceDiff ? 'amber' : 'green'}">${icon(m.complete && !m.priceDiff ? 'CircleCheck' : 'CircleAlert')}<span>${msg}</span></div>${suggested ? `<div class="suggest"><span>${icon('PackageCheck', 17)}رسید مطابق کسری پیدا شد</span>${btn('connect:' + suggested.id, 'اتصال ' + code('WH', suggested.id), 'Plus', 'link')}</div>` : ''}`;
    }
    function compare() {
        const m = B.match(db, current);
        const h = ['کالا', 'فاکتور', 'تحویل', 'اختلاف مبلغ'];
        return table(
            h,
            m.details
                .map((l) =>
                    cells(h, [
                        esc(l.name || B.goods[l.sku] || l.sku),
                        fa(l.qty),
                        fa(l.got),
                        l.diff ? money(l.diff) : '—',
                    ]),
                )
                .join(''),
            null,
            'responsive compact',
        );
    }
    function itemRows() {
        const r = current;
        const h = ['کالا', 'تعداد', 'بهای واحد', 'مبلغ کل', ''];
        const html = r.lines
            .map((l, i) =>
                cells(h, [
                    btn(
                        'sku:' + i,
                        esc(l.name || B.goods[l.sku] || l.sku),
                        'Search',
                        'link sku-select',
                    ) + `<small>${fa(l.sku)}</small>`,
                    field(
                        'تعداد',
                        `lines.${i}.qty`,
                        l.qty,
                        'qty',
                        'maxlength="9"',
                    ),
                    mfield('بهای واحد', `lines.${i}.price`, l.price),
                    `<span data-subtotal="${i}">${money(l.qty * l.price)}</span>`,
                    square(
                        'remove:' + i,
                        'حذف ردیف ' + fa(i + 1),
                        'Trash2',
                        'quiet danger',
                    ),
                ]),
            )
            .join('');
        return html
            ? table(h, html, null, 'editable responsive')
            : '<p class="empty">برای ورود اقلام از «انتخاب رسید» یا «افزودن ردیف» استفاده کنید.</p>';
    }
    function editView() {
        const r = current,
            fresh = !byId(r.id);
        const info = `<div class="grid fields">
        <label class="field"><span>تأمین‌کننده</span><select id="editVendor" ${fresh && !r.links.length ? '' : 'disabled'}><option value="">انتخاب تأمین‌کننده</option>${options(Object.fromEntries(Object.entries(B.vendors).filter(([id]) => db.active.includes(+id) || +id === r.vendor)), r.vendor)}</select></label>
        ${field('شماره فاکتور فروشنده', 'ref', r.ref, 'text', 'maxlength="64" placeholder="شماره روی فاکتور"')}
        ${dfield('تاریخ فاکتور', 'date', r.date)}${dfield('سررسید پرداخت', 'due', r.due)}
    </div>`;
        const receipts = `<div class="pad">
        <div class="chips">${r.links.map((id) => `<div class="chip">${btn('receipt:' + id, code('WH', id), 'PackageCheck', 'quiet')}${square('detach:' + id, 'برداشتن رسید ' + fa(id), 'X', 'quiet')}</div>`).join('') || '<span class="muted">هنوز رسیدی انتخاب نشده است.</span>'}</div>
        <div id="matching">${matchInfo()}</div>
        <div id="compare">${r.lines.length ? compare() : ''}</div>
    </div>`;
        const more = `<div class="grid costs">${mfield('تخفیف کل', 'discount', r.discount)}${mfield('کرایه حمل', 'freight', r.freight)}${mfield('مالیات قابل اعتبار', 'tax', r.tax)}</div>
        <div class="pad extras"><label class="field"><span>توضیحات و دلیل اختلاف</span><textarea rows="2" data-field="note" maxlength="500" placeholder="شرح توافق با تأمین‌کننده…">${esc(r.note)}</textarea></label>
        <div class="tools">${btn('attach', 'پیوست تصویر', 'Paperclip')}${r.proof ? btn('proof', 'دریافت پیوست ذخیره‌شده', 'Paperclip', 'link') : ''}${attachment ? btn('image', 'نمایش تصویر', 'Eye', 'link') + square('unfile', 'حذف تصویر', 'X', 'quiet') : ''}</div>
        <input hidden type="file" id="file" accept="image/png,image/jpeg,image/webp"><small>تصویر خصوصی تا ۵ مگابایت · PNG، JPEG یا WebP</small></div>`;
        return (
            block('مشخصات فاکتور', 'FileText', info, status(r)) +
            block(
                'تطبیق با رسیدهای انبار',
                'PackageCheck',
                receipts,
                btn('choose', 'انتخاب رسید', 'Plus', 'secondary'),
            ) +
            block(
                'اقلام فاکتور',
                'ClipboardList',
                itemRows(),
                btn('addline', 'افزودن ردیف', 'Plus', 'link'),
            ) +
            block('تعدیلات و پیوست', 'Paperclip', more)
        );
    }
    function picker() {
        const r = current;
        if (!r.vendor) return warn('ابتدا تأمین‌کننده را انتخاب کنید.');
        const eligible = db.receipts
            .filter(
                (x) =>
                    x.vendor === r.vendor &&
                    (!linked(x.id) || linked(x.id).id === r.id),
            )
            .sort((a, b) => b.id - a.id);
        const items = eligible
            .map(
                (
                    x,
                ) => `<label class="choice"><input type="checkbox" name="picked" value="${x.id}" ${r.links.includes(x.id) ? 'checked' : ''}>
      <span><b>${code('WH', x.id)}</b> · ${date(x.date)} · ${esc(x.warehouse)}<small>${x.lines.map((l) => esc(l.name || B.goods[l.sku] || l.sku) + ' × ' + fa(l.qty)).join('، ')}</small></span><strong>${money(price(x.lines))}</strong></label>`,
            )
            .join('');
        modal(
            'انتخاب رسید انبار',
            `<p>${vendor(r.vendor)} · مبالغ به تومان</p><div class="choices">${items || '<p class="notice amber">برای این تأمین‌کننده رسید آزادی وجود ندارد.</p>'}</div>
     ${r.lines.length ? '<label class="tick"><input id="import" type="checkbox">جایگزینی اقلام فاکتور با اقلام رسیدهای انتخابی</label>' : '<p>اقلام رسیدها به فاکتور اضافه می‌شوند.</p>'}<p id="pickedSummary" class="hint" role="status"></p>`,
            btn('close', 'انصراف') +
                btn('use', 'اعمال رسیدها', 'Check', 'primary'),
        );
        pickedSummary();
    }
    const picked = () =>
        Array.from(
            dlg.querySelectorAll('[name=picked]:checked'),
            (x) => +x.value,
        );
    function pickedSummary() {
        const links = picked();
        $('#pickedSummary').innerHTML =
            `${fa(links.length)} رسید انتخاب شده · جمع کالاها ${money(sum(links, (id) => price(db.receiptIndex.get(id).lines)))} تومان`;
    }
    function paymentView() {
        const rows = payments
            .map((p, i) => {
                const k = 'payments.' + i + '.';
                return `<div class="payment"><div class="bar"><b>${icon(p.method === 'cheque' ? 'ReceiptText' : p.method === 'cash' ? 'Banknote' : 'Landmark')}${B.methods[p.method]}</b>${square('unpay:' + i, 'حذف پرداخت ' + fa(i + 1), 'Trash2', 'quiet danger')}</div>
        <div class="grid fields">${mfield('مبلغ پرداخت', k + 'amount', p.amount)}
        ${
            p.method !== 'cash'
                ? `<label class="field"><span>بانک مبدأ</span><select data-field="${k}bank"><option value=''>انتخاب حساب</option>${options(B.banks, p.bank)}</select></label>
         ${field(p.method === 'cheque' ? 'شناسه صیادی' : 'شماره پیگیری', k + 'ref', p.ref, 'ref', 'inputmode="numeric" maxlength="24"')}`
                : ''
        }
        ${
            p.method === 'cheque'
                ? [
                      field('صادرکننده', k + 'issuer', p.issuer),
                      field('بانک', k + 'bankName', p.bankName),
                      field('شعبه', k + 'branch', p.branch),
                      field('سری چک', k + 'series', p.series),
                      field('شماره چک', k + 'serial', p.serial, 'ref'),
                      dfield('تاریخ صدور', k + 'issued', p.issued),
                      dfield('سررسید چک', k + 'due', p.due),
                      `<label class="tick"><input type="checkbox" data-field="${k}verified" ${p.verified ? 'checked' : ''}>ثبت و تأیید چک را در صیاد بررسی کردم.</label>`,
                  ].join('')
                : ''
        }</div></div>`;
            })
            .join('');
        return (
            block(
                'نحوه پرداخت',
                'Wallet',
                `<div class="pad"><div class="tools">${Object.entries(B.methods)
                    .filter(([k]) =>
                        k === 'cheque' ? access.cheques : access.treasury,
                    )
                    .map(([k, v]) => btn('payment:' + k, v, 'Plus'))
                    .join('')}</div>
       ${payments.length ? dfield('تاریخ پرداخت', 'paymentDate', current.paymentDate) : ''}
       ${rows || `<p class="notice blue">${icon('Info')}${current.posted ? 'یک یا چند روش پرداخت اضافه کنید.' : 'بدون ثبت پرداخت، کل مبلغ به حساب پرداختنی تأمین‌کننده می‌رود.'}</p>`}
       <p class="hint">مبلغ چک پس از صدور در «اسناد پرداختنی» ثبت می‌شود. در این مرحله از بانک کسر نمی‌شود.</p></div>`,
            ) +
            block(
                'اثر روی حساب تأمین‌کننده',
                'Users',
                '<div class="pad" id="effect">' + effect() + '</div>',
            )
        );
    }
    function signed(amount) {
        return (
            money(Math.abs(amount)) +
            (amount === 0
                ? ' · تسویه'
                : amount > 0
                  ? ' · بستانکار'
                  : ' · بدهکار')
        );
    }
    function effect() {
        const r = current,
            review = stage === 'review' && preview;
        if (
            !review &&
            payments.length &&
            (r.paymentDate < db.start || r.paymentDate > db.end)
        ) {
            return '<p class="hint">ماندهٔ دورهٔ پرداخت در پیش‌نمایش سند بررسی می‌شود.</p>';
        }
        const prev = review
            ? preview.before
            : (db.balances[r.vendor]?.balance ?? 0);
        const net = review
            ? preview.after
            : prev +
              (r.posted ? 0 : totals(r).total) -
              sum(payments, (p) => p.amount);
        return `<div class="summaryline">مانده ${vendor(r.vendor)} · ${esc(review ? preview.period : db.years[year])}<strong>${signed(prev)}</strong></div><div class="summaryline">مانده پس از تأیید<strong>${signed(net)}</strong></div>`;
    }
    function journals(r) {
        if (stage !== 'review') {
            const link = (id, n) =>
                `<a class="btn link" href="${journalUrl(id)}" target="_blank" rel="noopener">سند ${fa(n)} ${icon('ChevronLeft', 15)}</a>`;
            return (
                `<div class="summaryline">سند خرید ${money(totals(r).total)} تومان ${link(r.journal, r.number)}</div>` +
                r.history
                    .map(
                        (p) =>
                            `<div class="summaryline"><span>${esc(p.state || 'اعلامیه پرداخت')} · ${date(p.date)} ${p.due ? ' · سررسید ' + date(p.due) : ''} ${p.released ? ' · از تسویه خارج شد' : ''}</span>${money(p.amount)} تومان ${link(p.journal, p.number)}</div>`,
                    )
                    .join('')
            );
        }
        const h = ['کد معین', 'حساب / تفصیلی', 'بدهکار', 'بستانکار'];
        return preview.documents
            .map(({ title, lines }) => {
                return (
                    `<div class="journal"><div class="summaryline"><b>${esc(title)}</b></div>` +
                    table(
                        h,
                        lines
                            .map((l) =>
                                cells(h, [
                                    fa(l.code),
                                    esc(l.name) +
                                        (l.party_id
                                            ? ' · ' + vendor(r.vendor)
                                            : l.detail_id
                                              ? ' · ' +
                                                esc(B.banks[l.detail_id])
                                              : ''),
                                    l.debit ? money(l.debit) : '—',
                                    l.credit ? money(l.credit) : '—',
                                ]),
                            )
                            .join(''),
                        null,
                        'responsive compact',
                    ) +
                    `<div class="balanced">${icon('CircleCheck', 16)}سند تراز است · جمع هر طرف ${money(sum(lines, (l) => l.debit))} تومان</div></div>`
                );
            })
            .join('');
    }

    function detailView() {
        const r = current;
        const h = ['کالا', 'تعداد', 'بهای واحد', 'مبلغ'];
        return (
            block(
                'مشخصات خرید',
                'FileCheck2',
                `<div class="pad"><div class="tools">${identity(r.vendor, 'شماره فاکتور فروشنده ' + fa(r.ref), r.supplierName)}${btn('statement:' + r.vendor, 'گردش حساب', 'BookOpen', 'link')}</div>
       <div class="summaryline"><span>تاریخ ${date(r.date)}</span><span>سررسید ${date(r.due)}</span></div>
       <div class="chips">${r.links.map((id) => btn('receipt:' + id, code('WH', id), 'PackageCheck')).join('')}</div>
       ${r.note ? `<p class="notice blue">${esc(r.note)}</p>` : ''}${r.proof ? btn('proof', 'دریافت پیوست ذخیره‌شده', 'Paperclip', 'link') : ''}${attachment ? btn('image', 'مشاهده پیوست', 'Paperclip', 'link') : ''}</div>` +
                    table(
                        h,
                        r.lines
                            .map((l) =>
                                cells(h, [
                                    esc(l.name || B.goods[l.sku] || l.sku),
                                    fa(l.qty),
                                    money(l.price),
                                    money(l.qty * l.price),
                                ]),
                            )
                            .join(''),
                        null,
                        'responsive',
                    ),
                status(r),
            ) +
            (r.posted
                ? block(
                      'اسناد خرید و پرداخت',
                      'BookOpen',
                      `<div class="pad">${journals(r)}</div>`,
                      '',
                      'screen',
                  )
                : '') +
            block(
                'تاریخچه',
                'History',
                `<div class="pad">${history(r)}</div>`,
                '',
                'screen',
            ) +
            ''
        );
    }
    function history(r) {
        return (
            r.events
                .map(
                    (e) =>
                        `<div class="summaryline"><span>${esc(e.title)}</span><small>${esc(e.by)} · ${date(e.date)}</small></div>`,
                )
                .join('') || 'هنوز ذخیره نشده است.'
        );
    }
    function workspace(next = stage, stay = false) {
        stage = next;
        const r = current,
            view = stage === 'view',
            review = stage === 'review',
            edit = stage === 'edit';
        const title = view
            ? 'جزئیات فاکتور خرید'
            : r.posted
              ? 'پرداخت به تأمین‌کننده'
              : byId(r.id)
                ? 'بررسی فاکتور خرید'
                : 'ثبت فاکتور خرید';
        const stepper = ['edit', 'pay', 'review'],
            step = stepper.indexOf(stage);
        const steps =
            r.posted || view
                ? ''
                : `<div class="steps">${['تطبیق رسید', 'پرداخت', 'پیش‌نمایش سند'].map((l, i) => `<span ${i === step ? 'aria-current="step"' : ''} class="${i <= step ? 'on' : ''}"><b>${i < step ? icon('Check', 14) : fa(i + 1)}</b>${l}</span>`).join('')}</div>`;
        let content, actions;
        if (edit) {
            content = editView();
            actions =
                (access.post
                    ? btn(
                          'next',
                          'ادامه به پرداخت' + icon('ArrowLeft'),
                          '',
                          'primary',
                      )
                    : '') +
                btn('save', 'ذخیره پیش‌نویس', 'FileText') +
                (r.id
                    ? btn('cancel', 'لغو پیش‌نویس', 'Trash2', 'quiet danger')
                    : '');
        } else if (view) {
            content = detailView();
            actions =
                (r.posted &&
                totals(r).open > 0 &&
                (access.treasury || access.cheques)
                    ? btn('pay', 'ثبت پرداخت', 'Wallet', 'primary')
                    : '') +
                (r.posted
                    ? `<a class="btn" href="${root.dataset.returns}?year=${year}&purchase=${r.id}">${icon('History')}برگشت از خرید</a>`
                    : '') +
                btn('print', 'چاپ فاکتور', 'Printer');
        } else if (review) {
            const copy = { ...r, payments: [...r.payments, ...payments] };
            content =
                block(
                    'پیش‌نمایش سند',
                    'BookOpen',
                    `<div class="pad"><div class="notice blue">${icon('Info')}با تأیید، سندهای زیر قطعی می‌شوند. موجودی انبار تغییری نمی‌کند.</div>${journals(copy, r.posted ? r.payments.length + 1 : 0)}</div>`,
                ) +
                block(
                    'اثر روی حساب تأمین‌کننده',
                    'Users',
                    '<div class="pad">' + effect() + '</div>',
                );
            actions =
                btn(
                    'post',
                    r.posted ? 'تأیید پرداخت' : 'تأیید و صدور سند',
                    'Check',
                    'primary',
                ) + btn('prev', 'اصلاح پرداخت', 'ArrowRight');
        } else {
            content = paymentView();
            actions =
                btn('preview', 'پیش‌نمایش سند', 'Eye', 'primary') +
                btn(
                    'prev',
                    r.posted ? 'انصراف از پرداخت' : 'بازگشت به تطبیق',
                    'ArrowRight',
                );
        }
        main.innerHTML = `<div class="heading inside"><div class="title">${square('back', 'بازگشت به فهرست', 'ArrowRight')}<div><h1>${title} <small>${r.id ? code('PI', r.id) : ''}</small></h1><p>${vendor(r.vendor)} · مبالغ به تومان</p></div></div><div class="tools">${!view && r.events.length ? btn('history', 'تاریخچه', 'History') : ''}${btn('back', 'فهرست خریدها', 'ClipboardList')}</div></div>
     ${steps}<div class="pi-workspace"><div class="stack">${content}</div><aside class="calc panel"><div class="bar"><h2>${icon('ReceiptText')}خلاصه فاکتور</h2><small>تومان</small></div><div id="summary">${cardSummary()}</div>
      <div id="error" tabindex="-1" hidden role="alert"></div><div class="actions">${actions}</div></aside></div>`;
        if (!stay) {
            scrollToTop(0);
            main.focus({ preventScroll: true });
        }
    }

    function openRow(r) {
        current = structuredClone(r);
        discardPicture();
        current.paymentDate = B.today;
        token = crypto.randomUUID();
        preview = null;
        payments = [];
        dirty = false;
        savedScroll = scrollBox.scrollTop;
        workspace(r.posted || !canWrite ? 'view' : 'edit');
    }
    function newRow(rec = null) {
        const r = B.empty(rec?.vendor ?? '', B.today);
        if (rec) {
            r.links = [rec.id];
            importReceipts(r, r.links);
        }
        openRow(r);
    }
    function warn(msg) {
        const el = $('#error');
        if (!el) return toast(msg);
        el.hidden = false;
        el.innerHTML = icon('CircleAlert') + `<span>${esc(msg)}</span>`;
        el.focus();
        el.scrollIntoView({ block: 'nearest' });
    }
    function rerender(action) {
        dirty = true;
        workspace(stage, true);
        if (action)
            main.querySelector('[data-action="' + action + '"]')?.focus({
                preventScroll: true,
            });
    }
    function changeTab(k) {
        section = 'purchases';
        tab = k === 'late' ? 'due' : k;
        filters = newFilter();
        if (tab === 'due') filters.order = 'due';
        filters.only = k === 'late';
        home();
        main.querySelector('[data-action="tab:' + tab + '"].tab')?.focus({
            preventScroll: true,
        });
    }
    function discard() {
        discardPicture();
        dirty = false;
    }
    function leave(action) {
        if (!dirty) return act(action);
        modal(
            'خروج بدون ذخیره؟',
            'تغییرات ذخیره‌نشده این فرم از بین می‌رود.',
            btn('close', 'ادامه ویرایش') +
                btn('discard:' + action, 'خروج بدون ذخیره', '', 'danger'),
        );
    }
    function act(raw) {
        const [a, k] = raw.split(':'),
            id = Number(k),
            r = current;
        if (busy) return;
        switch (a) {
            case 'close':
                close();
                break;
            case 'back':
                leave('home');
                break;
            case 'discard':
                close();
                discard();
                act(raw.slice(8));
                break;
            case 'home':
                home(true);
                break;
            case 'section':
                leave('go:' + k);
                break;
            case 'go':
                section = k;
                tab = 'queue';
                filters = newFilter();
                home();
                break;
            case 'tab':
                changeTab(k);
                break;
            case 'unlinked':
                filters = { ...newFilter(), only: true };
                section = 'receipts';
                home();
                break;
            case 'clear':
                filters = newFilter();
                home();
                $('#query').focus();
                break;
            case 'new':
                newRow();
                break;
            case 'from':
                newRow(db.receiptIndex.get(id));
                break;
            case 'view':
                openRow(byId(id));
                break;
            case 'journal':
                modal(
                    'سند فاکتور ' + code('PI', id),
                    journals(byId(id)),
                    btn('close', 'بازگشت') +
                        btn(
                            'go-invoice:' + id,
                            'مشاهده فاکتور',
                            'FileText',
                            'primary',
                        ),
                    'wide',
                );
                break;
            case 'go-invoice':
                close();
                openRow(byId(id));
                break;
            case 'statement':
                statement(id);
                break;
            case 'receipt':
                receiptInfo(id);
                break;
            case 'history':
                modal('تاریخچه فاکتور', history(r));
                break;
            case 'attach':
                $('#file').click();
                break;
            case 'proof':
                window.open(url + '/' + r.id + '/proof', '_blank', 'noopener');
                break;
            case 'image':
                modal(
                    'تصویر فاکتور',
                    `<img class="proof" src="${attachment}" alt="تصویر پیوست فاکتور">`,
                );
                break;
            case 'unfile':
                discardPicture();
                rerender('attach');
                break;
            case 'choose':
                picker();
                break;
            case 'use': {
                const links = picked();
                if ($('#import')?.checked && !links.length) {
                    $('#pickedSummary').textContent =
                        'برای جایگزینی اقلام، یک رسید انتخاب کنید.';
                    return;
                }
                if ($('#import')?.checked || !r.lines.length)
                    importReceipts(r, links);
                r.links = links;
                close();
                rerender('choose');
                break;
            }
            case 'connect':
                r.links.push(id);
                rerender('choose');
                toast('رسید به فاکتور متصل شد.');
                break;
            case 'detach':
                r.links = r.links.filter((x) => x !== id);
                rerender('choose');
                break;
            case 'addline':
            case 'sku':
                modal(
                    a === 'sku' ? 'تغییر کالا' : 'افزودن کالا',
                    `<label class="field">نام یا کد کالا<input type="search" id="sku-query" data-index="${a === 'sku' ? id : -1}" autocomplete="off"></label><div id="sku-items" class="choices"></div>`,
                    btn('close', 'انصراف'),
                );
                findSku('');
                $('#sku-query').focus();
                break;
            case 'pick-sku': {
                const index = Number($('#sku-query').dataset.index);
                const sku = Object.keys(B.goods)[id];
                if (
                    !sku ||
                    r.lines.some((l, i) => i !== index && l.sku === sku)
                )
                    return toast('کالا قبلاً اضافه شده است.');
                const n = index < 0 ? r.lines.length : index;
                r.lines[n] = { sku, qty: 1, price: 0 };
                close();
                rerender();
                main.querySelector(`[data-field="lines.${n}.qty"]`).select();
                break;
            }

            case 'remove':
                r.lines.splice(id, 1);
                rerender('addline');
                break;
            case 'save':
                if (payments.length)
                    return modal(
                        'ذخیره پیش‌نویس خرید؟',
                        'فقط اطلاعات خرید ذخیره می‌شود. پرداخت‌های تأییدنشده کنار گذاشته می‌شوند.',
                        btn('close', 'ادامه ویرایش') +
                            btn('saveonly', 'فقط ذخیره خرید', '', 'primary'),
                    );
                return act('saveonly');
            case 'saveonly':
                if (dlg.open) close();
                return submit('draft');
            case 'cancel':
                return modal(
                    'لغو پیش‌نویس خرید؟',
                    'رسیدها برای فاکتورهای دیگر آزاد می‌شوند. این عملیات برگشت‌پذیر نیست.',
                    btn('close', 'انصراف') +
                        btn('cancel-draft', 'لغو پیش‌نویس', '', 'danger'),
                );
            case 'cancel-draft':
                close();
                return submit('cancel');
            case 'next':
                if (!B.match(db, r).complete)
                    return warn(
                        'تحویل هر کالا باید با تعداد فاکتور برابر باشد.',
                    );
                if (!r.ref.trim())
                    return warn('شماره فاکتور فروشنده را وارد کنید.');
                if (B.match(db, r).priceDiff && !r.note.trim())
                    return warn('دلیل اختلاف بهای واحد را بنویسید.');
                workspace('pay');
                break;
            case 'pay':
                payments = [];
                workspace('pay');
                break;
            case 'payment':
                payments.push({
                    method: k,
                    amount: Math.max(
                        0,
                        totals(r).open - sum(payments, (p) => p.amount),
                    ),
                    bank: null,
                    ref: '',
                    due: r.due,
                    issued: r.paymentDate,
                });
                rerender();
                main.querySelector(
                    `[data-field="payments.${payments.length - 1}.amount"]`,
                ).select();
                break;
            case 'unpay':
                payments.splice(id, 1);
                rerender('payment:bank');
                break;
            case 'prev':
                if (stage === 'review') workspace('pay');
                else if (r.posted) leave('cancelpay');
                else workspace('edit');
                break;
            case 'cancelpay':
                payments = [];
                workspace('view');
                break;
            case 'preview':
                if (r.posted && !payments.length)
                    throw Error('حداقل یک پرداخت اضافه کنید.');
                return submit('preview');
            case 'post':
                if (stage === 'review') return submit('post');
                break;
            case 'print':
                if (!r && !resultIds.length)
                    return toast('فاکتوری برای چاپ وجود ندارد.');
                window.open(
                    r
                        ? url + '/' + r.id + '/print'
                        : url +
                              '/print?year=' +
                              year +
                              '&ids=' +
                              resultIds.join(','),
                    '_blank',
                    'noopener',
                );
                break;
        }
    }
    function discardPicture() {
        proof = null;
        if (attachment) URL.revokeObjectURL(attachment);
        attachment = null;
    }
    root.addEventListener('click', (e) => {
        const button = e.target.closest('button[data-action]');
        if (!button) return;
        const a = button.dataset.action;
        if (!current && main.contains(button)) opener = a;
        try {
            act(a);
        } catch (err) {
            warn(err.message);
        }
    });
    root.addEventListener('input', (e) => {
        const input = e.target,
            key = input.dataset.field;
        if (input.id === 'query') {
            filters.q = input.value;
            rows();
            return;
        }
        if (input.id === 'sku-query') return findSku(input.value);
        if (!key) return;
        const [group, index, name] = key.split('.'),
            target = index
                ? (group === 'payments' ? payments : current.lines)[index]
                : current;
        let v = input.type === 'checkbox' ? input.checked : input.value;
        if (['money', 'qty'].includes(input.dataset.type)) {
            const plain = B.digits(v).replace(/[٬,\s]/g, '');
            const pos = input.selectionStart;
            const before = B.digits(v.slice(0, pos)).replace(/\D/g, '').length;
            v = /^\d*$/.test(plain) ? Number(plain) : NaN;
            if (Number.isSafeInteger(v) && plain) {
                input.value = fmt.format(v);
                let stop = 0,
                    count = 0;
                while (stop < input.value.length && count < before)
                    if (/[۰-۹0-9]/.test(input.value[stop++])) count++;
                input.setSelectionRange(stop, stop);
            }
        } else if (
            input.dataset.type === 'date' ||
            input.dataset.type === 'ref'
        )
            v = B.digits(v).trim();
        target[name || group] = v;
        dirty = true;
        $('#error').hidden = true;
        if (group === 'lines') {
            const l = current.lines[index];
            $(`[data-subtotal="${index}"]`).innerHTML = money(l.qty * l.price);
            if (name === 'sku') input.nextElementSibling.innerHTML = fa(v);
            $('.stack>.panel:first-child .bar .pill').outerHTML =
                status(current);
            $('#matching').innerHTML = matchInfo();
            $('#compare').innerHTML = compare();
        }
        $('#summary').innerHTML = cardSummary();
        if ($('#effect')) $('#effect').innerHTML = effect();
    });
    root.addEventListener('change', (e) => {
        const input = e.target;
        if (input.id === 'purchase-section')
            return act('section:' + input.value);
        if (input.id === 'year') {
            location.assign(url + '?year=' + Number(input.value));
            return;
        }
        if (input.name === 'picked') {
            pickedSummary();
            return;
        }
        if (input.id === 'editVendor') {
            current.vendor = +input.value;
            rerender();
            return;
        }
        if (input.id === 'file' && input.files.length) {
            const f = input.files[0];
            input.value = '';
            if (
                !['image/png', 'image/jpeg', 'image/webp'].includes(f.type) ||
                f.size > 5 * 1024 * 1024
            )
                return warn(
                    'تصویر PNG، JPEG یا WebP تا ۵ مگابایت انتخاب کنید.',
                );
            discardPicture();
            proof = f;
            attachment = URL.createObjectURL(f);
            rerender('image');
            return;
        }
        if (['vendor', 'order', 'only'].includes(input.id)) {
            filters[input.id] =
                input.id === 'only' ? input.checked : input.value;
            rows();
        }
    });
    dlg.addEventListener('cancel', (e) => {
        e.preventDefault();
        close();
    });
    root.addEventListener('keydown', (e) => {
        if (busy || e.defaultPrevented || dlg.open || e.isComposing) return;
        if (e.key === 'Escape' && current) {
            e.preventDefault();
            leave('home');
        }
        if (
            e.key === '/' &&
            !current &&
            !['INPUT', 'SELECT'].includes(e.target.tagName)
        ) {
            e.preventDefault();
            $('#query').focus();
        }
    });
    function findSku(search) {
        const q = B.norm(search),
            selected = Number($('#sku-query').dataset.index);
        const used = new Set(
            current.lines.filter((l, i) => i !== selected).map((l) => l.sku),
        );
        $('#sku-items').innerHTML =
            Object.entries(B.goods)
                .map(([sku, name], i) => ({ sku, name, i }))
                .filter(
                    (l) =>
                        !used.has(l.sku) &&
                        B.norm(l.name + ' ' + l.sku).includes(q),
                )
                .slice(0, 60)
                .map((l) =>
                    btn(
                        'pick-sku:' + l.i,
                        esc(l.name) + ' · ' + fa(l.sku),
                        'Plus',
                        'quiet',
                    ),
                )
                .join('') ||
            '<p class="hint">کالای دیگری با این مشخصات پیدا نشد.</p>';
    }
    function importReceipts(row, ids) {
        row.lines = B.fromReceipts(db, ids);
        const selected = db.receipts.filter((r) => ids.includes(r.id));
        for (const field of ['discount', 'freight', 'tax'])
            row[field] = sum(selected, (r) => r[field] || 0);
        if (!row.ref && selected.length === 1)
            row.ref = selected[0].reference || '';
    }
    async function submit(action) {
        if (busy) return;
        const r = current;
        const invoice = { id: r.id, version: r.version };
        if (!r.posted && action !== 'cancel') {
            for (const k of [
                'vendor',
                'ref',
                'date',
                'due',
                'discount',
                'tax',
                'freight',
                'note',
                'links',
            ])
                invoice[k] = r[k];
            invoice.lines = r.lines.map(({ sku, qty, price }) => ({
                sku,
                qty,
                price,
            }));
        }
        const data = {
            invoice,
            year,
            token,
            action,
            payments: action === 'draft' || action === 'cancel' ? [] : payments,
            paymentDate: r.paymentDate,
        };
        if (action === 'post') data.digest = preview.digest;
        const form = new FormData();
        form.set('payload', JSON.stringify(data));
        if (proof && action !== 'cancel') form.set('proof', proof);
        busy = true;
        main.setAttribute('aria-busy', 'true');
        const active = document.activeElement;
        main.querySelectorAll(
            'button:enabled,input:enabled,textarea:enabled,select:enabled',
        ).forEach((el) => {
            el.dataset.pending = '';
            el.disabled = true;
        });
        toast(
            action === 'preview' ? 'در حال بررسی سند…' : 'در حال ثبت اطلاعات…',
        );
        try {
            const response = await fetch(url, {
                method: 'POST',
                body: form,
                headers: {
                    'X-CSRF-TOKEN':
                        document.querySelector('[name=csrf-token]').content,
                    Accept: 'application/json',
                },
            });
            const result = await response.json().catch(() => ({}));
            if (!response.ok) {
                const error =
                    response.status === 422
                        ? Object.values(result.errors || {}).flat()[0]
                        : null;
                return warn(
                    error ||
                        {
                            419: 'نشست شما پایان یافته است. دوباره وارد شوید.',
                            403: 'مجوز این عملیات را ندارید.',
                            413: 'حجم تصویر بیش از حد مجاز است.',
                        }[response.status] ||
                        'ثبت انجام نشد. اطلاعات را بررسی و دوباره تلاش کنید.',
                );
            }
            $('#toast').hidden = true;
            if (action === 'preview' && result.digest) {
                preview = result;
                workspace('review');
            } else if (result.id) {
                dirty = false;
                location.assign(
                    url +
                        '?year=' +
                        year +
                        (action === 'post' ? '&invoice=' + result.id : '') +
                        '&done=' +
                        action,
                );
            } else warn('پاسخ معتبر دریافت نشد. دوباره تلاش کنید.');
        } catch {
            warn(
                'ارتباط با سرور برقرار نشد. وضعیت ثبت را بررسی کنید و در همین فرم دوباره تلاش کنید.',
            );
        } finally {
            busy = false;
            main.removeAttribute('aria-busy');
            main.querySelectorAll('[data-pending]').forEach((el) => {
                delete el.dataset.pending;
                el.disabled = false;
            });
            if (active?.isConnected && document.activeElement === document.body)
                active.focus();
            $('#toast').hidden = true;
        }
    }
    window.addEventListener('beforeunload', (event) => {
        if (dirty) {
            event.preventDefault();
            event.returnValue = '';
        }
    });
    const args = new URLSearchParams(location.search);
    const requested =
        byId(args.get('invoice')) ||
        db.invoices.find(
            (r) => r.journal && r.journal === Number(args.get('journal')),
        );
    if (requested?.posted) tab = 'all';
    home();
    if (requested) openRow(requested);
    const message = {
        post: 'ثبت قطعی با موفقیت انجام شد.',
        draft: 'پیش‌نویس فاکتور ذخیره شد.',
        cancel: 'پیش‌نویس لغو شد.',
    }[args.get('done')];
    if (message) toast(message);
    window.history.replaceState(null, '', url + '?year=' + year);
}

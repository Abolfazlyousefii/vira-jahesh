import * as B from './book.mjs';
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
    Menu,
    RotateCcw,
    CircleHelp,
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
    FlaskConical,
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
    Menu,
    RotateCcw,
    CircleHelp,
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
    FlaskConical,
    Building2,
    Banknote,
    FileCheck2,
    Eye,
    History,
};

const $ = (q) => document.querySelector(q),
    main = $('#main'),
    dlg = $('#modal');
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
        (k) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[k],
    );
const fa = (x) => esc(x).replace(/[0-9]/g, (d) => '۰۱۲۳۴۵۶۷۸۹'[d]);
const fmt = new Intl.NumberFormat('fa-IR');
const money = (n) =>
    Number.isSafeInteger(n) ? `<bdi dir="ltr">${fmt.format(n === 0 ? 0 : n)}</bdi>` : '—';
const date = (d) => `<bdi dir="ltr">${fa(d)}</bdi>`;
const code = (prefix, id) => `<bdi dir="ltr">${prefix}-${fa(String(id).padStart(5, '0'))}</bdi>`;
const btn = (a, t, i = '', c = '', rest = '') =>
    `<button type="button" class="btn ${c}" data-action="${a}" ${rest}>${i ? icon(i) : ''}${t}</button>`;
const square = (a, t, i, c = '') => btn(a, '', i, 'square ' + c, `aria-label="${t}" title="${t}"`);
const pill = (s, c) => `<span class="pill ${c}"><i></i>${s}</span>`;
const options = (list, v) =>
    list
        .map((t, i) => `<option value="${i}" ${String(i) === String(v) ? 'selected' : ''}>${t}</option>`)
        .join('');
const sum = B.sum,
    totals = B.totals,
    vendor = (i) => B.vendors[i],
    price = (rows) => sum(rows, (r) => r.price * r.qty);
const tabs = { queue: 'در انتظار بررسی', all: 'فاکتورهای خرید', open: 'تسویه‌نشده‌ها', due: 'سررسیدها' };
const sections = {
    purchases: ['خرید و تأمین‌کنندگان', 'ShoppingBag'],
    receipts: ['رسیدهای انبار', 'PackageCheck'],
    ledger: ['گردش تأمین‌کنندگان', 'Users'],
    entries: ['اسناد خرید', 'BookOpen'],
};
const newFilter = () => ({ q: '', vendor: '', order: 'recent', only: false });
let db = B.fixture(),
    section = 'purchases',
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
const linked = (id) => db.invoices.find((x) => x.links.includes(id));
const late = (r) => r.due < B.today && totals(r).open > 0;
const posted = () => db.invoices.filter((r) => r.posted);
const avatar = (v) => `<span class="avatar a${v % 5}">${icon('Building2', 19)}</span>`;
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
    if (focusOnClose?.isConnected) focusOnClose.focus({ preventScroll: true });
}
function nav() {
    return `<div class="brand"><svg width="37" height="37" viewBox="0 0 48 48" aria-hidden="true"><path fill="#173746" d="M5 9h10l10 24-5 11L5 9Z"/><path fill="#147d80" d="M30 9h13L27 44H16L30 9Z"/></svg><div><strong>VIRA</strong><small>مدیریت یکپارچه کسب‌وکار</small></div></div>
        <div class="nav-label">مالی و حسابداری</div>
        <nav>${Object.entries(sections)
            .map(([k, [t, i]]) =>
                btn('section:' + k, t, i, 'navitem', k === section ? 'aria-current="page"' : ''),
            )
            .join('')}</nav>
        <div class="railfoot">${btn('guide', 'راهنمای دمو', 'CircleHelp', 'quiet')}${btn('reset', 'بازنشانی دمو', 'RotateCcw', 'quiet')}<div class="sample">${icon('FlaskConical')}<div>دفتر آزمایشی ویرا<small>سال مالی ۱۴۰۵</small></div></div></div>`;
}
function frame() {
    $('#rail').innerHTML = nav();
    $('#top').innerHTML =
        `<div class="crumb">${square('menu', 'منوی مالی', 'Menu', 'mobile')}${icon('Wallet')}<span>مالی</span>${icon('ChevronLeft', 15)}<strong>${sections[section][0]}</strong></div>
        <div class="tools"><span class="today">${icon('CalendarDays', 16)}۲۹ آذر ۱۴۰۵</span>${btn('guide', 'نسخه نمایشی', 'FlaskConical', 'demo')}</div>`;
}
const members = (k) =>
    db.invoices.filter((r) =>
        k === 'queue' ? !r.posted : r.posted && (k === 'all' || totals(r).open > 0),
    );
function metrics() {
    const a = posted(),
        open = a.filter((r) => totals(r).open > 0),
        overdue = open.filter(late);
    const card = (title, val, i, c, t, caption) =>
        `<button class="metric" data-action="tab:${t}"><span class="symbol ${c}">${icon(i, 21)}</span><span class="metric-txt"><span>${title}</span><strong>${money(val)} <small>تومان</small></strong></span><span class="metric-count">${caption}${icon('ChevronLeft', 14)}</span></button>`;
    return `<div class="metrics">${card(
        'خرید قطعی سال',
        sum(a, (r) => totals(r).total),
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
function home(restore = false) {
    current = null;
    stage = '';
    dirty = false;
    payments = [];
    attachment = null;
    frame();
    const [title, i] = sections[section],
        buying = section === 'purchases';
    main.innerHTML = `<div class="heading"><div class="title"><span class="symbol green">${icon(i, 25)}</span><div><h1>${title}</h1><p>${{ purchases: 'بررسی رسیدها، ثبت خرید و پیگیری مانده فاکتورها', receipts: 'رسیدهای قطعی انبار مرکزی و فاکتور مرتبط', ledger: 'گردش خرید و پرداخت در دفتر نمونه', entries: 'سندهای قطعی به تفکیک فاکتور خرید' }[section]}</p></div></div>
      <div class="tools">${btn('print', 'چاپ فهرست', 'Printer')}${btn('new', 'ثبت فاکتور خرید', 'Plus', 'primary')}</div></div>
      ${buying ? metrics() : ''}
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
                      { recent: 'شماره نزولی', due: 'نزدیک‌ترین سررسید', amount: 'بیشترین مبلغ' },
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
      <footer class="hint">${icon('Info', 16)}اطلاعات این دمو ساختگی است و با بازخوانی صفحه به حالت اولیه برمی‌گردد.</footer>`;
    rows();
    if (restore) {
        window.scrollTo(0, savedScroll);
        if (opener) main.querySelector('[data-action="' + opener + '"]')?.focus({ preventScroll: true });
    } else {
        window.scrollTo(0, 0);
        main.focus({ preventScroll: true });
    }
}
function table(headers, body, count, cls = '') {
    return (
        `<table class="${cls}"><thead><tr>${headers.map((t) => `<th scope="col">${t}</th>`).join('')}</tr></thead><tbody>${body}</tbody></table>` +
        (count == null
            ? ''
            : `<div class="listfoot"><span role="status">${fa(count)} نتیجه</span><span>سال مالی ۱۴۰۵</span></div>`)
    );
}
function cells(labels, values) {
    return `<tr>${values.map((t, i) => `<td data-label="${labels[i]}">${t}</td>`).join('')}</tr>`;
}
function identity(v, sub = '') {
    return `<div class="identity">${avatar(v)}<div><strong>${vendor(v)}</strong>${sub ? `<small>${sub}</small>` : ''}</div></div>`;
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
        (filters.vendor === '' || +filters.vendor === v) && B.norm(vendor(v) + ' ' + search).includes(q);
    let list, heads, line;
    if (section === 'receipts') {
        list = db.receipts
            .filter(
                (r) =>
                    fits(r.vendor, `WH${String(r.id).padStart(5, '0')} ${linked(r.id)?.ref || ''}`) &&
                    (!filters.only || !linked(r.id)),
            )
            .sort((a, b) => b.id - a.id);
        heads = ['رسید انبار', 'تأمین‌کننده', 'ردیف کالا', 'مبلغ اقلام', 'فاکتور مرتبط', ''];
        line = (r) => {
            const x = linked(r.id);
            return [
                btn('receipt:' + r.id, code('WH', r.id), '', 'link') + `<small>${date(r.date)}</small>`,
                vendor(r.vendor),
                fa(r.lines.length),
                money(price(r.lines)),
                x ? code('PI', x.id) : pill('بدون فاکتور', 'amber'),
                x ? go('view:' + x.id, 'فاکتور') : go('from:' + r.id, 'ایجاد فاکتور'),
            ];
        };
    } else if (section === 'ledger') {
        list = B.vendors.map((_, i) => i).filter((i) => fits(i, ''));
        heads = ['تأمین‌کننده', 'فاکتور قطعی', 'خرید (بستانکار)', 'پرداخت (بدهکار)', 'مانده پرداختنی', ''];
        line = (v) => {
            const rr = posted().filter((r) => r.vendor === v);
            return [
                identity(v),
                fa(rr.length),
                ...['total', 'paid', 'open'].map((k) => money(sum(rr, (r) => totals(r)[k]))),
                go('statement:' + v, 'ریز گردش'),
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
                        'PI' + String(r.id).padStart(5, '0'),
                        ...r.links.map((x) => 'WH' + String(x).padStart(5, '0')),
                        r.id + 600,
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
            ? ['سند خرید', 'تأمین‌کننده', 'فاکتور خرید', 'جمع بدهکار', 'جمع بستانکار', '']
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
                    code('JV', r.id + 600) + `<small>${date(r.postDate)}</small>`,
                    vendor(r.vendor),
                    code('PI', r.id),
                    money(t.total),
                    money(t.total),
                    go('journal:' + r.id, 'نمایش سند'),
                ];
            const ratio = m.ordered ? Math.floor((100 * m.got) / m.ordered) : 0;
            return [
                identity(r.vendor, 'شماره فروشنده ' + fa(r.ref)),
                `<strong>${code('PI', r.id)}</strong><small>${date(r.date)}</small>`,
                draft
                    ? `<div class="progress ${m.complete ? '' : 'partial'}">${fa(m.got)} از ${fa(m.ordered)} عدد<span><i style="width:${ratio}%"></i></span></div>`
                    : date(r.due),
                `<strong>${money(t.total)}</strong>`,
                draft
                    ? `<span class="recnum">${icon('PackageCheck', 16)}${fa(r.links.length)} رسید</span>`
                    : money(t.open),
                status(r),
                go('view:' + r.id, draft ? 'بررسی' : 'جزئیات'),
            ];
        };
    }
    $('#rows').innerHTML = list.length
        ? table(heads, list.map((r) => cells(heads, line(r))).join(''), list.length, 'responsive')
        : `<div class="empty" role="status">${icon('Search', 28)}<h3>موردی پیدا نشد</h3>${filters.q || filters.vendor !== '' || filters.only ? btn('clear', 'پاک کردن فیلترها') : 'در این بخش رکوردی وجود ندارد.'}</div>`;
}

function statement(v) {
    const records = posted()
        .filter((r) => r.vendor === v)
        .flatMap((r) => [
            { date: r.postDate, id: r.id, text: 'خرید', amount: totals(r).total },
            ...r.payments.map((p) => ({
                date: p.date,
                id: r.id,
                text: B.methods[p.method],
                amount: -p.amount,
            })),
        ])
        .sort((a, b) => a.date.localeCompare(b.date) || a.id - b.id);
    let bal = 0;
    const h = ['تاریخ', 'شرح', 'فاکتور', 'بدهکار', 'بستانکار', 'مانده'];
    const html = records
        .map((x) => {
            bal += x.amount;
            return cells(h, [
                date(x.date),
                x.text,
                code('PI', x.id),
                x.amount < 0 ? money(-x.amount) : '—',
                x.amount > 0 ? money(x.amount) : '—',
                money(bal),
            ]);
        })
        .join('');
    modal(
        'گردش حساب ' + vendor(v),
        `<div class="summaryline"><span>مانده پرداختنی</span><strong>${money(bal)} تومان</strong></div>` +
            (html ? table(h, html, null, 'responsive') : 'هنوز خرید قطعی ثبت نشده است.') +
            '<p class="hint">مانده فقط از خریدها و پرداخت‌های قطعی دفتر نمونه محاسبه شده است.</p>',
        btn('close', 'بازگشت'),
        'wide',
    );
}
function receiptInfo(id) {
    const rec = db.receipts.find((x) => x.id === id);
    const h = ['کالا', 'تعداد', 'بهای واحد', 'مبلغ'];
    modal(
        'رسید ' + code('WH', id),
        `<div class="summaryline">${vendor(rec.vendor)} <span>${date(rec.date)}</span></div><p>انبار مرکزی · مبالغ به تومان</p>` +
            table(
                h,
                rec.lines
                    .map((l) =>
                        cells(h, [B.goods[l.sku], fa(l.qty), money(l.price), money(l.qty * l.price)]),
                    )
                    .join(''),
                null,
                'responsive',
            ) +
            `<div class="summaryline">جمع کالاها<strong>${money(price(rec.lines))} تومان</strong></div>`,
        btn('close', 'بازگشت'),
    );
}
const safeMoney = (n) => (Number.isSafeInteger(n) && n > 0 ? fmt.format(n) : n === 0 ? '۰' : '');
function field(label, key, v, type = 'text', extra = '') {
    const numeric = type === 'money' || type === 'qty';
    return `<label class="field"><span>${label}</span><input data-field="${key}" type="text" ${numeric ? 'inputmode="numeric"' : ''} data-type="${type}" value="${numeric ? safeMoney(v) : type === 'date' || type === 'ref' ? fa(v) : esc(v)}" ${type === 'text' ? '' : 'dir="ltr"'} ${extra}></label>`;
}
const dfield = (label, key, v) => field(label, key, v, 'date', 'placeholder="۱۴۰۵/۰۹/۲۹" maxlength="10"');
const mfield = (label, key, v) => field(label, key, v, 'money', 'maxlength="19"');
function block(title, i, content, action = '', extra = '') {
    return `<section class="panel ${extra}"><div class="bar"><h2>${icon(i, 19)}${title}</h2>${action}</div>${content}</section>`;
}
function cardSummary() {
    const r = current,
        t = totals(r),
        amount = sum(payments, (p) => p.amount),
        diff = t.open - amount;
    return `<div class="sumlines">
        <div><span>جمع کالاها</span>${money(t.subtotal)}</div>
        <div><span>تخفیف</span>${money(-r.discount)}</div>
        <div><span>کرایه حمل</span>${money(r.freight)}</div><div><span>مالیات</span>${money(r.tax)}</div>
        <div class="subtotal"><b>مبلغ فاکتور</b><strong>${money(t.total)}</strong></div>
        ${r.posted ? `<div><span>پرداخت ثبت‌شده</span>${money(t.paid)}</div>` : ''}
        ${payments.length ? `<div><span>پرداخت جدید</span>${money(amount)}</div>` : ''}
        <div class="remain ${diff < 0 ? 'minus' : ''}"><span>${diff < 0 ? 'مازاد پرداخت' : 'مانده فاکتور'}</span><strong>${money(Math.abs(diff))} <small>تومان</small></strong></div>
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
                      B.match(db, { ...r, links: [...r.links, rec.id] }).complete,
              )
            : null;
    let msg = m.over
        ? 'تعداد دریافتی یا نوع کالا با فاکتور مغایرت دارد.'
        : !m.complete
          ? `${fa(m.ordered - m.got)} عدد هنوز تطبیق نشده است. رسیدهای مرتبط را بررسی کنید.`
          : m.priceDiff
            ? 'قیمت فاکتور با رسید فرق دارد. دلیل اختلاف را در توضیحات ثبت کنید.'
            : 'همه اقلام و مبالغ با رسیدهای انتخابی تطبیق دارند.';
    if (m.extra.length) msg += ' کالای اضافه در رسید‌ ' + m.extra.map((x) => B.goods[x.sku]).join('، ');
    return `<div class="notice ${!m.complete || m.priceDiff ? 'amber' : 'green'}">${icon(m.complete && !m.priceDiff ? 'CircleCheck' : 'CircleAlert')}<span>${msg}</span></div>${suggested ? `<div class="suggest"><span>${icon('PackageCheck', 17)}رسید مطابق کسری پیدا شد</span>${btn('connect:' + suggested.id, 'اتصال ' + code('WH', suggested.id), 'Plus', 'link')}</div>` : ''}`;
}
function compare() {
    const m = B.match(db, current);
    const h = ['کالا', 'فاکتور', 'تحویل', 'اختلاف مبلغ'];
    return table(
        h,
        m.details
            .map((l) => cells(h, [B.goods[l.sku], fa(l.qty), fa(l.got), l.diff ? money(l.diff) : '—']))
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
                `<select aria-label="کالای ردیف ${fa(i + 1)}" data-field="lines.${i}.sku">${Object.entries(
                    B.goods,
                )
                    .map(([k, v]) => `<option value="${k}" ${l.sku === k ? 'selected' : ''}>${v}</option>`)
                    .join('')}</select><small>${fa(l.sku)}</small>`,
                field('تعداد', `lines.${i}.qty`, l.qty, 'qty', 'maxlength="9"'),
                mfield('بهای واحد', `lines.${i}.price`, l.price),
                `<span data-subtotal="${i}">${money(l.qty * l.price)}</span>`,
                square('remove:' + i, 'حذف ردیف ' + fa(i + 1), 'Trash2', 'quiet danger'),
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
        <label class="field"><span>تأمین‌کننده</span><select id="editVendor" ${fresh && !r.links.length ? '' : 'disabled'}>${options(B.vendors, r.vendor)}</select></label>
        ${field('شماره فاکتور فروشنده', 'ref', r.ref, 'text', 'maxlength="32" placeholder="شماره روی فاکتور"')}
        ${dfield('تاریخ فاکتور', 'date', r.date)}${dfield('سررسید پرداخت', 'due', r.due)}
    </div>`;
    const receipts = `<div class="pad">
        <div class="chips">${r.links.map((id) => `<div class="chip">${btn('receipt:' + id, code('WH', id), 'PackageCheck', 'quiet')}${square('detach:' + id, 'برداشتن رسید ' + fa(id), 'X', 'quiet')}</div>`).join('') || '<span class="muted">هنوز رسیدی انتخاب نشده است.</span>'}</div>
        <div id="matching">${matchInfo()}</div>
        <div id="compare">${r.lines.length ? compare() : ''}</div>
    </div>`;
    const more = `<div class="grid costs">${mfield('تخفیف کل', 'discount', r.discount)}${mfield('کرایه حمل', 'freight', r.freight)}${mfield('مالیات قابل اعتبار', 'tax', r.tax)}</div>
        <div class="pad extras"><label class="field"><span>توضیحات و دلیل اختلاف</span><textarea rows="2" data-field="note" maxlength="500" placeholder="شرح توافق با تأمین‌کننده…">${esc(r.note)}</textarea></label>
        <div class="tools">${btn('attach', 'پیوست تصویر نمونه', 'Paperclip')}${attachment ? btn('image', 'نمایش تصویر', 'Eye', 'link') + square('unfile', 'حذف تصویر', 'X', 'quiet') : ''}</div>
        <input hidden type="file" id="file" accept="image/png,image/jpeg,image/webp"><small>فقط تصویر نمونه تا ۵ مگابایت. تصویر در همین صفحه می‌ماند.</small></div>`;
    return (
        block('مشخصات فاکتور', 'FileText', info, status(r)) +
        block(
            'تطبیق با انبار مرکزی',
            'PackageCheck',
            receipts,
            btn('choose', 'انتخاب رسید', 'Plus', 'secondary'),
        ) +
        block('اقلام فاکتور', 'ClipboardList', itemRows(), btn('addline', 'افزودن ردیف', 'Plus', 'link')) +
        block('تعدیلات و پیوست', 'Paperclip', more)
    );
}
function picker() {
    const r = current;
    const eligible = db.receipts
        .filter((x) => x.vendor === r.vendor && (!linked(x.id) || linked(x.id).id === r.id))
        .sort((a, b) => b.id - a.id);
    const items = eligible
        .map(
            (
                x,
            ) => `<label class="choice"><input type="checkbox" name="picked" value="${x.id}" ${r.links.includes(x.id) ? 'checked' : ''}>
      <span><b>${code('WH', x.id)}</b> · ${date(x.date)}<small>${x.lines.map((l) => B.goods[l.sku] + ' × ' + fa(l.qty)).join('، ')}</small></span><strong>${money(price(x.lines))}</strong></label>`,
        )
        .join('');
    modal(
        'انتخاب رسید انبار',
        `<p>${vendor(r.vendor)} · انبار مرکزی · تومان</p><div class="choices">${items || '<p class="notice amber">برای این تأمین‌کننده رسید آزادی وجود ندارد.</p>'}</div>
     ${r.lines.length ? '<label class="tick"><input id="import" type="checkbox">جایگزینی اقلام فاکتور با اقلام رسیدهای انتخابی</label>' : '<p>اقلام رسیدها به فاکتور اضافه می‌شوند.</p>'}<p id="pickedSummary" class="hint" role="status"></p>`,
        btn('close', 'انصراف') + btn('use', 'اعمال رسیدها', 'Check', 'primary'),
    );
    pickedSummary();
}
const picked = () => Array.from(dlg.querySelectorAll('[name=picked]:checked'), (x) => +x.value);
function pickedSummary() {
    const links = picked();
    $('#pickedSummary').innerHTML =
        `${fa(links.length)} رسید انتخاب شده · جمع کالاها ${money(sum(links, (id) => price(db.receipts.find((x) => x.id === id).lines)))} تومان`;
}
function paymentView() {
    const rows = payments
        .map((p, i) => {
            const k = 'payments.' + i + '.';
            return `<div class="payment"><div class="bar"><b>${icon(p.method === 'cheque' ? 'ReceiptText' : p.method === 'cash' ? 'Banknote' : 'Landmark')}${B.methods[p.method]}</b>${square('unpay:' + i, 'حذف پرداخت ' + fa(i + 1), 'Trash2', 'quiet danger')}</div>
        <div class="grid fields">${mfield('مبلغ پرداخت', k + 'amount', p.amount)}
        ${
            p.method !== 'cash'
                ? `<label class="field"><span>بانک مبدأ</span><select data-field="${k}bank">${B.banks.map((b) => `<option ${p.bank === b ? 'selected' : ''}>${b}</option>`).join('')}</select></label>
         ${field(p.method === 'cheque' ? 'شناسه صیادی نمونه' : 'شماره پیگیری', k + 'ref', p.ref, 'ref', 'inputmode="numeric" maxlength="24"')}`
                : ''
        }
        ${p.method === 'cheque' ? dfield('سررسید چک', k + 'due', p.due) : ''}</div></div>`;
        })
        .join('');
    return (
        block(
            'نحوه پرداخت',
            'Wallet',
            `<div class="pad"><div class="tools">${Object.entries(B.methods)
                .map(([k, v]) => btn('payment:' + k, v, 'Plus'))
                .join('')}</div>
       ${rows || `<p class="notice blue">${icon('Info')}${current.posted ? 'یک یا چند روش پرداخت اضافه کنید.' : 'بدون ثبت پرداخت، کل مبلغ به حساب پرداختنی تأمین‌کننده می‌رود.'}</p>`}
       <p class="hint">مبلغ چک پس از صدور در «اسناد پرداختنی» ثبت می‌شود. در این مرحله از بانک کسر نمی‌شود.</p></div>`,
            current.id === 128 && !current.posted && !payments.length
                ? btn('example', 'نمونه ترکیبی', 'FlaskConical', 'link')
                : '',
        ) +
        block('اثر روی حساب تأمین‌کننده', 'Users', '<div class="pad" id="effect">' + effect() + '</div>')
    );
}
function effect() {
    const r = current;
    const prev = sum(
        posted().filter((i) => i.vendor === r.vendor),
        (i) => totals(i).open,
    );
    const net = prev + (r.posted ? 0 : totals(r).total) - sum(payments, (p) => p.amount);
    return `<div class="summaryline">مانده فعلی ${vendor(r.vendor)}<strong>${money(prev)}</strong></div><div class="summaryline">مانده پس از تأیید<strong>${money(net)} تومان</strong></div>`;
}
function journals(r, offset = 0) {
    const lines = B.journal(r);
    return [null, ...r.payments]
        .map((p, i) => {
            if (i < offset) return '';
            const entries = lines.filter((x) => x.group === i);
            const h = ['کد معین', 'حساب / تفصیلی', 'بدهکار', 'بستانکار'];
            return (
                `<div class="journal"><div class="summaryline"><b>${i ? B.methods[p.method] : 'سند خرید'} ${r.posted && i === 0 ? code('JV', r.id + 600) : ''}</b>${p ? `<span>${esc(p.bank || 'صندوق')} ${fa(p.ref || '')} ${p.due ? ' · سررسید ' + date(p.due) : ''}</span>` : ''}</div>` +
                table(
                    h,
                    entries
                        .map((l) =>
                            cells(h, [
                                fa(l.code || '—'),
                                l.code === '2101' ? 'پرداختنی · ' + esc(l.label) : esc(l.label),
                                l.debit ? money(l.debit) : '—',
                                l.credit ? money(l.credit) : '—',
                            ]),
                        )
                        .join(''),
                    null,
                    'responsive compact',
                ) +
                `<div class="balanced">${icon('CircleCheck', 16)}سند تراز است · جمع هر طرف ${money(sum(entries, (e) => e.debit))} تومان</div></div>`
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
            `<div class="pad"><div class="tools">${identity(r.vendor, 'شماره فاکتور فروشنده ' + fa(r.ref))}${btn('statement:' + r.vendor, 'گردش حساب', 'BookOpen', 'link')}</div>
       <div class="summaryline"><span>تاریخ ${date(r.date)}</span><span>سررسید ${date(r.due)}</span></div>
       <div class="chips">${r.links.map((id) => btn('receipt:' + id, code('WH', id), 'PackageCheck')).join('')}</div>
       ${r.note ? `<p class="notice blue">${esc(r.note)}</p>` : ''}${attachment ? btn('image', 'مشاهده پیوست', 'Paperclip', 'link') : ''}</div>` +
                table(
                    h,
                    r.lines
                        .map((l) =>
                            cells(h, [B.goods[l.sku], fa(l.qty), money(l.price), money(l.qty * l.price)]),
                        )
                        .join(''),
                    null,
                    'responsive',
                ),
            status(r),
        ) +
        block('اسناد خرید و پرداخت', 'BookOpen', `<div class="pad">${journals(r)}</div>`, '', 'screen') +
        block('تاریخچه', 'History', `<div class="pad">${history(r)}</div>`, '', 'screen') +
        `<div class="print-payments"><h2>پرداخت‌های مرتبط با سند ${code('JV', r.id + 600)}</h2>
        ${r.payments.map((p) => `<div class="summaryline"><span>${B.methods[p.method]} · ${date(p.date)} ${esc(p.bank || '')} ${fa(p.ref || '')} ${p.due ? ' · سررسید ' + date(p.due) : ''}</span><b>${money(p.amount)}</b></div>`).join('') || 'پرداختی بابت این فاکتور ثبت نشده است.'}</div>`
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
            btn('next', 'ادامه به پرداخت' + icon('ArrowLeft'), '', 'primary') +
            btn('save', 'ذخیره پیش‌نویس', 'FileText');
    } else if (view) {
        content = detailView();
        actions =
            (totals(r).open > 0 ? btn('pay', 'ثبت پرداخت', 'Wallet', 'primary') : '') +
            btn('print', 'چاپ فاکتور', 'Printer');
    } else if (review) {
        const copy = { ...r, payments: [...r.payments, ...payments] };
        content =
            block(
                'پیش‌نمایش سند',
                'BookOpen',
                `<div class="pad"><div class="notice blue">${icon('Info')}با تأیید، فقط دفتر نمونه به‌روز می‌شود. موجودی انبار تغییری نمی‌کند.</div>${journals(copy, r.posted ? r.payments.length + 1 : 0)}</div>`,
            ) + block('اثر روی حساب تأمین‌کننده', 'Users', '<div class="pad">' + effect() + '</div>');
        actions =
            btn('post', r.posted ? 'تأیید پرداخت نمونه' : 'تأیید و صدور سند نمونه', 'Check', 'primary') +
            btn('prev', 'اصلاح پرداخت', 'ArrowRight');
    } else {
        content = paymentView();
        actions =
            btn('preview', 'پیش‌نمایش سند', 'Eye', 'primary') +
            btn('prev', r.posted ? 'انصراف از پرداخت' : 'بازگشت به تطبیق', 'ArrowRight');
    }
    main.innerHTML = `<div class="heading inside"><div class="title">${square('back', 'بازگشت به فهرست', 'ArrowRight')}<div><h1>${title} <small>${code('PI', r.id)}</small></h1><p>${vendor(r.vendor)} · مبالغ به تومان</p></div></div><div class="tools">${!view && r.events.length ? btn('history', 'تاریخچه', 'History') : ''}${btn('back', 'فهرست خریدها', 'ClipboardList')}</div></div>
     ${steps}<div class="workspace"><div class="stack">${content}</div><aside class="calc panel"><div class="bar"><h2>${icon('ReceiptText')}خلاصه فاکتور</h2><small>تومان</small></div><div id="summary">${cardSummary()}</div>
      <div id="error" tabindex="-1" hidden role="alert"></div><div class="actions">${actions}</div></aside></div>`;
    if (!stay) {
        window.scrollTo(0, 0);
        main.focus({ preventScroll: true });
    }
}

const pictures = new Map();
function openRow(r) {
    current = structuredClone(r);
    attachment = pictures.get(r.id) || null;
    payments = [];
    dirty = false;
    savedScroll = window.scrollY;
    workspace(r.posted ? 'view' : 'edit');
}
function newRow(rec = null) {
    const r = B.empty(Math.max(...db.invoices.map((x) => x.id)) + 1, rec?.vendor ?? 2);
    if (rec) {
        r.links = [rec.id];
        r.lines = B.fromReceipts(db, r.links);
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
    if (action) main.querySelector('[data-action="' + action + '"]')?.focus({ preventScroll: true });
}
function changeTab(k) {
    section = 'purchases';
    tab = k === 'late' ? 'due' : k;
    filters = newFilter();
    if (tab === 'due') filters.order = 'due';
    filters.only = k === 'late';
    home();
    main.querySelector('[data-action="tab:' + tab + '"].tab')?.focus({ preventScroll: true });
}
function savePicture() {
    const old = pictures.get(current.id);
    if (old && old !== attachment) URL.revokeObjectURL(old);
    if (attachment) pictures.set(current.id, attachment);
    else pictures.delete(current.id);
}
function discard() {
    if (attachment && pictures.get(current?.id) !== attachment) URL.revokeObjectURL(attachment);
    attachment = null;
    dirty = false;
}
function leave(action) {
    if (!dirty) return act(action);
    modal(
        'خروج بدون ذخیره؟',
        'تغییرات ذخیره‌نشده این فرم از بین می‌رود.',
        btn('close', 'ادامه ویرایش') + btn('discard:' + action, 'خروج بدون ذخیره', '', 'danger'),
    );
}
function act(raw) {
    const [a, k] = raw.split(':'),
        id = Number(k),
        r = current;
    if (dlg.open && ['section', 'guide', 'reset'].includes(a)) close();
    switch (a) {
        case 'close':
            close();
            break;
        case 'menu':
            modal('منوی مالی', nav(), '', 'mobile-menu');
            break;
        case 'guide':
            modal(
                'راهنمای دموی خرید',
                `<p>با فاکتور ${code('PI', 128)} از «پخش همراه آریا» شروع کنید.</p>
         <ol><li>در «انتخاب رسید»، رسید ${code('WH', 318)} را هم تیک بزنید.</li><li>ادامه به پرداخت را بزنید و «نمونه ترکیبی» را انتخاب کنید.</li>
         <li>ثبت ۳۰ میلیون حواله، ۴۰ میلیون چک و مانده ۳۰ میلیونی را پیش از تأیید بررسی کنید.</li></ol>
         <p>در این نمونه کرایه به فروشنده پرداخت می‌شود و مالیات جداگانه قابل اعتبار فرض شده است. هر رسید کامل به یک فاکتور اختصاص می‌یابد.</p>
         <p class="notice amber">دمو از اطلاعات واقعی جداست. از اطلاعات ساختگی استفاده کنید. بازخوانی صفحه تغییرات را پاک می‌کند.</p>`,
                btn('close', 'متوجه شدم', '', 'primary'),
            );
            break;
        case 'reset':
            modal(
                'بازنشانی دمو؟',
                'داده‌های نمونه به وضعیت اولیه برمی‌گردند.',
                btn('close', 'انصراف') + btn('confirm-reset', 'بازنشانی', 'RotateCcw', 'primary'),
            );
            break;
        case 'confirm-reset':
            close();
            discard();
            for (const url of pictures.values()) URL.revokeObjectURL(url);
            pictures.clear();
            db = B.fixture();
            changeTab('queue');
            toast('دمو بازنشانی شد.');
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
            newRow(db.receipts.find((x) => x.id === id));
            break;
        case 'view':
            openRow(byId(id));
            break;
        case 'journal':
            modal(
                'سند فاکتور ' + code('PI', id),
                journals(byId(id)),
                btn('close', 'بازگشت') + btn('go-invoice:' + id, 'مشاهده فاکتور', 'FileText', 'primary'),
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
        case 'image':
            modal('پیوست نمایشی', `<img class="proof" src="${attachment}" alt="تصویر پیوست فاکتور">`);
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
                $('#pickedSummary').textContent = 'برای جایگزینی اقلام، یک رسید انتخاب کنید.';
                return;
            }
            if ($('#import')?.checked || !r.lines.length) r.lines = B.fromReceipts(db, links);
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
        case 'addline': {
            const sku = Object.keys(B.goods).find((s) => !r.lines.some((l) => l.sku === s));
            if (!sku) return toast('تمام کالاهای نمونه اضافه شده‌اند.');
            r.lines.push({ sku, qty: 1, price: 0 });
            rerender();
            main.querySelector(`[data-field="lines.${r.lines.length - 1}.sku"]`).focus();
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
                    btn('close', 'ادامه ویرایش') + btn('saveonly', 'فقط ذخیره خرید', '', 'primary'),
                );
            return act('saveonly');
        case 'saveonly':
            if (dlg.open) close();
            B.save(db, r);
            savePicture();
            tab = 'queue';
            section = 'purchases';
            filters = newFilter();
            home();
            toast('پیش‌نویس در همین دمو ذخیره شد.');
            break;
        case 'next':
            B.verifyPurchase(db, r);
            workspace('pay');
            break;
        case 'pay':
            payments = [];
            workspace('pay');
            break;
        case 'payment':
            payments.push({
                method: k,
                amount: Math.max(0, totals(r).open - sum(payments, (p) => p.amount)),
                bank: B.banks[0],
                ref: '',
                due: '1405/10/29',
            });
            rerender();
            main.querySelector(`[data-field="payments.${payments.length - 1}.amount"]`).select();
            break;
        case 'example':
            payments = B.example();
            rerender('preview');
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
            if (r.posted && !payments.length) throw Error('حداقل یک پرداخت اضافه کنید.');
            B.verifyPayments(db, payments, totals(r).open);
            workspace('review');
            break;
        case 'post': {
            if (stage !== 'review') return;
            const output = r.posted ? B.settle(db, r.id, payments) : B.post(db, r, payments);
            savePicture();
            current = structuredClone(output);
            payments = [];
            dirty = false;
            if (section === 'purchases' && tab === 'queue') {
                tab = 'all';
                filters = newFilter();
            }
            workspace('view');
            toast(r.posted ? 'پرداخت در دفتر نمونه ثبت شد.' : 'سند خرید در دفتر نمونه ثبت شد.');
            break;
        }
        case 'print':
            window.print();
            break;
    }
}
function discardPicture() {
    if (attachment && pictures.get(current.id) !== attachment) URL.revokeObjectURL(attachment);
    attachment = null;
}
document.addEventListener('click', (e) => {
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
document.addEventListener('input', (e) => {
    const input = e.target,
        key = input.dataset.field;
    if (input.id === 'query') {
        filters.q = input.value;
        rows();
        return;
    }
    if (!key) return;
    const [group, index, name] = key.split('.'),
        target = index ? (group === 'payments' ? payments : current.lines)[index] : current;
    let v = input.value;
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
    } else if (input.dataset.type === 'date' || input.dataset.type === 'ref') v = B.digits(v).trim();
    target[name || group] = v;
    dirty = true;
    $('#error').hidden = true;
    if (group === 'lines') {
        const l = current.lines[index];
        $(`[data-subtotal="${index}"]`).innerHTML = money(l.qty * l.price);
        if (name === 'sku') input.nextElementSibling.innerHTML = fa(v);
        $('.stack>.panel:first-child .bar .pill').outerHTML = status(current);
        $('#matching').innerHTML = matchInfo();
        $('#compare').innerHTML = compare();
    }
    $('#summary').innerHTML = cardSummary();
    if ($('#effect')) $('#effect').innerHTML = effect();
});
document.addEventListener('change', (e) => {
    const input = e.target;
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
        if (!['image/png', 'image/jpeg', 'image/webp'].includes(f.type) || f.size > 5 * 1024 * 1024)
            return warn('تصویر PNG، JPEG یا WebP تا ۵ مگابایت انتخاب کنید.');
        discardPicture();
        attachment = URL.createObjectURL(f);
        rerender('image');
        return;
    }
    if (['vendor', 'order', 'only'].includes(input.id)) {
        filters[input.id] = input.id === 'only' ? input.checked : input.value;
        rows();
    }
});
dlg.addEventListener('cancel', (e) => {
    e.preventDefault();
    close();
});
document.addEventListener('keydown', (e) => {
    if (e.defaultPrevented || dlg.open || e.isComposing) return;
    if (e.key === 'Escape' && current) {
        e.preventDefault();
        leave('home');
    }
    if (e.key === '/' && !current && !['INPUT', 'SELECT'].includes(e.target.tagName)) {
        e.preventDefault();
        $('#query').focus();
    }
});
home();

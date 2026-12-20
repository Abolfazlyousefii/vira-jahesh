import * as C from './cost.mjs';
import {
    CalendarDays,
    ChevronLeft,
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
    Wallet,
    FlaskConical,
    Boxes,
    ChartNoAxesCombined,
    Scale,
    Calculator,
    CircleAlert,
    Smartphone,
    Plug,
    Headphones,
    Cable,
    Layers,
    BatteryCharging,
    Warehouse,
    ArrowDownLeft,
    ArrowUpRight,
    FileCheck2,
    ClipboardList,
    Truck,
    PackageCheck,
    ReceiptText,
    ChartPie,
    Activity,
    Minus,
    CircleCheck,
    Info,
} from 'lucide';
const icons = {
    CalendarDays,
    ChevronLeft,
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
    Wallet,
    FlaskConical,
    Boxes,
    ChartNoAxesCombined,
    Scale,
    Calculator,
    CircleAlert,
    Smartphone,
    Plug,
    Headphones,
    Cable,
    Layers,
    BatteryCharging,
    Warehouse,
    ArrowDownLeft,
    ArrowUpRight,
    FileCheck2,
    ClipboardList,
    Truck,
    PackageCheck,
    ReceiptText,
    ChartPie,
    Activity,
    Minus,
    CircleCheck,
    Info,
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
    `<bdi dir="ltr">${prefix}-${fa(String(id).padStart(5, '0'))}</bdi>`;
const btn = (a, t, i = '', c = '', rest = '') =>
    `<button type="button" class="btn ${c}" data-action="${a}" ${rest}>${i ? icon(i) : ''}${t}</button>`;
const square = (a, t, i, c = '') =>
    btn(a, '', i, 'square ' + c, `aria-label="${t}" title="${t}"`);
const pill = (s, c) => `<span class="pill ${c}"><i></i>${s}</span>`;
let toastTimer, focusOnClose;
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
    dlg.scrollTop = 0;
    dlg.querySelector('[autofocus],button').focus();
}
function close() {
    dlg.close();
    if (focusOnClose?.isConnected) focusOnClose.focus({ preventScroll: true });
}
function nav() {
    return `<div class="brand"><svg width="37" height="37" viewBox="0 0 48 48" aria-hidden="true"><path fill="#173746" d="M5 9h10l10 24-5 11L5 9Z"/><path fill="#147d80" d="M30 9h13L27 44H16L30 9Z"/></svg><div><strong>VIRA</strong><small>مدیریت یکپارچه کسب‌وکار</small></div></div>
        <div class="nav-label">حسابداری انبار</div>
        <nav>${Object.entries(sections)
            .map(([k, [t, i]]) =>
                btn(
                    'section:' + k,
                    t,
                    i,
                    'navitem',
                    k === section ? 'aria-current="page"' : '',
                ),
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

const sections = {
    home: [
        'نمای کلی',
        'ChartPie',
        'ارزش‌گذاری موجودی',
        'میانگین موزون متحرک هر تنوع در هر انبار',
    ],
    stock: [
        'موجودی و کاردکس',
        'Boxes',
        'موجودی و کاردکس',
        'تعداد، میانگین بها و ارزش هر تنوع در انبار',
    ],
    pricing: [
        'قیمت‌گذاری اسناد',
        'Calculator',
        'قیمت‌گذاری اسناد خروج',
        'بررسی حواله‌های فروش و ثبت بهای تمام‌شده',
    ],
    profit: [
        'سود ناخالص',
        'ChartNoAxesCombined',
        'گزارش سود ناخالص',
        'فروش منهای بهای کالای فروش‌رفته، پیش از هزینه‌های عملیاتی',
    ],
    match: [
        'تطبیق انبار و دفتر',
        'Scale',
        'تطبیق انبار و دفتر',
        'مقایسه ارزش کاردکس با مانده حساب ۱۳۰۱ در دو انبار',
    ],
};
const { sites, products, sum } = C;
const resetFilter = () => ({
    wh: '',
    q: '',
    cat: '',
    brand: '',
    mode: 'pending',
    from: 1,
    to: 29,
});
let db = C.sample(),
    a,
    section = 'home',
    current = '',
    filter = resetFilter(),
    group = 'item',
    scope = 'all',
    selection = new Set(),
    preview = [],
    moveKind = 'buy';
const d = (day) => date('1405/09/' + String(day).padStart(2, '0'));
const val = (n) => (n === null ? pill('فاقد بها', 'amber') : money(n));
const businessDay = (day) => fa(day) + ' آذر';
const kindName = {
    buy: 'رسید خرید',
    sale: 'خروج فروش',
    transfer: 'انتقال داخلی',
    opening: 'اول دوره',
};
const ref = (e) =>
    code(
        { buy: 'GR', opening: 'OP', sale: 'WH', transfer: 'TR' }[e.kind],
        e.id,
    );
const pct = (n, r) =>
    r
        ? `<bdi dir="ltr">${new Intl.NumberFormat('fa-IR', { maximumFractionDigits: 1, style: 'percent' }).format(n / r)}</bdi>`
        : '—';
const small = (s) => `<small>${s}</small>`;
const link = (action, label) => btn(action, label, '', 'link');
const label = (i) => products[i].name + ' ' + products[i].variant;
const product = (i) =>
    `<div class="identity"><span class="avatar a${i % 5}">${icon(products[i].icon, 19)}</span><div><strong>${products[i].name}</strong>${small(products[i].variant)}</div></div>`;
const status = (x) =>
    x.journal
        ? pill('قطعی', 'green')
        : x.cost === null
          ? pill('فاقد مبنا', 'rose')
          : pill('برآوردی', 'amber');
const table = (cols, rows, empty = 'موردی با این مشخصات پیدا نشد.') =>
    rows.length
        ? `<table class="responsive"><thead><tr>${cols.map((c) => `<th scope="col" class="${['کاردکس', 'عملیات', 'اسناد', 'گردش', 'اقدام'].includes(c) && cols.indexOf(c) === cols.length - 1 ? 'no-print' : ''}">${c}</th>`).join('')}</tr></thead><tbody>${rows.map((r) => `<tr>${r.map((v, i) => `<td data-label="${cols[i]}">${v}</td>`).join('')}</tr>`).join('')}</tbody></table>`
        : `<div class="empty">${icon('ClipboardList', 25)}<p>${empty}</p></div>`;
const panel = (title, body, action = '') =>
    `<section class="panel">${title ? `<div class="bar"><h2>${title}</h2>${action}</div>` : ''}${body}</section>`;
const line = (name, value) =>
    `<div class="summaryline"><span>${name}</span><strong>${value}</strong></div>`;
const optionList = (items, selected) =>
    items
        .map(
            ([id, text]) =>
                `<option value="${esc(id)}" ${String(selected) === String(id) ? 'selected' : ''}>${text}</option>`,
        )
        .join('');
const opts = (arr) => arr.map((t, i) => [i, t]);
const pick = (id, name, list, v, any = '') =>
    `<select id="${id}" aria-label="${name}">${optionList(any ? [['', any], ...list] : list, v)}</select>`;
const warehouse = () =>
    pick('wh', 'انبار', opts(sites), filter.wh, 'همه انبارها');
const stats = (cards) =>
    `<div class="metrics">${cards.map(([name, value, ico, color, action, hint]) => `<button class="metric" data-action="${action}"><span class="symbol ${color}">${icon(ico, 22)}</span><span class="metric-txt"><span>${name}</span><strong>${val(value)} <small>تومان</small></strong></span><span class="metric-count">${hint}${icon('ChevronLeft', 14)}</span></button>`).join('')}</div>`;
const callout = (txt, c = 'blue') =>
    `<div class="notice ${c}">${icon('Info', 17)}<div>${txt}</div></div>`;
function trend() {
    const days = Array.from({ length: 29 }, (_, i) => i + 1);
    const data = days.map(
        (day) =>
            C.calculate({
                ...db,
                events: db.events.filter((e) => e.day <= day),
            }).value,
    );
    const low = Math.floor(Math.min(...data) / 10000000) * 10,
        hi = Math.ceil(Math.max(...data) / 10000000) * 10 || 10;
    const x = (i) => 18 + (555 * i) / 28,
        y = (n) => 158 - (136 * (n / 1000000 - low)) / (hi - low || 1);
    const line = data
        .map((n, i) => (i ? 'L' : 'M') + x(i) + ' ' + y(n))
        .join(' ');
    const tick = [0, 7, 14, 21, 28];
    return `<div class="plot"><div class="plot-head"><div class="key"><i></i>ارزش اقلام قیمت‌دار</div><output id="point" aria-live="polite">۲۹ آذر　<strong>${money(a.value)}</strong> تومان</output></div>
 <svg role="img" aria-label="روند ارزش موجودی قیمت‌دار در آذر بر حسب میلیون تومان" viewBox="0 0 640 192" dir="ltr">
 <defs><linearGradient id="tint" x1="0" x2="0" y1="0" y2="1"><stop stop-color="#15978a" stop-opacity=".21"/><stop offset="1" stop-color="#15978a" stop-opacity=".015"/></linearGradient></defs>
 ${[0, 1, 2, 3, 4].map((k) => `<path d="M18 ${158 - 34 * k}H580" stroke="#dbe7ed" stroke-dasharray="4 5"/><text x="612" y="${162 - 34 * k}">${fmt.format(low + ((hi - low) * k) / 4)}</text>`).join('')}
 <path d="${line}L573 158H18Z" fill="url(#tint)"/><path d="${line}" fill="none" stroke="#0a887b" stroke-width="3" stroke-linejoin="round"/>
 ${tick.map((i) => `<text x="${x(i)}" y="185">${fa(i + 1)}</text>`).join('')}
 ${data.map((n, i) => `<g data-point="${i + 1}" data-value="${n}">${!i || i === 28 || n !== data[i - 1] ? `<circle cx="${x(i)}" cy="${y(n)}" r="4.3" fill="#fff" stroke="#0a887b" stroke-width="2.6"/>` : ''}<rect x="${x(i) - 9.8}" y="6" width="19.7" height="155" fill="transparent"/></g>`).join('')}</svg>
 <div class="axis"><span>روزهای آذر ۱۴۰۵</span><span>میلیون تومان</span></div></div>`;
}
function overview() {
    const task = (act, name, n, i, c) =>
        `<button class="task" data-action="${act}"><span class="avatar ${n ? c : 'green'}">${icon(n ? i : 'CircleCheck')}</span>${name}<b>${fa(n)}</b>${icon('ChevronLeft', 16)}</button>`;
    return (
        stats([
            [
                'ارزش موجودی قیمت‌دار',
                a.value,
                'Boxes',
                'blue',
                'section:stock',
                fa(a.stock.filter((x) => x.value !== null).length) + ' ردیف',
            ],
            [
                'بهای تمام‌شده قطعی',
                a.cogs,
                'ReceiptText',
                'a2',
                'posted',
                fa(a.sales.filter((x) => x.journal).length) + ' حواله',
            ],
            [
                'سود ناخالص قطعی',
                a.confirmed,
                'ChartNoAxesCombined',
                'green',
                'confirmed',
                pct(a.confirmed, a.confirmed + a.cogs),
            ],
        ]) +
        `<div class="split">${panel('روند ارزش موجودی', trend(), btn('trend', 'ریز روزانه', 'Activity', 'quiet'))}
 ${panel(
     'نیازمند رسیدگی',
     `<div class="tasks">${task('section:pricing', 'خروج آماده قیمت‌گذاری', a.pending.length, 'Calculator', 'blue')}
 ${task('section:match', 'رسید یا افتتاحیه بدون بها', a.missing.length, 'CircleAlert', 'rose')}
 ${task('section:match', 'فروش در انتظار ارسال', db.waiting.length, 'Truck', 'amber')}</div>
 <button class="delta" data-action="section:match"><span>اختلاف دفتر و انبار</span><b>${money(a.gap)} تومان</b>${icon('ChevronLeft', 16)}</button>`,
     link('section:match', 'تطبیق دفتر'),
 )}</div>` +
        panel(
            'آخرین خروج‌های فروش',
            table(
                [
                    'کالا و تنوع',
                    'حواله / تاریخ',
                    'تعداد',
                    'فروش خالص',
                    'بهای خروج',
                    'سود ناخالص',
                    'وضعیت',
                    'کاردکس',
                ],
                a.sales
                    .slice(-5)
                    .reverse()
                    .map((x) => [
                        product(x.item),
                        ref(x) + small(d(x.day)),
                        money(x.qty),
                        money(x.revenue),
                        money(x.cost),
                        `<b class="${x.profit < 0 ? 'negative' : 'positive'}">${money(x.profit)}</b>`,
                        status(x),
                        btn(
                            'card:' + C.keyFor(x.wh, x.item),
                            'مشاهده',
                            'ArrowLeft',
                            'link more',
                        ),
                    ]),
            ),
            link('allSales', 'همه حواله‌ها'),
        )
    );
}
function stockRows() {
    const norm = (s) =>
        s
            .toLowerCase()
            .replace(/ي/g, 'ی')
            .replace(/ك/g, 'ک')
            .replace(/[۰-۹]/g, (c) => '۰۱۲۳۴۵۶۷۸۹'.indexOf(c))
            .replace(/\s/g, '');
    const list = a.stock.filter((x) => {
        const p = products[x.item];
        return (
            (filter.wh === '' || x.wh === +filter.wh) &&
            (!filter.cat || p.category === filter.cat) &&
            (!filter.brand || p.brand === filter.brand) &&
            norm([p.name, p.variant, p.sku, p.brand].join(' ')).includes(
                norm(filter.q),
            )
        );
    });
    return (
        table(
            [
                'کالا / تنوع',
                'کد کالا',
                'انبار',
                'تعداد',
                'میانگین واحد',
                'ارزش موجودی',
                'گردش',
            ],
            list.map((x) => [
                product(x.item),
                date(products[x.item].sku),
                sites[x.wh],
                money(x.qty),
                money(x.avg),
                `<strong>${val(x.value)}</strong>`,
                link('card:' + x.key, 'کاردکس'),
            ]),
        ) +
        `<div class="listfoot"><span>${fa(list.length)} ردیف</span><span>ارزش اقلام قیمت‌دار　<b>${money(
            sum(
                list.filter((x) => x.value !== null),
                'value',
            ),
        )}</b> تومان</span></div>`
    );
}
function stock() {
    const distinct = (k) =>
        [...new Set(products.map((p) => p[k]))].map((s) => [s, s]);
    return panel(
        '',
        `<div class="filters stockfilters"><label class="finder">${icon('Search')}<input type="search" aria-label="جست‌وجوی کالا" placeholder="نام، تنوع یا کد کالا…" id="search" value="${esc(filter.q)}"></label>${warehouse()}${pick('cat', 'دسته‌بندی', distinct('category'), filter.cat, 'همه دسته‌ها')}${pick('brand', 'برند', distinct('brand'), filter.brand, 'همه برندها')}${btn('clear', 'پاک کردن', 'RotateCcw', 'quiet')}</div><div id="rows">${stockRows()}</div>`,
    );
}
function kardex() {
    const s = a.stock.find((x) => x.key === current),
        rows = a.rows.filter((x) => x.key === current);
    return panel(
        '',
        `<div class="bar">${product(s.item)}<div>${sites[s.wh]}　·　${date(products[s.item].sku)}</div>${link('section:stock', 'فهرست موجودی')}</div>
 <div class="strip">${[
     ['موجودی پایان', money(s.qty) + ' عدد'],
     ['میانگین هر واحد', money(s.avg)],
     ['ارزش پایان', val(s.value)],
 ]
     .map(([t, v]) => `<div>${t}<b>${v}</b></div>`)
     .join('')}</div>` +
            table(
                [
                    'تاریخ / مرجع',
                    'عملیات',
                    'ورود',
                    'ارزش ورود',
                    'خروج',
                    'بهای خروج',
                    'مانده',
                    'میانگین واحد',
                    'ارزش مانده',
                ],
                rows.map((x) => [
                    d(x.day) + small(link('source:' + x.id, ref(x))),
                    kindName[x.kind] +
                        (x.kind === 'transfer'
                            ? small(
                                  x.inward
                                      ? 'از ' + sites[x.wh]
                                      : 'به ' + sites[x.to],
                              )
                            : ''),
                    x.inward ? money(x.qty) : '—',
                    x.inward ? val(x.cost) : '—',
                    x.inward ? '—' : money(x.qty),
                    x.inward ? '—' : val(x.cost),
                    money(x.after),
                    money(x.avg),
                    `<b>${money(x.value)}</b>`,
                ]),
            ) +
            `<div class="pad">${callout('برای مشاهده جزئیات و سند مرتبط، شماره مرجع را انتخاب کنید. میانگین واحد برای نمایش گرد شده و باقیمانده در ارزش موجودی حفظ می‌شود.')}</div>`,
    );
}

const tabs = (action, items, active) =>
    `<div class="tabs tab-${action}">${items.map(([id, text, count]) => btn(action + ':' + id, text + (count === undefined ? '' : `<span>${fa(count)}</span>`), '', 'tab', `aria-pressed="${active === id}"`)).join('')}</div>`;
const filtered = () =>
    a.sales
        .filter(
            (x) =>
                (filter.wh === '' || x.wh === +filter.wh) &&
                x.day >= filter.from &&
                x.day <= filter.to,
        )
        .reverse();
const bucket = (x) =>
    x.journal ? 'done' : x.cost === null ? 'blocked' : 'pending';
const chosen = () =>
    filtered().filter((x) => bucket(x) === 'pending' && selection.has(x.id));
function pricing() {
    const pool = filtered(),
        list = pool.filter(
            (x) => filter.mode === 'all' || filter.mode === bucket(x),
        ),
        active = chosen();
    const dayOptions = Array.from({ length: 29 }, (_, i) => [
        i + 1,
        businessDay(i + 1),
    ]);
    const available = list.filter((x) => bucket(x) === 'pending');
    return (
        panel(
            '',
            tabs(
                'mode',
                [
                    ['pending', 'آماده ثبت'],
                    ['blocked', 'فاقد مبنا'],
                    ['done', 'قطعی'],
                    ['all', 'همه'],
                ].map(([k, t]) => [
                    k,
                    t,
                    pool.filter((x) => k === 'all' || bucket(x) === k).length,
                ]),
                filter.mode,
            ) +
                `<div class="filters datefilters">${warehouse()}<label>از ${pick('from', 'از روز', dayOptions, filter.from)}</label><label>تا ${pick('to', 'تا روز', dayOptions, filter.to)}</label>${link('clear', 'پاک کردن فیلتر')}</div>` +
                (filter.from > filter.to
                    ? callout(
                          'تاریخ شروع باید قبل از پایان یا برابر آن باشد.',
                          'rose',
                      )
                    : `${available.length ? `<div class="bar pricebar"><label class="tick"><input id="all" type="checkbox" ${active.length === available.length ? 'checked' : ''}>انتخاب همه</label><span>${fa(active.length)} حواله　<b>${money(sum(active, 'cost'))}</b> تومان</span>${btn('preview', 'محاسبه و پیش‌نمایش', 'Calculator', 'primary', active.length ? '' : 'disabled')}</div>` : ''}
 ${table(
     [
         'کالا / تنوع',
         'مرجع / تاریخ',
         'انبار',
         'خروج',
         'بهای واحد',
         'بهای کل',
         'عملیات',
     ],
     list.map((x) => [
         `<div class="tick">${bucket(x) === 'pending' ? `<input type="checkbox" data-id="${x.id}" aria-label="انتخاب ${label(x.item)}" ${selection.has(x.id) ? 'checked' : ''}>` : ''}${product(x.item)}</div>`,
         link('source:' + x.id, ref(x)) + small(d(x.day)),
         sites[x.wh],
         money(x.qty),
         x.cost === null ? '—' : money(C.allocate(x.cost, x.qty, 1)),
         val(x.cost),
         x.journal
             ? link('journal:' + x.journal.id, code('JV', x.journal.id))
             : x.cost === null
               ? link('section:match', 'رفع نقص')
               : link('card:' + C.keyFor(x.wh, x.item), 'کاردکس'),
     ]),
     'حواله‌ای در این وضعیت و بازه وجود ندارد.',
 )}`),
        ) +
        callout(
            'قیمت‌گذاری، بهای خروج‌های ثبت‌شده را به دفتر آزمایشی منتقل می‌کند. تعداد موجودی تغییر نمی‌کند.',
        )
    );
}
const dimensions = {
    item: 'کالا و تنوع',
    category: 'دسته‌بندی',
    customer: 'مشتری',
    seller: 'فروشنده',
    invoice: 'فاکتور',
};
const breakdown = () =>
    C.groupSales(
        a.sales.filter((x) => scope === 'all' || x.journal),
        group,
    );
const groupName = (g) =>
    group === 'item'
        ? product(g.id)
        : group === 'invoice'
          ? code('IN', g.id)
          : g.id;
function profit() {
    const groups = breakdown(),
        rev = sum(groups, 'revenue'),
        gp = sum(groups, 'profit');
    return (
        panel(
            '',
            `<div class="bar"><h2>سود به تفکیک</h2>${pick(
                'scope',
                'مبنای سود',
                [
                    ['all', 'قطعی و برآوردی'],
                    ['posted', 'فقط قطعی'],
                ],
                scope,
            )}</div>` +
                tabs('group', Object.entries(dimensions), group) +
                `<div class="strip"><div>فروش با بهای مشخص<b>${money(rev)}</b></div><div>سود ناخالص ${scope === 'all' ? 'با برآورد' : 'قطعی'}<b>${money(gp)}</b></div><div>حاشیه سود<b>${pct(gp, rev)}</b></div></div>` +
                table(
                    [
                        dimensions[group],
                        'فروش خالص',
                        'بهای تمام‌شده',
                        'سود ناخالص',
                        'حاشیه سود',
                        'وضعیت',
                        'اسناد',
                    ],
                    groups.map((g, i) => {
                        const known = g.rows.length > g.unknown;
                        return [
                            groupName(g),
                            known ? money(g.revenue) : '—',
                            known ? money(g.cost) : '—',
                            known
                                ? `<b class="${g.profit < 0 ? 'negative' : 'positive'}">${money(g.profit)}</b>`
                                : '—',
                            pct(g.profit, g.revenue),
                            g.unknown
                                ? pill(known ? 'ناقص' : 'فاقد مبنا', 'rose')
                                : g.pending
                                  ? pill('برآوردی', 'amber')
                                  : pill('قطعی', 'green'),
                            link('breakdown:' + i, 'ریز فروش'),
                        ];
                    }),
                ),
        ) +
        callout(
            `مبنای این گزارش خروج فروش است. ${a.unknown.length || db.waiting.length ? `${fa(a.unknown.length)} خروج بدون بها و ${fa(db.waiting.length)} فاکتور ارسال‌نشده به مبلغ کل ${money(sum(a.unknown, 'revenue') + db.waiting.reduce((t, x) => t + x.price * x.qty, 0))} تومان در جمع سود منظور نشده‌اند.` : ''} ${a.pending.length ? `بهای ${fa(a.pending.length)} حواله هنوز قطعی نشده است.` : !a.unknown.length && !db.waiting.length ? 'بهای همه فروش‌های این نمونه ثبت شده است.' : ''}`,
        )
    );
}
function match() {
    const open = a.gap || a.missing.length || db.waiting.length;
    const items = [
        ...a.missing.map((e) => [
            product(e.item),
            kindName[e.kind] + ' بدون بها',
            ref(e),
            sites[e.wh],
            money(e.qty),
            'نامشخص',
            btn('resolve:' + e.id, 'تکمیل بها', 'Plus', 'secondary'),
        ]),
        ...db.waiting.map((e) => [
            product(e.item),
            'تأیید مالی، بدون خروج',
            code('IN', e.invoice),
            sites[e.wh],
            money(e.qty),
            'در انتظار ارسال',
            btn('send:' + e.id, 'ثبت ارسال', 'Truck', 'secondary'),
        ]),
        ...a.pending.map((e) => [
            product(e.item),
            'خروج بدون سند بها',
            ref(e),
            sites[e.wh],
            money(e.qty),
            money(e.cost),
            link('price:' + e.id, 'قیمت‌گذاری'),
        ]),
    ];
    return (
        `<section class="panel"><div class="bar"><h2>کنترل حساب موجودی کالا</h2>${open ? pill('نیازمند بررسی', 'amber') : pill('تطبیق کامل', 'green')}</div>
 <div class="strip"><div>مانده دفتر · ۱۳۰۱<b>${money(a.book)}</b></div><div>کاردکس قیمت‌دار<b>${money(a.value)}</b></div><div>دفتر منهای کاردکس<b>${money(a.gap)}</b></div></div>
 <div class="pad">${callout(`${money(a.gap)} تومان اختلاف عددی از ${fa(a.pending.length)} حواله قیمت‌گذاری‌نشده است. ${a.missing.length ? 'مبالغ نامشخص از هر دو جمع کنار گذاشته شده‌اند. صفر شدن اختلاف به‌تنهایی به معنای تطبیق نیست.' : 'برای همه ورودی‌ها بهای مبنا ثبت شده است.'}`, open ? 'amber' : 'green')}</div></section>` +
        panel(
            'موارد باز',
            table(
                [
                    'کالا و تنوع',
                    'علت',
                    'مرجع',
                    'انبار',
                    'تعداد',
                    'اثر بر اختلاف',
                    'اقدام',
                ],
                items,
                'همه مبالغ تطبیق دارند و مورد بازی باقی نمانده است.',
            ),
            small(fa(items.length) + ' مورد'),
        )
    );
}
const actionNew = () => btn('new', 'ثبت گردش آزمایشی', 'Plus', 'primary');
function render(focus = '', start = false) {
    a = C.calculate(db);
    frame();
    const [, ico, name, desc] = sections[section],
        card = !!current;
    main.innerHTML = `<div class="heading"><div class="title"><span class="symbol">${icon(card ? 'BookOpen' : ico, 25)}</span><div><h1>${card ? 'کاردکس تعدادی و ریالی' : name}</h1><p>${card ? 'گردش و ارزش موجودی به تومان' : desc}</p></div></div><div class="tools">${btn('print', 'چاپ', 'Printer')}${['home', 'stock'].includes(section) ? actionNew() : section === 'match' ? btn('section:pricing', 'قیمت‌گذاری', 'Calculator', 'primary') : section === 'pricing' ? btn('section:match', 'تطبیق با دفتر', 'Scale', 'secondary') : btn('section:pricing', 'اسناد خروج', 'ReceiptText', 'secondary')}</div></div>
 <div class="on-paper">دفتر آزمایشی ویرا · آذر ۱۴۰۵ · مبالغ به تومان ${section === 'profit' ? `· ${dimensions[group]} · ${scope === 'all' ? 'قطعی و برآوردی' : 'فقط قطعی'}` : section === 'pricing' ? `· ${sites[filter.wh] || 'همه انبارها'} · ${businessDay(filter.from)} تا ${businessDay(filter.to)} · ${{ all: 'همه', pending: 'آماده ثبت', blocked: 'فاقد مبنا', done: 'قطعی' }[filter.mode]}` : ''}</div>
 <div class="vbody">${card ? kardex() : { home: overview, stock, pricing, profit, match }[section]()}</div>
 <footer>${icon('FlaskConical', 15)} داده‌های آزمایشی · آذر ۱۴۰۵ · مبالغ به تومان · با بازخوانی صفحه تغییرات پاک می‌شوند.</footer>`;
    const all = $('#all');
    if (all && !all.checked && chosen().length) all.indeterminate = true;
    if (start) {
        window.scrollTo(0, 0);
        main.focus({ preventScroll: true });
    } else if (focus) $(focus)?.focus({ preventScroll: true });
}
function go(name, key = '') {
    if (dlg.open) close();
    if (name !== section) filter = resetFilter();
    section = name;
    current = key;
    selection.clear();
    render('', true);
}
const secondary = btn('close', 'انصراف', '', 'quiet'),
    ok = btn('close', 'بستن', '', 'quiet');
const errors = `<div id="error" role="alert" hidden></div>`;
function journal(j) {
    const draft = !j.id;
    const rows = j.ids.map((id) => a.sales.find((s) => s.id === id));
    modal(
        draft ? 'پیش‌نمایش سند بهای فروش' : 'سند آزمایشی ' + code('JV', j.id),
        `${errors}<div class="summaryline"><span>${fa(rows.length)} حواله · ${d(j.day ?? Math.max(...rows.map((s) => s.day)))} · مبالغ به تومان</span>${pill(draft ? 'پیش‌نمایش' : 'قطعی', 'green')}</div>` +
            table(
                ['مرجع', 'کالا', 'تعداد', 'بهای خروج'],
                rows.map((x) => [
                    ref(x),
                    label(x.item),
                    money(x.qty),
                    money(x.cost),
                ]),
            ) +
            `<h3 class="sub">ثبت حسابداری ${draft ? 'پیشنهادی' : 'انجام‌شده'}</h3>` +
            table(
                ['حساب', 'بدهکار', 'بستانکار'],
                [
                    [
                        '۵۰۰۱ · بهای تمام‌شده کالای فروش‌رفته',
                        money(j.amount),
                        '—',
                    ],
                    ['۱۳۰۱ · موجودی کالای بازرگانی', '—', money(j.amount)],
                ],
            ) +
            `<div class="balanced">${icon('CircleCheck')} سند تراز است · ${money(j.amount)} تومان</div>` +
            callout(
                'این ثبت فقط در دموی جاری انجام می‌شود و موجودی فیزیکی را تغییر نمی‌دهد.',
                'green',
            ),
        draft
            ? secondary +
                  btn('approve', 'تأیید و ثبت آزمایشی', 'Check', 'primary')
            : ok +
                  btn(
                      'section:profit',
                      'مشاهده سود',
                      'ChartNoAxesCombined',
                      'primary',
                  ),
        'wide',
    );
}
function source(id) {
    const e = db.events.find((e) => e.id === id),
        s = a.sales.find((s) => s.id === id),
        r = a.rows.find((x) => x.id === id);
    modal(
        kindName[e.kind] + ' ' + ref(e),
        product(e.item) +
            line('تاریخ', d(e.day)) +
            line(
                'انبار',
                sites[e.wh] +
                    (e.kind === 'transfer' ? ' به ' + sites[e.to] : ''),
            ) +
            line('تعداد', money(e.qty)) +
            (s
                ? line('فاکتور', code('IN', s.invoice)) +
                  line('مشتری', s.customer) +
                  line('فروشنده', s.seller) +
                  line('فروش خالص', money(s.revenue)) +
                  line('سود ناخالص', money(s.profit)) +
                  line('وضعیت', status(s))
                : e.kind === 'buy'
                  ? line('قیمت واحد', money(e.price)) +
                    line('کرایه تخصیصی', money(e.freight || 0)) +
                    line('تخفیف کل', money(e.discount || 0)) +
                    line('مالیات قابل بازیافت، خارج از بها', money(e.tax || 0))
                  : '') +
            line('بهای گردش به تومان', val(r.cost)),
        ok +
            (s?.journal
                ? btn(
                      'journal:' + s.journal.id,
                      'سند حسابداری',
                      'BookOpen',
                      'primary',
                  )
                : r.cost === null
                  ? btn('section:match', 'رفع نقص', 'Scale', 'primary')
                  : s
                    ? btn('price:' + id, 'قیمت‌گذاری', 'Calculator', 'primary')
                    : ''),
    );
}
function num(name, t, v = '') {
    return `<label class="field">${t}<input name="${name}" dir="ltr" inputmode="numeric" autocomplete="off" value="${v}" maxlength="16"></label>`;
}
function formAction(action, text) {
    return secondary + btn(action, text, 'Check', 'primary');
}
function movement(kind = 'buy', prev = {}) {
    moveKind = kind;
    const s = a.stock.find((x) => x.key === current);
    const item = prev.item ?? s?.item ?? 0,
        wh = prev.origin ?? s?.wh ?? 0,
        sale = kind === 'sale',
        transfer = kind === 'transfer';
    const select = (k, t, arr, v) =>
        `<label class="field">${t}${pick(k, t, opts(arr), v)}</label>`;
    modal(
        'ثبت گردش آزمایشی',
        tabs(
            'kind',
            [
                ['buy', 'خرید'],
                ['sale', 'خروج فروش'],
                ['transfer', 'انتقال'],
                ['opening', 'اول دوره'],
            ],
            kind,
        ) +
            `<div class="grid fields move">${select(
                'item',
                'کالا و تنوع',
                products.map((p, i) => label(i)),
                item,
            )}${select('origin', transfer ? 'انبار مبدأ' : 'انبار', sites, wh)}
 ${num('qty', 'تعداد (عدد)', sale ? 5 : 10)}
 ${transfer ? select('toWh', 'انبار مقصد', sites, 1 - wh) : num('price', sale ? 'قیمت فروش واحد' : 'بهای واحد', sale ? 200000 : 140000)}
 ${kind === 'buy' ? num('freight', 'کرایه تخصیصی کل', 0) + num('discount', 'تخفیف کل', 0) + num('tax', 'مالیات قابل بازیافت', 0) : sale ? select('customer', 'مشتری', C.buyers, 0) + select('seller', 'فروشنده', C.sellers, 0) : ''}</div>
 <div id="result" aria-live="polite"></div>${errors}
 ${callout(kind === 'buy' ? 'بهای خرید شامل کرایه و کسر تخفیف است. مالیات قابل بازیافت به بها اضافه نمی‌شود.' : kind === 'opening' ? 'مانده اول آذر فقط برای کالای بدون سابقه در انبار انتخابی ثبت می‌شود.' : transfer ? 'بهای کالا از مبدأ به مقصد منتقل می‌شود و اثری بر سود فروش ندارد.' : 'خروج در ۲۹ آذر ثبت می‌شود. برای قطعی شدن سود، سند بهای خروج را هم تأیید کنید.')}`,
        formAction('saveMove', 'ثبت و مشاهده کاردکس'),
        'wide',
    );
    recalc();
}
const number = (name) => {
    const s = dlg
        .querySelector('[name="' + name + '"]')
        .value.trim()
        .replace(/[۰-۹]/g, (c) => '۰۱۲۳۴۵۶۷۸۹'.indexOf(c))
        .replace(/[٠-٩]/g, (c) => '٠١٢٣٤٥٦٧٨٩'.indexOf(c));
    if (!/^(?:\d+|\d{1,3}(?:[,٬]\d{3})+)$/.test(s))
        throw new Error('مبلغ و تعداد را به صورت عدد صحیح وارد کنید.');
    return Number(s.replace(/[,٬]/g, ''));
};
function entry() {
    const kind = moveKind,
        data = {
            kind,
            wh: +$('#origin').value,
            item: +$('#item').value,
            qty: number('qty'),
        };
    if (kind === 'transfer') data.to = +$('#toWh').value;
    else data.price = number('price');
    if (kind === 'buy')
        for (const k of ['freight', 'discount', 'tax']) data[k] = number(k);
    if (kind === 'sale') {
        data.customer = C.buyers[$('#customer').value];
        data.seller = C.sellers[$('#seller').value];
    }
    return data;
}
function recalc() {
    const hint = $('#result');
    try {
        const copy = structuredClone(db),
            e = C.add(copy, entry()),
            state = C.calculate(copy),
            r = state.rows.find((x) => x.id === e.id);
        hint.innerHTML = `<div class="strip"><div>موجودی فعلی<b>${money(r.before)} عدد</b></div><div>بهای گردش<b>${money(r.cost)} تومان</b></div><div>میانگین پس از ثبت<b>${money(r.avg)}${r.avg === null ? '' : ' تومان'}</b></div></div>`;
    } catch (error) {
        hint.innerHTML = callout(esc(error.message), 'amber');
    }
}

function handle(action) {
    const [k, ...parts] = action.split(':'),
        v = parts.join(':'),
        id = +v;
    switch (k) {
        case 'close':
            close();
            break;
        case 'menu':
            modal('حسابداری انبار', nav(), '', 'nav-modal');
            break;
        case 'guide':
            modal(
                'راهنمای دفتر آزمایشی',
                `<p>همه ارقام ساختگی‌اند و فقط تا بازخوانی همین صفحه باقی می‌مانند.</p>
 <ol><li>کاردکس گارد مشکی را باز کنید. ۱۰۰ عدد اول دوره با بهای ۱۰۰ هزار و ۱۰۰ عدد خرید با بهای ۱۴۰ هزار تومان، میانگین ۱۲۰ هزار تومان می‌دهد.</li>
 <li>برای خروج ۵۰ عدد، روی شماره حواله بزنید و قیمت‌گذاری را انتخاب کنید. سند ۶ میلیون تومانی را پس از بررسی تراز تأیید کنید.</li>
 <li>در گزارش سود، برای فروش ۱۰ میلیون تومانی، سود ۴ میلیون و حاشیه ۴۰٪ نمایش داده می‌شود.</li>
 <li>در تطبیق دفتر، بهای ورودی‌های ناقص را کامل کنید و خروج‌های باقی‌مانده را قیمت‌گذاری کنید.</li></ol>`,
                ok + btn('card:0:0', 'مشاهده مثال گارد', 'BookOpen', 'primary'),
            );
            break;
        case 'reset':
            modal(
                'بازنشانی دفتر نمایشی',
                'همه تغییرات این دمو پاک و نمونه اولیه بازیابی شود؟',
                formAction('doReset', 'بازنشانی'),
            );
            break;
        case 'doReset':
            db = C.sample();
            group = 'item';
            scope = 'all';
            filter = resetFilter();
            go('home');
            toast('نمونه اولیه بازیابی شد.');
            break;
        case 'print':
            window.print();
            break;
        case 'section':
            if (v === 'profit') scope = 'all';
            go(v);
            break;
        case 'allSales':
        case 'posted':
            go('pricing');
            filter.mode = k === 'posted' ? 'done' : 'all';
            render();
            break;
        case 'confirmed':
            scope = 'posted';
            go('profit');
            break;
        case 'card':
            go('stock', v);
            break;
        case 'source':
            source(id);
            break;
        case 'trend':
            modal(
                'ارزش روزانه اقلام قیمت‌دار',
                table(
                    ['پایان روز', 'ارزش به تومان'],
                    Array.from(
                        document.querySelectorAll('[data-point]'),
                        (g) => [
                            businessDay(g.dataset.point),
                            money(+g.dataset.value),
                        ],
                    ),
                ),
                ok,
            );
            break;
        case 'clear':
            filter = resetFilter();
            selection.clear();
            render('[data-action="clear"]');
            break;
        case 'mode':
            filter.mode = v;
            selection.clear();
            render('[data-action="' + action + '"]');
            break;
        case 'group':
            group = v;
            render('[data-action="' + action + '"]');
            break;
        case 'breakdown': {
            const g = breakdown()[id];
            modal(
                'ریز فروش · ' + (group === 'item' ? label(g.id) : groupName(g)),
                table(
                    ['فاکتور', 'کالا', 'فروش', 'بهای خروج', 'سود', 'وضعیت'],
                    g.rows.map((x) => [
                        link('source:' + x.id, code('IN', x.invoice)),
                        label(x.item),
                        money(x.revenue),
                        money(x.cost),
                        money(x.profit),
                        status(x),
                    ]),
                ),
                ok,
                'wide',
            );
            break;
        }
        case 'price':
            filter = resetFilter();
            go('pricing');
            selection.add(id);
            render('[data-id="' + id + '"]');
            break;
        case 'preview': {
            const items = chosen();
            if (!items.length) return;
            preview = items.map((x) => x.id);
            journal({ ids: preview, amount: sum(items, 'cost') });
            break;
        }
        case 'approve': {
            const j = C.post(db, preview);
            preview = [];
            selection.clear();
            filter.mode = 'done';
            render();
            journal(j);
            focusOnClose =
                main.querySelector('[data-action="journal:' + j.id + '"]') ||
                main;
            break;
        }
        case 'journal':
            journal(db.journals.find((j) => j.id === id));
            break;
        case 'resolve': {
            const e = a.missing.find((x) => x.id === id);
            modal(
                'تکمیل بهای ' + kindName[e.kind],
                product(e.item) +
                    line('مرجع', ref(e)) +
                    line('انبار', sites[e.wh]) +
                    line('تعداد', money(e.qty)) +
                    `<div class="correction">${num('price', 'بهای هر واحد به تومان', e.kind === 'opening' ? 49000 : 720000)}</div>${errors}` +
                    callout(
                        'مبلغ پیشنهادی ساختگی است. پس از ثبت، بهای خروج‌های مرتبط دوباره محاسبه می‌شود.',
                    ),
                formAction('fix:' + id, 'ثبت بهای مبنا'),
            );
            break;
        }
        case 'fix':
            C.resolveCost(db, id, number('price'));
            close();
            render('', true);
            toast('بهای مبنا در دمو ثبت شد.');
            break;
        case 'send': {
            const x = db.waiting.find((x) => x.id === id);
            modal(
                'تأیید ارسال آزمایشی',
                product(x.item) +
                    line('فاکتور', code('IN', x.invoice)) +
                    line('مشتری', x.customer) +
                    line('تعداد خروج از ' + sites[x.wh], money(x.qty)) +
                    line('فروش خالص', money(x.price * x.qty)) +
                    errors +
                    callout(
                        'ثبت ارسال، موجودی آزمایشی را کاهش می‌دهد و حواله را برای قیمت‌گذاری آماده می‌کند.',
                    ),
                formAction('dispatch:' + id, 'تأیید ارسال'),
            );
            break;
        }
        case 'dispatch':
            C.dispatch(db, id);
            close();
            render('', true);
            toast('حواله خروج در صف قیمت‌گذاری قرار گرفت.');
            break;
        case 'new':
            movement();
            break;
        case 'kind':
            movement(v, { item: $('#item').value, origin: $('#origin').value });
            dlg.querySelector('[data-action="' + action + '"]').focus();
            break;
        case 'saveMove': {
            const e = C.add(db, entry());
            go('stock', C.keyFor(e.wh, e.item));
            toast('گردش آزمایشی ثبت شد.');
            break;
        }
    }
}
document.addEventListener('click', (e) => {
    const b = e.target.closest('button[data-action]');
    if (!b || b.disabled) return;
    try {
        handle(b.dataset.action);
    } catch (error) {
        if (!dlg.open || !$('#error')) throw error;
        $('#error').textContent = error.message;
        $('#error').hidden = false;
        $('#error').scrollIntoView({ block: 'nearest' });
    }
});
document.addEventListener('input', (e) => {
    if (e.target.id === 'search') {
        filter.q = e.target.value;
        $('#rows').innerHTML = stockRows();
    }
    if (dlg.contains(e.target) && $('#result')) {
        $('#error').hidden = true;
        recalc();
    }
});
document.addEventListener('change', (e) => {
    const { id, value, dataset, checked } = e.target;
    if (dlg.open) return;
    if (['wh', 'cat', 'brand', 'from', 'to'].includes(id)) {
        filter[id] = ['from', 'to'].includes(id) ? +value : value;
        selection.clear();
        render('#' + id);
    } else if (id === 'scope') {
        scope = value;
        render('#scope');
    } else if (id === 'all') {
        selection = new Set(
            checked
                ? filtered()
                      .filter((x) => bucket(x) === 'pending')
                      .map((x) => x.id)
                : [],
        );
        render('#all');
    } else if (dataset.id) {
        if (checked) selection.add(+dataset.id);
        else selection.delete(+dataset.id);
        render('[data-id="' + dataset.id + '"]');
    }
});
main.addEventListener('pointerover', (e) => {
    const el = e.target.closest('[data-point]');
    if (!el) return;
    $('#point').innerHTML =
        businessDay(el.dataset.point) +
        '　<strong>' +
        money(+el.dataset.value) +
        '</strong> تومان';
});
dlg.addEventListener('cancel', (e) => {
    e.preventDefault();
    close();
});
render();

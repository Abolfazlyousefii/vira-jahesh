import {
    CalendarDays,
    ChevronLeft,
    BookOpen,
    Check,
    Printer,
    Search,
    X,
    RotateCcw,
    ArrowLeft,
    ArrowRight,
    Boxes,
    ChartNoAxesCombined,
    Scale,
    Calculator,
    CircleAlert,
    Layers,
    ClipboardList,
    Truck,
    ReceiptText,
    ChartPie,
    Activity,
    CircleCheck,
    Info,
} from 'lucide';
const icons = {
    CalendarDays,
    ChevronLeft,
    BookOpen,
    Check,
    Printer,
    Search,
    X,
    RotateCcw,
    ArrowLeft,
    ArrowRight,
    Boxes,
    ChartNoAxesCombined,
    Scale,
    Calculator,
    CircleAlert,
    Layers,
    ClipboardList,
    Truck,
    ReceiptText,
    ChartPie,
    Activity,
    CircleCheck,
    Info,
};
const root = document.querySelector('#valuation-app');
if (root?.querySelector('#valuation-data')) {
    const $ = (q) => root.querySelector(q),
        main = $('#valuation-main'),
        dlg = $('#valuation-modal');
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
        (
            dlg.querySelector('[autofocus]') ?? dlg.querySelector('button')
        ).focus();
    }
    function close() {
        dlg.close();
        if (focusOnClose?.isConnected)
            focusOnClose.focus({ preventScroll: true });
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
            'مقایسه کاردکس قیمت‌دار با حساب‌های موجودی کالا',
        ],
    };
    const val = (n) => (n === null ? pill('فاقد بها', 'amber') : money(n));
    const pct = (n, r) =>
        r > 0
            ? `<bdi dir="ltr">${new Intl.NumberFormat('fa-IR', { maximumFractionDigits: 1, style: 'percent' }).format(n / r)}</bdi>`
            : '—';
    const small = (s) => `<small>${s}</small>`;
    const link = (action, label) => btn(action, label, '', 'link');
    const status = (x) =>
        x.journal
            ? pill('قطعی', 'green')
            : x.cost === null
              ? pill('نیازمند بررسی', 'rose')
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
    const pick = (id, name, list, v, any = '') =>
        `<select id="${id}" aria-label="${name}">${optionList(any ? [['', any], ...list] : list, v)}</select>`;
    const stats = (cards) =>
        `<div class="metrics">${cards.map(([name, value, ico, color, action, hint]) => `<button class="metric" data-action="${action}"><span class="symbol ${color}">${icon(ico, 22)}</span><span class="metric-txt"><span>${name}</span><strong>${val(value)} <small>تومان</small></strong></span><span class="metric-count">${hint}${icon('ChevronLeft', 14)}</span></button>`).join('')}</div>`;
    const callout = (txt, c = 'blue') =>
        `<div class="notice ${c}">${icon('Info', 17)}<div>${txt}</div></div>`;
    const tabs = (action, items, active) =>
        `<div class="tabs tab-${action}">${items.map(([id, text, count]) => btn(action + ':' + id, text + (count === undefined ? '' : `<span>${fa(count)}</span>`), '', 'tab', `aria-pressed="${active === id}"`)).join('')}</div>`;

    let a,
        section = 'home',
        current = '',
        scope = 'all',
        group = 'item',
        busy = false,
        quote = null,
        filter,
        selection = new Set(),
        limit = 60;
    const urls = root.dataset;
    const resetFilter = () => ({
        q: '',
        cat: '',
        wh: '',
        brand: '',
        mode: 'pending',
        from: a.start,
        to: a.end,
        date: a.end,
    });
    const sum = (list, field) => list.reduce((s, x) => s + x[field], 0);
    const names = {
        buy: 'رسید خرید',
        opening: 'اول دوره',
        sale: 'خروج فروش',
        transfer: 'انتقال داخلی',
        return: 'برگشت از فروش',
        purchase_return: 'برگشت از خرید',
        issue: 'خروج انبار',
        receipt: 'ورود انبار',
        adjustment: 'اصلاح موجودی',
    };
    const ref = (x) => date(x.ref),
        label = (x) => esc([x.name, x.variant].filter(Boolean).join(' · '));
    const product = (x) =>
        `<div class="identity"><span class="avatar a${x.item % 5}">${icon(x.variant ? 'Layers' : 'Boxes', 19)}</span><div><strong>${esc(x.name)}</strong>${small(esc(x.variant) || date(x.sku))}</div></div>`;
    const quantity = (x) => money(x.qty) + ' ' + esc(x.unit);
    const jump = (url, title, cls = 'link') =>
        `<a class="btn ${cls}" href="${esc(url)}">${title}</a>`;
    const journalLink = (id, t = 'مشاهده سند') =>
        jump(urls.journals + '/' + Number(id), t);
    const invoiceLink = (x) =>
        jump(
            urls.invoice.replace('99999999', String(Number(x.sale_id))),
            date(x.invoice),
        );
    const errors = `<div id="error" role="alert" hidden></div>`;
    const cancel = btn('close', 'انصراف', '', 'quiet'),
        ok = btn('close', 'بستن', '', 'quiet');
    const mini = (rows) => rows.map(([t, v]) => line(t, v)).join('');
    const distinct = (key) =>
        [...new Set(a.stock.map((x) => x[key]).filter(Boolean))]
            .sort((x, y) => x.localeCompare(y, 'fa'))
            .map((t) => [t, esc(t)]);
    const warehouse = () =>
        pick(
            'wh',
            'انبار',
            [...new Map(a.stock.map((x) => [x.wh, esc(x.warehouse)]))],
            filter.wh,
            'همه انبارها',
        );
    const results = (list, empty, cols, fn) =>
        table(cols, list.slice(0, limit).map(fn), empty) +
        `<div class="listfoot"><span role="status">${fa(Math.min(limit, list.length))} از ${fa(list.length)} ردیف</span>${list.length > limit ? btn('more', 'نمایش بیشتر', 'ChevronLeft', 'link') : ''}</div>`;
    function install(data) {
        a = data;
        a.sales = a.rows.filter((x) => x.kind === 'sale');
        a.profitRows = [...a.sales, ...(a.corrections || [])];
        a.pending = a.sales.filter((x) => !x.journal && x.cost !== null);
        a.unknown = a.sales.filter((x) => x.cost === null);
        a.exceptions = a.rows.filter((x) => x.exception);
        a.byKey = new Map(a.stock.map((x) => [x.key, x]));
        a.byId = new Map([...a.missing, ...a.rows].map((x) => [x.id, x]));
        filter = resetFilter();
    }
    install(JSON.parse($('#valuation-data').textContent));
    const sourceBtn = (x) =>
        x.refund_journal
            ? journalLink(x.refund_journal, 'سند برگشت')
            : link('source:' + x.id, ref(x));
    function trend() {
        if (
            !a.stock.length ||
            (!a.value && !a.openingValue && !a.rows.some((x) => x.knownDelta))
        )
            return `<div class="empty">${icon('ChartNoAxesCombined', 26)}<p>هنوز گردش قیمت‌داری برای ترسیم نمودار وجود ندارد.</p></div>`;
        const data = a.trend.map((x) => x.value),
            last = data.length - 1,
            high = Math.max(...data),
            low = Math.min(...data),
            unit =
                10 **
                Math.max(
                    0,
                    Math.floor(Math.log10(Math.max(1, high - low))) - 1,
                ),
            bottom = Math.max(
                0,
                Math.floor(low / unit) * unit - (low === high ? 2 * unit : 0),
            ),
            step = Math.max(
                unit,
                Math.ceil((high - bottom) / (4 * unit)) * unit,
            ),
            top = bottom + step * 4;
        const units = [
            [1e12, 'هزار میلیارد'],
            [1e9, 'میلیارد'],
            [1e6, 'میلیون'],
            [1e3, 'هزار'],
            [1, ''],
        ].find(([n]) => high >= n && step * 1000 >= n) || [1, ''];
        const x = (i) => (last ? 30 + (520 * i) / last : 280),
            y = (n) => 158 - (136 * (n - bottom)) / (top - bottom);
        const points = data
            .map((n, i) => (i ? 'L' : 'M') + x(i) + ' ' + y(n))
            .join(' ');
        const ticks = [
            ...new Set([0, 1, 2, 3, 4].map((i) => Math.round((last * i) / 4))),
        ];
        return `<div class="plot"><div class="plot-head"><div class="key"><i></i>ارزش اقلام قیمت‌دار</div><output id="point">${date(a.end)}　<strong>${money(a.value)}</strong> تومان</output></div>
 <svg role="img" aria-label="روند ارزش موجودی قیمت‌دار به ${units[1]} تومان" viewBox="0 0 640 192" dir="ltr">
 <defs><linearGradient id="tint" x1="0" x2="0" y1="0" y2="1"><stop stop-color="#15978a" stop-opacity=".21"/><stop offset="1" stop-color="#15978a" stop-opacity=".015"/></linearGradient></defs>
 ${[0, 1, 2, 3, 4].map((k) => `<path d="M25 ${158 - 34 * k}H563" stroke="#dbe7ed" stroke-dasharray="4 5"/><text x="603" y="${162 - 34 * k}">${fmt.format((bottom + step * k) / units[0])}</text>`).join('')}
 <path d="${points}L${x(last)} 158H${x(0)}Z" fill="url(#tint)"/><path d="${points}" fill="none" stroke="#0a887b" stroke-width="3" stroke-linejoin="round"/>
 ${ticks.map((i) => `<text x="${x(i)}" y="185">${fa(a.trend[i].date.slice(-5))}</text>`).join('')}
 ${data.map((n, i) => `<g data-point="${i}">${!i || i === last || n !== data[i - 1] ? `<circle cx="${x(i)}" cy="${y(n)}" r="4.3" fill="#fff" stroke="#0a887b" stroke-width="2.6"/>` : ''}<rect x="${x(i) - 10}" y="6" width="20" height="155" fill="transparent"/></g>`).join('')}</svg>
 <div class="axis"><span>${fa(data.length)} روز منتهی به ${date(a.end)}</span><span>${units[1]} تومان</span></div></div>`;
    }

    function overview() {
        const task = (act, name, n, i, c) =>
            `<button class="task" data-action="${act}"><span class="avatar ${n ? c : 'green'}">${icon(n ? i : 'CircleCheck')}</span>${name}<b>${fa(n)}</b>${icon('ChevronLeft', 16)}</button>`;
        return (
            stats([
                [
                    'ارزش موجودی قیمت‌دار',
                    a.stock.some((x) => x.value !== null) || !a.stock.length
                        ? a.value
                        : null,
                    'Boxes',
                    'blue',
                    'section:stock',
                    fa(a.stock.filter((x) => x.value !== null).length) +
                        ' ردیف',
                ],
                [
                    'بهای تمام‌شده قطعی',
                    a.profitRows.some((x) => x.journal) || !a.profitRows.length
                        ? a.cogs
                        : null,
                    'ReceiptText',
                    'a2',
                    'posted',
                    fa(a.profitRows.filter((x) => x.journal).length) + ' ردیف',
                ],
                [
                    'سود ناخالص ثبت‌شده',
                    a.profitRows.some((x) => x.journal) || !a.profitRows.length
                        ? a.confirmed
                        : null,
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
 ${task('section:match', 'فروش در انتظار ارسال', a.waiting.length, 'Truck', 'amber')}${a.unknown.length + a.exceptions.length ? task('section:match', 'گردش‌های نیازمند بررسی', a.unknown.length + a.exceptions.length, 'ClipboardList', 'amber') : ''}</div>
 <button class="delta" data-action="section:match"><span>اختلاف دفتر و انبار</span><b>${money(a.gap)} تومان</b>${icon('ChevronLeft', 16)}</button>`,
     link('section:match', 'تطبیق دفتر'),
 )}</div>` +
            panel(
                'آخرین خروج‌های فروش · پیش از برگشت',
                table(
                    [
                        'کالا و تنوع',
                        'حواله / تاریخ',
                        'تعداد',
                        'مبلغ فروش',
                        'بهای خروج',
                        'سود ناخالص',
                        'وضعیت',
                        'کاردکس',
                    ],
                    a.sales
                        .slice(-5)
                        .reverse()
                        .map((x) => [
                            product(x),
                            ref(x) + small(date(x.date)),
                            quantity(x),
                            money(x.revenue),
                            money(x.cost),
                            `<b class="${x.profit < 0 ? 'negative' : 'positive'}">${money(x.profit)}</b>`,
                            status(x),
                            btn(
                                'card:' + x.key,
                                'مشاهده',
                                'ArrowLeft',
                                'link more',
                            ),
                        ]),
                    'در این سال خروج فروشی ثبت نشده است.',
                ),
                link('allSales', 'همه حواله‌ها'),
            )
        );
    }

    const norm = (s) =>
        s
            .toLowerCase()
            .replace(/ي/g, 'ی')
            .replace(/ك/g, 'ک')
            .replace(/[۰-۹]/g, (c) => '۰۱۲۳۴۵۶۷۸۹'.indexOf(c))
            .replace(/[٠-٩]/g, (c) => '٠١٢٣٤٥٦٧٨٩'.indexOf(c))
            .replace(/[\s‌]/g, '');
    function stockRows() {
        const list = a.stock.filter(
            (x) =>
                (!filter.wh || x.wh === Number(filter.wh)) &&
                (!filter.cat || x.category === filter.cat) &&
                (!filter.brand || x.brand === filter.brand) &&
                norm([x.name, x.variant, x.sku, x.brand].join(' ')).includes(
                    norm(filter.q),
                ),
        );
        return (
            results(
                list,
                'کالایی با این مشخصات پیدا نشد.',
                [
                    'کالا / تنوع',
                    'کد کالا',
                    'انبار',
                    'تعداد',
                    'میانگین واحد',
                    'ارزش موجودی',
                    'گردش',
                ],
                (x) => [
                    product(x),
                    date(x.sku),
                    esc(x.warehouse),
                    quantity(x),
                    money(x.avg),
                    `<strong>${val(x.value)}</strong>`,
                    link('card:' + x.key, 'کاردکس'),
                ],
            ) +
            `<div class="bar">ارزش اقلام قیمت‌دار در نتیجه <b>${money(
                sum(
                    list.filter((x) => x.value !== null),
                    'value',
                ),
            )} تومان</b></div>`
        );
    }
    function stock() {
        return panel(
            '',
            `<div class="filters stockfilters"><label class="finder">${icon('Search')}<input type="search" aria-label="جست‌وجوی کالا" placeholder="نام، تنوع یا کد کالا…" id="search" value="${esc(filter.q)}"></label>${warehouse()}${pick('cat', 'دسته‌بندی', distinct('category'), filter.cat, 'همه دسته‌ها')}${pick('brand', 'برند', distinct('brand'), filter.brand, 'همه برندها')}${btn('clear', 'پاک کردن', 'RotateCcw', 'quiet')}</div><div id="rows">${stockRows()}</div>`,
        );
    }
    const strip = (items) =>
        `<div class="strip">${items.map(([t, v]) => `<div>${t}<b>${v}</b></div>`).join('')}</div>`;
    function kardex() {
        const s = a.byKey.get(current),
            rows = a.rows.filter((x) => x.key === current);
        return panel(
            '',
            `<div class="bar">${product(s)}<div>${esc(s.warehouse)}　·　${date(s.sku)}</div>${link('back', 'بازگشت')}</div>` +
                strip([
                    ['مانده اول دوره', money(s.openingQty) + ' ' + esc(s.unit)],
                    ['ارزش اول دوره', val(s.openingValue)],
                    ['موجودی پایان', quantity(s)],
                    ['میانگین هر واحد', money(s.avg)],
                    ['ارزش پایان', val(s.value)],
                ]) +
                results(
                    rows,
                    'گردشی در این سال مالی وجود ندارد.',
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
                    (x) => [
                        date(x.date) + small(sourceBtn(x)),
                        names[x.kind] || 'گردش',
                        x.inward ? money(x.qty) : '—',
                        x.inward ? val(x.cost) : '—',
                        x.inward ? '—' : money(x.qty),
                        x.inward ? '—' : val(x.carryingCost ?? x.cost),
                        money(x.after),
                        money(x.avg),
                        `<b>${val(x.value)}</b>`,
                    ],
                ) +
                `<div class="pad">${callout('برای مشاهده جزئیات و سند مرتبط، شماره مرجع را انتخاب کنید. میانگین واحد برای نمایش گرد شده و باقیمانده در ارزش موجودی حفظ می‌شود.')}</div>`,
        );
    }
    const modes = {
        pending: 'آماده ثبت',
        blocked: 'نیازمند بررسی',
        done: 'قطعی',
        all: 'همه',
    };
    const bucket = (x) =>
        x.journal ? 'done' : x.cost === null ? 'blocked' : 'pending';
    const filtered = () =>
        a.sales
            .filter(
                (x) =>
                    (!filter.wh || x.wh === Number(filter.wh)) &&
                    x.date >= filter.from &&
                    x.date <= filter.to,
            )
            .reverse();
    const chosen = () =>
        filtered().filter(
            (x) => bucket(x) === 'pending' && selection.has(x.id),
        );
    const dateInput = (id, t) =>
        `<label>${t}<input id="${id}" type="text" dir="ltr" aria-label="${t}" maxlength="10" value="${esc(filter[id])}" placeholder="سال/ماه/روز"></label>`;
    function validDate(v) {
        if (!/^\d{4}\/\d{2}\/\d{2}$/.test(v) || v < a.start || v > a.end)
            return false;
        const [year, month, day] = v.split('/').map(Number);
        if (month < 1 || month > 12 || day < 1) return false;
        if (month !== 12 || day !== 30)
            return day <= (month < 7 ? 31 : month < 12 ? 30 : 29);
        const calendar = new Intl.DateTimeFormat('en-US-u-ca-persian', {
            year: 'numeric',
            month: 'numeric',
            day: 'numeric',
            timeZone: 'UTC',
        });
        return [19, 20, 21].some((d) =>
            calendar
                .format(Date.UTC(year + 622, 2, d))
                .startsWith('12/30/' + year),
        );
    }
    const unitCost = (x) =>
        x.cost === null
            ? '—'
            : money(
                  Number(
                      (BigInt(x.cost) * 2n + BigInt(x.qty)) /
                          (BigInt(x.qty) * 2n),
                  ),
              );
    function pricing() {
        const pool = filtered(),
            list = pool.filter(
                (x) => filter.mode === 'all' || filter.mode === bucket(x),
            ),
            active = chosen();
        const available = list
            .slice(0, limit)
            .filter((x) => bucket(x) === 'pending');
        const can = a.access.post;
        const valid =
            validDate(filter.from) &&
            validDate(filter.to) &&
            filter.from <= filter.to;
        return (
            panel(
                '',
                tabs(
                    'mode',
                    Object.entries(modes).map(([k, t]) => [
                        k,
                        t,
                        pool.filter((x) => k === 'all' || bucket(x) === k)
                            .length,
                    ]),
                    filter.mode,
                ) +
                    `<div class="filters datefilters">${warehouse()}${dateInput('from', 'از تاریخ')}${dateInput('to', 'تا تاریخ')}${link('clear', 'پاک کردن فیلتر')}</div>` +
                    (!valid
                        ? callout(
                              'بازه شمسی را به ترتیب و در محدوده ' +
                                  date(a.start) +
                                  ' تا ' +
                                  date(a.end) +
                                  ' وارد کنید.',
                              'rose',
                          )
                        : `${available.length && can ? `<div class="bar pricebar"><label class="tick"><input id="all" type="checkbox" ${active.length === available.length ? 'checked' : ''}>${list.length > limit ? 'انتخاب ردیف‌های نمایان' : 'انتخاب همه'}</label>${dateInput('date', 'تاریخ سند')}<span>${fa(active.length)} ردیف　<b>${money(sum(active, 'cost'))}</b> تومان</span>${btn('preview', 'محاسبه و پیش‌نمایش', 'Calculator', 'primary', active.length && active.length <= 500 ? '' : 'disabled')}</div>${active.length > 500 ? callout('حداکثر ۵۰۰ ردیف را برای هر سند انتخاب کنید.', 'amber') : ''}` : ''}
 ${results(
     list,
     'حواله‌ای در این وضعیت و بازه وجود ندارد.',
     [
         'کالا / تنوع',
         'مرجع / تاریخ',
         'انبار',
         'خروج',
         'بهای واحد',
         'بهای کل',
         'عملیات',
     ],
     (x) => [
         `<div class="tick">${can && bucket(x) === 'pending' ? `<input type="checkbox" data-id="${x.id}" aria-label="انتخاب ${label(x)}" ${selection.has(x.id) ? 'checked' : ''}>` : ''}${product(x)}</div>`,
         sourceBtn(x) + small(date(x.date)),
         esc(x.warehouse),
         quantity(x),
         unitCost(x),
         x.cost === null ? pill('نیازمند بررسی', 'amber') : money(x.cost),
         x.journal
             ? link('journal:' + x.journal, code('JV', x.number))
             : x.cost === null
               ? link('source:' + x.id, 'مشاهده علت')
               : link('card:' + x.key, 'کاردکس'),
     ],
 )}`),
            ) +
            callout(
                can
                    ? 'تأیید، بهای خروج‌های انتخابی را در دفتر ثبت می‌کند. تعداد موجودی تغییر نمی‌کند.'
                    : a.closed
                      ? 'سال مالی بسته است و فقط امکان مشاهده دارید.'
                      : 'دسترسی ثبت قطعی بهای خروج ندارید.',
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
    const groupName = (g) =>
        group === 'item'
            ? product(g.rows[0])
            : group === 'invoice'
              ? invoiceLink(g.rows[0])
              : esc(g.rows[0][group] || 'ثبت نشده');
    function breakdown() {
        const map = new Map();
        for (const x of a.profitRows) {
            if (scope === 'posted' && !x.journal) continue;
            const key =
                group === 'invoice'
                    ? x.sale_id
                    : (x[group + '_id'] ?? x[group]);
            if (!map.has(key))
                map.set(key, {
                    rows: [],
                    cost: 0,
                    revenue: 0,
                    profit: 0,
                    unknown: 0,
                    pending: 0,
                });
            const g = map.get(key);
            g.rows.push(x);
            if (x.cost === null) {
                g.unknown++;
                continue;
            }
            if (!x.journal) g.pending++;
            g.cost += x.cost;
            g.revenue += x.revenue;
            g.profit += x.profit;
        }
        return [...map.values()].sort((a, b) => b.profit - a.profit);
    }
    function profit() {
        const groups = breakdown(),
            rev = sum(groups, 'revenue'),
            gp = sum(groups, 'profit');
        const hasKnown = groups.some((g) => g.rows.length > g.unknown);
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
                    strip([
                        ['فروش با بهای مشخص', money(hasKnown ? rev : null)],
                        [
                            'سود ناخالص ' +
                                (scope === 'all' ? 'با برآورد' : 'قطعی'),
                            money(hasKnown ? gp : null),
                        ],
                        ['حاشیه سود', pct(gp, rev)],
                    ]) +
                    results(
                        groups,
                        'برای این مبنا، خروج فروش قابل گزارش وجود ندارد.',
                        [
                            dimensions[group],
                            'مبلغ فروش',
                            'بهای تمام‌شده',
                            'سود ناخالص',
                            'حاشیه سود',
                            'وضعیت',
                            'اسناد',
                        ],
                        (g, i) => {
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
                                    ? pill(
                                          known ? 'ناقص' : 'نیازمند بررسی',
                                          'rose',
                                      )
                                    : g.pending
                                      ? pill('برآوردی', 'amber')
                                      : pill('قطعی', 'green'),
                                link('breakdown:' + i, 'ریز فروش'),
                            ];
                        },
                    ),
            ) +
            callout(
                `اثر مرجوعی‌های دارای سند در سود منظور شده است. اختلاف قیمت برگشت خرید و هزینه‌های عملیاتی در سود هر فاکتور نیست. ${fa(a.unknown.length)} خروج نیازمند بررسی و ${fa(a.waiting.length)} ردیف ارسال‌نشده در جمع سود نیستند. ${group === 'seller' ? 'مبنای فروشنده، مسئول فعلی فاکتور است.' : ''}`,
            )
        );
    }
    function match() {
        const items = [
            ...a.missing.map((e) => [
                product(e),
                esc(e.reason),
                ref(e),
                esc(e.warehouse),
                quantity(e),
                'نامشخص',
                e.editable && a.access.post
                    ? btn(
                          'resolve:' + e.id,
                          'تکمیل بها',
                          'Calculator',
                          'secondary',
                      )
                    : e.kind === 'buy' && urls.purchases
                      ? jump(urls.purchases + '?year=' + a.year, 'تطبیق خرید')
                      : link('source:' + e.id, 'جزئیات'),
            ]),
            ...a.waiting.map((e) => [
                product(e),
                'فروش تأییدشده بدون خروج',
                invoiceLink(e),
                esc(e.warehouse),
                quantity(e),
                'در انتظار ارسال',
                journalLink(e.sale_journal, 'سند فروش'),
            ]),
            ...a.unknown.map((e) => [
                product(e),
                esc(e.reason),
                ref(e),
                esc(e.warehouse),
                quantity(e),
                money(e.carryingCost),
                link('source:' + e.id, 'جزئیات'),
            ]),
            ...a.pending.map((e) => [
                product(e),
                'خروج بدون سند بها',
                ref(e),
                esc(e.warehouse),
                quantity(e),
                money(e.cost),
                link('price:' + e.id, 'قیمت‌گذاری'),
            ]),
            ...a.exceptions.map((e) => [
                product(e),
                esc(e.exception),
                ref(e),
                esc(e.warehouse),
                quantity(e),
                money(e.cost),
                link('source:' + e.id, 'جزئیات'),
            ]),
        ];
        const open = a.gap || items.length,
            pendingCost = a.pending.reduce(
                (value, x) =>
                    value + BigInt(x.cost) - BigInt(x.returnCost || 0),
                0n,
            ),
            rest = BigInt(a.gap) - pendingCost;
        return (
            `<section class="panel"><div class="bar"><h2>کنترل حساب موجودی کالا</h2>${open ? pill('نیازمند بررسی', 'amber') : pill('برابری مانده‌ها', 'green')}</div>
 ${strip([
     ['مانده دفتر · ' + a.stockCodes.map(fa).join('، '), money(a.book)],
     ['کاردکس قیمت‌دار', money(a.value)],
     ['دفتر منهای کاردکس', money(a.gap)],
 ])}
 <div class="pad">${callout(`بهای خروج آماده ثبت ${money(pendingCost)} تومان است. اختلاف پس از لحاظ این خروج‌ها ${fmt.format(rest)} تومان خواهد بود. ${a.missing.length ? 'اقلام بدون بها در ارزش کاردکس محاسبه نمی‌شوند.' : ''} ${rest ? 'گردش معین‌های موجودی، اسناد دستی و مانده ابتدای دوره را هم بررسی کنید.' : ''}`, open ? 'amber' : 'green')}</div></section>` +
            panel(
                'موارد قابل بررسی',
                results(
                    items,
                    'مورد بازی در گردش‌های این دوره وجود ندارد.',
                    [
                        'کالا و تنوع',
                        'علت',
                        'مرجع',
                        'انبار',
                        'تعداد',
                        'بهای گردش',
                        'اقدام',
                    ],
                    (x) => x,
                ),
                small(fa(items.length) + ' مورد'),
            )
        );
    }

    let previous = null;
    function render(focus = '', start = false) {
        const [, ico, name, desc] = sections[section],
            card = !!current;
        const which = card ? 'کاردکس تعدادی و ریالی' : name;
        const tabLinks = Object.entries(sections)
            .map(([k, [t, i]]) =>
                btn(
                    'section:' + k,
                    t,
                    i,
                    'quiet',
                    k === section ? 'aria-current="page"' : '',
                ),
            )
            .join('');
        const primary =
            section === 'pricing'
                ? btn('section:match', 'تطبیق با دفتر', 'Scale', 'secondary')
                : btn(
                      'section:pricing',
                      'قیمت‌گذاری اسناد',
                      'Calculator',
                      'primary',
                  );
        main.innerHTML = `<div class="heading"><div class="title"><span class="symbol">${icon(card ? 'BookOpen' : ico, 25)}</span><div><h1>${which}</h1><p>${card ? 'گردش و ارزش موجودی به تومان' : desc}</p></div></div><div class="tools">${btn('print', 'چاپ', 'Printer')}${primary}</div></div>
 <div class="valuation-nav"><nav aria-label="بخش‌های ارزش‌گذاری">${tabLinks}</nav>${pick(
     'section',
     'بخش‌های ارزش‌گذاری',
     Object.entries(sections).map(([k, [title]]) => [k, title]),
     section,
 )}<div class="year">${icon('CalendarDays', 16)}${pick(
     'year',
     'سال مالی',
     Object.entries(a.years).map(([id, t]) => [id, esc(t)]),
     a.year,
 )}</div></div>
 <div class="on-paper">ویرا · ${esc(a.years[a.year])} · مبالغ به تومان ${section === 'profit' ? `· ${dimensions[group]} · ${scope === 'all' ? 'قطعی و برآوردی' : 'فقط قطعی'}` : section === 'pricing' ? `· ${date(filter.from)} تا ${date(filter.to)} · ${modes[filter.mode]}` : ''}</div>
 <div class="vbody">${a.closed ? callout('سال مالی بسته است. مانده دفتر پیش از سند اختتامیه نمایش داده می‌شود.') : ''}${card ? kardex() : { home: overview, stock, pricing, profit, match }[section]()}</div>
 <footer>${icon('CalendarDays', 15)} ${date(a.start)} تا ${date(a.end)} · مبالغ به تومان ${['home', 'profit'].includes(section) ? '· سود با احتساب مرجوعی‌های دارای سند' : ''}</footer>`;
        const all = $('#all');
        if (all && !all.checked && chosen().length) all.indeterminate = true;
        if (start) {
            main.closest('.v4-panel-main')?.scrollTo(0, 0);
            window.scrollTo(0, 0);
            main.focus({ preventScroll: true });
        } else if (focus) $(focus)?.focus({ preventScroll: true });
    }
    function go(name, key = '', mode = 'pending') {
        if (dlg.open) close();
        if (key)
            previous = {
                name: section,
                filter: { ...filter },
                limit,
                selection: new Set(selection),
                scroll: main.closest('.v4-panel-main')?.scrollTop || 0,
            };
        if (name !== section || !key) filter = resetFilter();
        if (name === 'pricing') filter.mode = mode;
        section = name;
        current = key;
        limit = 60;
        selection.clear();
        render('', true);
    }
    function journalPreview(plan) {
        const rows = plan.ids.map((id) => a.byId.get(id));
        modal(
            'پیش‌نمایش سند بهای فروش',
            errors +
                line(date(plan.date), fa(rows.length) + ' ردیف · تومان') +
                table(
                    ['مرجع', 'کالا', 'تعداد', 'بهای خروج'],
                    rows.map((x) => [
                        ref(x),
                        label(x),
                        quantity(x),
                        money(x.cost),
                    ]),
                ) +
                `<h3 class="sub">${esc(plan.label)}</h3>` +
                table(
                    ['حساب', 'بدهکار', 'بستانکار'],
                    plan.lines.map((l) => [
                        fa(l.code) + ' · ' + esc(l.name),
                        money(l.debit || null),
                        money(l.credit || null),
                    ]),
                ) +
                `<div class="balanced">${icon('CircleCheck')} سند تراز است · ${money(plan.amount)} تومان${plan.reversed ? ` · برگشت ${money(plan.reversed)} · خالص ${money(plan.net)} تومان` : ''}</div>` +
                callout(
                    'با تأیید، سند قطعی در دفتر این سال ثبت می‌شود. تعداد کالا دوباره کم نمی‌شود. ویرایش یا حذف مستقیم این سند مجاز نیست.',
                    'amber',
                ),
            cancel + btn('approve', 'تأیید و ثبت قطعی', 'Check', 'primary'),
            'wide',
        );
    }
    function journal(id) {
        const list = a.profitRows.filter((x) => x.journal === id);
        if (!list.length) {
            toast('سند بهای انتخابی در این سال یافت نشد.');
            return;
        }
        modal(
            'سند بهای فروش ' + code('JV', list[0].number),
            table(
                ['مرجع', 'کالا و تنوع', 'تعداد', 'بهای ثبت‌شده'],
                list.map((x) => [
                    sourceBtn(x),
                    label(x),
                    quantity(x),
                    money(x.cost),
                ]),
            ) + line('جمع به تومان', money(sum(list, 'cost'))),
            ok + journalLink(id, 'مشاهده سند حسابداری'),
            'wide',
        );
    }
    function source(id) {
        const x = a.byId.get(id);
        const sale = x.kind === 'sale',
            buy = x.kind === 'buy';
        let body =
            product(x) +
            mini([
                ['تاریخ', date(x.date)],
                ['انبار', esc(x.warehouse)],
                ['تعداد', quantity(x)],
            ]);
        if (sale)
            body += mini([
                ['فاکتور', invoiceLink(x)],
                ['مشتری', esc(x.customer || 'مشتری گذری')],
                ['فروشنده', esc(x.seller || 'ثبت نشده')],
                ['مبلغ فروش', money(x.revenue)],
                ['سود ناخالص', money(x.profit)],
                ['وضعیت', status(x)],
            ]);
        if (buy)
            body +=
                line('قیمت واحد رسید', money(x.price)) +
                (x.invoiceUnit != null
                    ? line('قیمت واحد فاکتور', money(x.invoiceUnit)) +
                      line('سهم خالص حمل و تخفیف', money(x.netAdjustment))
                    : '');
        if (x.basis)
            body +=
                line('بهای مبنای هر واحد', money(x.basis)) +
                line('مستند ثبت', esc(x.basisNote));
        body += line('بهای گردش به تومان', val(x.carryingCost ?? x.cost));
        if (x.reason || x.exception)
            body += callout(esc(x.reason || x.exception), 'amber');
        if (x.sale_journal)
            body += line('دفتر', journalLink(x.sale_journal, 'سند درآمد فروش'));
        if (x.purchase_journal)
            body += line('دفتر', journalLink(x.purchase_journal, 'سند خرید'));
        const next =
            x.journal && ['return', 'purchase_return'].includes(x.kind)
                ? journalLink(x.journal, 'سند برگشت')
                : x.journal
                  ? btn(
                        'journal:' + x.journal,
                        'سند بهای فروش',
                        'BookOpen',
                        'primary',
                    )
                  : x.editable && a.access.post
                    ? btn('resolve:' + id, 'تکمیل بها', 'Calculator', 'primary')
                    : buy && urls.purchases
                      ? jump(
                            urls.purchases +
                                '?year=' +
                                a.year +
                                (x.purchase_journal
                                    ? '&journal=' + x.purchase_journal
                                    : ''),
                            'بررسی خرید',
                            'secondary',
                        )
                      : sale && x.cost !== null && a.access.post
                        ? btn(
                              'price:' + id,
                              'قیمت‌گذاری',
                              'Calculator',
                              'primary',
                          )
                        : '';
        modal((names[x.kind] || 'گردش') + ' ' + ref(x), body, ok + next);
    }
    function resolve(id) {
        const x = a.byId.get(id);
        modal(
            'تکمیل بهای مبنا',
            errors +
                product(x) +
                mini([
                    ['مرجع', ref(x)],
                    ['انبار', esc(x.warehouse)],
                    ['تعداد', quantity(x)],
                ]) +
                `<div class="correction">
 <label class="field">بهای هر واحد به تومان<input id="basisPrice" inputmode="numeric" autofocus dir="ltr" maxlength="18"></label>
 <label class="field">مستند یا دلیل تعیین بها<textarea id="basisNote" maxlength="500" rows="2"></textarea></label>
 <div id="basisTotal" aria-live="polite"></div></div>` +
                callout(
                    'این مبلغ فقط مبنای محاسبه کاردکس است. سند افتتاحیه یا خرید ایجاد نمی‌شود. پس از ثبت، مبنا قابل ویرایش نیست.',
                    'amber',
                ),
            cancel +
                btn('confirmBasis:' + id, 'بررسی و ثبت', 'Check', 'primary'),
        );
        $('#basisPrice').oninput = () =>
            ($('#basisTotal').textContent =
                `جمع بها به تومان　${fmt.format(BigInt(x.qty) * BigInt(price() || 0))}`);
    }
    const price = () => {
        const v = norm($('#basisPrice').value);
        return /^(?:\d+|\d{1,3}(?:[,٬]\d{3})+)$/.test(v)
            ? Number(v.replace(/[,٬]/g, ''))
            : 0;
    };
    let basis = null;
    function error(message) {
        let el = dlg.open ? $('#error') : null;
        if (!el) {
            modal('بررسی عملیات', callout(esc(message), 'rose'), ok);
            return;
        }
        el.hidden = false;
        el.textContent = message;
        el.scrollIntoView({ block: 'nearest' });
    }
    async function request(payload) {
        const response = await fetch(
            urls.url + (payload ? '' : '?year=' + a.year),
            {
                method: payload ? 'POST' : 'GET',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN':
                        document.querySelector('[name=csrf-token]').content,
                },
                body: payload
                    ? JSON.stringify({ ...payload, year: a.year })
                    : undefined,
                cache: 'no-store',
            },
        );
        const result = await response.json().catch(() => null);
        if (!response.ok || !result)
            throw new Error(
                (response.status === 422 &&
                    Object.values(result?.errors || {}).flat()[0]) ||
                    {
                        403: 'اجازه این عملیات را ندارید.',
                        419: 'نشست پایان یافته است. صفحه را تازه کنید.',
                        401: 'دوباره وارد ویرا شوید.',
                    }[response.status] ||
                    'پاسخ معتبر دریافت نشد. پیش از تلاش دوباره، دفتر را بررسی کنید.',
            );
        return result;
    }
    async function save(payload) {
        if (busy) return;
        busy = true;
        const target = dlg.open ? dlg : main;
        const opener = document.activeElement;
        target.setAttribute('aria-busy', 'true');
        const controls = [
            ...target.querySelectorAll(
                'button:enabled,input:enabled,select:enabled,textarea:enabled',
            ),
        ];
        controls.forEach((b) => (b.disabled = true));
        const feedback = document.createElement('p');
        feedback.className = 'progress-msg';
        feedback.setAttribute('role', 'status');
        feedback.textContent =
            payload.action === 'preview'
                ? 'در حال بررسی سند…'
                : 'در حال ثبت و به‌روزرسانی…';
        target.prepend(feedback);
        let committed = false;
        try {
            const result = await request(payload);
            if (payload.action === 'preview') {
                quote = result;
                journalPreview(result);
                focusOnClose = opener;
                return;
            }
            committed = true;
            const refreshed = await request();
            if (!refreshed.rows) throw new Error();
            install(refreshed);
            close();
            selection.clear();
            if (result.journal) {
                go('pricing', '', 'done');
                journal(result.journal);
                toast('سند بهای فروش ثبت شد.');
            } else {
                go('match');
                toast('بهای مبنا ثبت و کاردکس به‌روز شد.');
            }
        } catch (e) {
            if (committed) {
                modal(
                    'ثبت انجام شد',
                    callout(
                        'ثبت انجام شد اما تازه‌سازی گزارش ممکن نشد. برای دیدن مانده جدید، صفحه را دوباره بارگیری کنید.',
                        'amber',
                    ),
                    btn('reload', 'تازه‌سازی', 'RotateCcw', 'primary'),
                );
            } else
                error(
                    e instanceof TypeError
                        ? 'ارتباط قطع شد. پیش از تکرار عملیات، وضعیت سند را بررسی کنید.'
                        : e.message,
                );
        } finally {
            busy = false;
            controls.forEach((b) => (b.disabled = false));
            target.removeAttribute('aria-busy');
            feedback.remove();
        }
    }
    function handle(action) {
        const [k, ...parts] = action.split(':'),
            v = parts.join(':'),
            id = Number(v);
        switch (k) {
            case 'close':
                close();
                break;
            case 'reload':
                location.reload();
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
                go('pricing', '', k === 'posted' ? 'done' : 'all');
                break;
            case 'confirmed':
                scope = 'posted';
                go('profit');
                break;
            case 'card':
                go('stock', v);
                break;
            case 'back': {
                const old = current;
                section = previous?.name || 'stock';
                current = '';
                filter = previous?.filter || resetFilter();
                selection = previous?.selection || new Set();
                limit = previous?.limit || 60;
                render('[data-action="card:' + old + '"]');
                main.closest('.v4-panel-main')?.scrollTo(
                    0,
                    previous?.scroll || 0,
                );
                break;
            }
            case 'trend':
                modal(
                    'ارزش روزانه اقلام قیمت‌دار',
                    table(
                        ['پایان روز', 'ارزش به تومان'],
                        a.trend.map((x) => [date(x.date), money(x.value)]),
                    ),
                    ok,
                );
                break;
            case 'source':
                source(id);
                break;
            case 'more':
                limit += 60;
                render('[data-action="more"]');
                break;
            case 'clear':
                filter = resetFilter();
                selection.clear();
                render('[data-action="clear"]');
                break;
            case 'mode':
                filter.mode = v;
                selection.clear();
                limit = 60;
                render('[data-action="' + action + '"]');
                break;
            case 'group':
                group = v;
                limit = 60;
                render('[data-action="' + action + '"]');
                break;
            case 'breakdown': {
                const g = breakdown()[id];
                modal(
                    'ریز فروش · ' +
                        (group === 'item'
                            ? label(g.rows[0])
                            : esc(g.rows[0][group] || 'ثبت نشده')),
                    table(
                        ['فاکتور', 'کالا', 'فروش', 'بهای خروج', 'سود', 'وضعیت'],
                        g.rows.map((x) => [
                            x.refund_journal
                                ? journalLink(
                                      x.refund_journal,
                                      'برگشت ' + date(x.invoice),
                                  )
                                : link('source:' + x.id, date(x.invoice)),
                            label(x),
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
                go('pricing');
                selection.add(id);
                limit = Math.max(
                    60,
                    filtered().findIndex((x) => x.id === id) + 1,
                );
                render('[data-id="' + id + '"]');
                break;
            case 'preview': {
                const ids = chosen().map((x) => x.id);
                if (ids.length)
                    save({ action: 'preview', ids, date: filter.date });
                break;
            }
            case 'approve':
                save({
                    action: 'post',
                    ids: quote.ids,
                    date: quote.date,
                    digest: quote.digest,
                });
                break;
            case 'journal':
                journal(id);
                break;
            case 'resolve':
                resolve(id);
                break;
            case 'confirmBasis': {
                const x = a.byId.get(id),
                    unit = price(),
                    note = $('#basisNote').value.trim();
                if (
                    !Number.isSafeInteger(unit) ||
                    unit < 1 ||
                    unit > 1e12 ||
                    BigInt(unit) * BigInt(x.qty) > 1000000000000n
                ) {
                    error(
                        'بهای مثبت وارد کنید. جمع گردش نباید از یک هزار میلیارد تومان بیشتر باشد.',
                    );
                    return;
                }
                if (!note) {
                    error('مستند یا دلیل تعیین بها را بنویسید.');
                    return;
                }
                basis = { action: 'basis', movement: id, price: unit, note };
                modal(
                    'تأیید بهای مبنا',
                    errors +
                        product(x) +
                        mini([
                            ['مرجع', ref(x)],
                            ['انبار', esc(x.warehouse)],
                            ['تعداد', quantity(x)],
                            ['بهای هر واحد', money(unit)],
                            ['جمع به تومان', money(unit * x.qty)],
                            ['مستند ثبت', esc(note)],
                        ]) +
                        callout(
                            'این ثبت قطعی است. مانده دفتر به‌صورت خودکار تغییر نمی‌کند.',
                            'amber',
                        ),
                    btn('editBasis', 'بازگشت') +
                        btn('basis', 'تأیید نهایی', 'Check', 'primary'),
                );
                break;
            }
            case 'editBasis':
                resolve(basis.movement);
                $('#basisPrice').value = basis.price;
                $('#basisNote').value = basis.note;
                $('#basisPrice').oninput();
                break;
            case 'basis':
                save(basis);
                break;
        }
    }
    root.addEventListener('click', (e) => {
        const b = e.target.closest('button[data-action]');
        if (!b || b.disabled || busy) return;
        handle(b.dataset.action);
    });
    root.addEventListener('input', (e) => {
        if (e.target.id === 'search') {
            filter.q = e.target.value;
            limit = 60;
            $('#rows').innerHTML = stockRows();
        }
        if (e.target.id === 'date') filter.date = norm(e.target.value);
    });
    root.addEventListener('change', (e) => {
        const { id, value, dataset, checked } = e.target;
        if (dlg.open || busy) return;
        if (id === 'section') return handle('section:' + value);
        if (id === 'year') {
            location.assign(urls.url + '?year=' + Number(value));
            return;
        }
        if (['wh', 'cat', 'brand', 'from', 'to'].includes(id)) {
            filter[id] = ['from', 'to'].includes(id) ? norm(value) : value;
            selection.clear();
            limit = 60;
            render('#' + id);
        } else if (id === 'scope') {
            scope = value;
            render('#scope');
        } else if (id === 'all') {
            selection = new Set(
                checked
                    ? filtered()
                          .filter(
                              (x) =>
                                  filter.mode === 'all' ||
                                  filter.mode === bucket(x),
                          )
                          .slice(0, limit)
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
    let screenLimit;
    window.addEventListener('beforeprint', () => {
        if (screenLimit !== undefined || dlg.open) return;
        screenLimit = limit;
        limit = Infinity;
        render();
    });
    window.addEventListener('afterprint', () => {
        if (screenLimit === undefined) return;
        limit = screenLimit;
        screenLimit = undefined;
        render();
    });
    main.addEventListener('pointerover', (e) => {
        const el = e.target.closest('[data-point]');
        if (!el) return;
        const x = a.trend[+el.dataset.point];
        $('#point').innerHTML =
            date(x.date) + '　<strong>' + money(x.value) + '</strong> تومان';
    });
    dlg.addEventListener('cancel', (e) => {
        e.preventDefault();
        if (!busy) close();
    });
    render();
    const selectedJournal = Number(
        new URLSearchParams(location.search).get('journal'),
    );
    if (selectedJournal) {
        go('pricing', '', 'done');
        journal(selectedJournal);
    }
}

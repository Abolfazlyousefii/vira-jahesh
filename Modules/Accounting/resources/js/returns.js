import {
    ArrowRight,
    ArrowLeft,
    Undo2,
    FileCheck2,
    Search,
    PackageCheck,
    ChevronLeft,
    History,
    ListChecks,
    Info,
    X,
    Check,
    BookOpen,
    ReceiptText,
    Landmark,
} from 'lucide';
import {
    icon,
    esc,
    fa,
    money,
    sum,
    num,
    btn,
    link,
    select,
    hint,
    pill,
    table,
} from './finance-view.js';
import { financeRequest } from './finance-request.js';
import { latin } from './collection-math.js';
import {
    quantity,
    returnLimit,
    selectedLines,
    findRows,
} from './return-math.js';

const root = document.querySelector('.returns-workspace');
if (root?.querySelector('#returns-data')) start(root);

function start(root) {
    const $ = (s) => root.querySelector(s),
        main = $('#collection-main'),
        modal = $('#collection-dialog');
    const db = JSON.parse($('#returns-data').textContent),
        sales = db.side === 'sale';
    const { url, back, other, journal } = root.dataset,
        request = financeRequest(url);
    const query = new URLSearchParams(location.search);
    const labels = sales
        ? {
              pending: 'در انتظار سند',
              debt: 'برگشت اعتباری',
              posted: 'اسناد ثبت‌شده',
          }
        : { available: 'رسیدهای خرید', posted: 'سوابق برگشت' };
    const method = {
        cash: 'بازپرداخت نقدی',
        card: 'بازپرداخت کارتی',
        debt: 'کاهش بدهی',
    };
    const rows = sales
        ? db.rows.map((x) => ({ ...x, origin: x.sale }))
        : [
              ...db.invoices.flatMap((x) =>
                  x.receipts
                      .filter((r) => r.lines.some((l) => l.remaining > 0))
                      .map((r) => ({
                          ...x,
                          origin: x.id,
                          status: 'available',
                          receipt: r.number,
                          receipt_id: r.id,
                          warehouse: r.warehouse,
                          lines: r.lines,
                      })),
              ),
              ...db.history.map((x) => ({
                  ...x,
                  origin: x.purchase_id,
                  status: 'posted',
              })),
          ];
    rows.sort((a, b) => b.date.localeCompare(a.date) || b.id - a.id);
    rows.forEach((x, index) => {
        x.index = index;
    });
    const filter = {
        origin: Number(query.get(db.side)) || 0,
        journal: Number(query.get('journal')) || 0,
        q: '',
        mode: null,
    };
    const subset = (mode) => findRows(rows, { ...filter, mode, q: '' });
    filter.mode = filter.journal
        ? 'posted'
        : Object.hasOwn(labels, query.get('mode'))
          ? query.get('mode')
          : Object.keys(labels).find((m) => subset(m).length) ||
            Object.keys(labels)[0];
    const journalLink = (id, label = 'مشاهدهٔ سند') =>
        link(journal.replace('_id_', Number(id)), label, BookOpen);
    const originLink = (x) =>
        link(
            sales
                ? root.dataset.sale.replace('_id_', x.sale)
                : back + '&invoice=' + x.origin,
            'اصل فاکتور',
            ReceiptText,
        );
    const pair = (title, value) =>
        `<div><span>${title}</span><b>${value}</b></div>`;
    const ident = (name, sub) =>
        `<strong>${esc(name)}</strong><small>${sub}</small>`;
    let limit = 50,
        opener,
        active,
        quote,
        input,
        token,
        busy = false;
    const metric = (mode, title, value, unit, svg, color) =>
        `<button class="metric" data-action="mode:${mode}"><span class="symbol ${color}">${icon(svg, 21)}</span><span class="metric-txt"><span>${title}</span><strong>${money(value)} <small>${unit}</small></strong></span>${icon(ChevronLeft, 15)}</button>`;
    function render() {
        const posted = subset('posted');
        const metrics = sales
            ? metric(
                  'pending',
                  'نیازمند صدور سند',
                  subset('pending').length,
                  'مرجوعی',
                  ListChecks,
                  'amber',
              ) +
              metric(
                  'debt',
                  'قابل برگشت اعتباری',
                  subset('debt').length,
                  'ردیف فروش',
                  ReceiptText,
                  'blue',
              )
            : metric(
                  'available',
                  'دارای ماندهٔ برگشت',
                  subset('available').length,
                  'رسید خرید',
                  PackageCheck,
                  'blue',
              ) +
              metric(
                  'posted',
                  'برگشت ثبت‌شده',
                  posted.length,
                  'سند',
                  FileCheck2,
                  'violet',
              );
        main.innerHTML = `<div class="heading"><div class="title"><span class="symbol">${icon(Undo2, 24)}</span><div><h1>برگشت از ${sales ? 'فروش' : 'خرید'}</h1><p>${sales ? 'تطبیق بازپرداخت و اصلاح بدهی مشتری' : 'مرجوعی بر اساس رسید انبار و فاکتور تأمین‌کننده'}</p></div></div>
        <div class="tools">${other ? `<a class="btn" href="${esc(other)}">${icon(History)}برگشت از ${sales ? 'خرید' : 'فروش'}</a>` : ''}<a class="btn" href="${esc(back)}">${sales ? 'مطالبات فروش' : 'فاکتورهای خرید'}${icon(ArrowLeft)}</a></div></div>
        <div class="metrics">${metrics}${metric('posted', 'مبلغ برگشت قطعی', sum(posted, sales ? 'amount' : 'total'), 'تومان', Landmark, 'green')}</div>
        <section class="panel"><div class="tabs">${Object.entries(labels)
            .map(([m, title]) =>
                btn(
                    'mode:' + m,
                    title + `<span>${fa(subset(m).length)}</span>`,
                    null,
                    'tab',
                    `aria-pressed="${filter.mode === m}"`,
                ),
            )
            .join('')}</div>
        <div class="filters"><label class="finder">${icon(Search)}<input type="search" id="search" maxlength="100" placeholder="فاکتور، ${sales ? 'مشتری' : 'رسید، تأمین‌کننده'} یا کالا…" aria-label="جست‌وجو در مرجوعی‌ها" value="${esc(filter.q)}"></label>
        ${select('year', sales ? 'سال مالی مرجوعی' : 'سال فاکتور خرید', db.years, db.year)}${filter.origin || filter.journal ? btn('clear', filter.journal ? 'حذف فیلتر سند' : 'همهٔ فاکتورها', X, 'link') : ''}<span class="unit">مبالغ به تومان</span></div>
        <div id="results"></div></section><footer>${icon(Info, 16)}${sales ? 'برای فروش نقدی یا کارتی، ابتدا تحویل کالا و بازپرداخت را در فاکتور فروش ثبت کنید.' : 'سال انتخابی مربوط به اصل خرید است. ثبت برگشت با تاریخ امروز و در دورهٔ باز انجام می‌شود.'}</footer>`;
        list();
    }
    function list() {
        const mode = filter.mode,
            posted = mode === 'posted',
            debt = mode === 'debt',
            records = findRows(rows, filter);
        const headers = sales
            ? [
                  'مشتری / فاکتور',
                  'کالا / کد',
                  debt ? 'سقف تعداد' : 'تعداد',
                  debt ? 'فی واحد' : 'مبلغ برگشت',
                  debt ? 'طلب باز' : 'روش اصلاح',
                  ...(!debt ? [posted ? 'تاریخ سند' : 'تاریخ برگشت'] : []),
                  'عملیات',
              ]
            : [
                  'تأمین‌کننده / فاکتور',
                  'رسید / انبار',
                  posted ? 'شماره برگشت' : 'اقلام رسید',
                  posted ? 'مبلغ برگشت' : 'مانده پرداخت',
                  posted ? 'تاریخ برگشت' : 'تاریخ خرید',
                  'عملیات',
              ];
        const result = records.slice(0, limit).map((x) => {
            const first = ident(x.customer || x.supplier, num(x.invoice)),
                allowed = debt
                    ? db.canDebt
                    : sales
                      ? db.canRefund
                      : db.canWrite;
            const canReturn = sales || x.lines.some((l) => returnLimit(l) > 0);
            const action = btn(
                'open:' + x.index,
                posted || !allowed || !canReturn
                    ? 'جزئیات'
                    : debt
                      ? 'مرجوع کردن'
                      : sales
                        ? 'صدور سند'
                        : 'ثبت برگشت',
                null,
                posted || !allowed || !canReturn ? 'link' : 'soft',
            );
            return sales
                ? [
                      first,
                      ident(x.product, num(x.sku)),
                      num(x.quantity),
                      money(debt ? x.price : x.amount),
                      debt
                          ? money(x.open)
                          : pill(
                                method[x.method],
                                x.method === 'debt' ? 'blue' : 'green',
                            ),
                      ...(!debt ? [num(x.date)] : []),
                      action,
                  ]
                : [
                      first,
                      ident(x.receipt, esc(x.warehouse)),
                      posted
                          ? num(x.number)
                          : ident(
                                fa(x.lines.length) + ' ردیف',
                                canReturn ? '' : 'موجودی آزاد کافی نیست',
                            ),
                      posted
                          ? money(x.total)
                          : x.credit
                            ? `${money(x.credit)}<small>طلب از تأمین‌کننده</small>`
                            : money(x.open),
                      num(x.date),
                      action,
                  ];
        });
        const note = debt
            ? 'فقط اقلام ارسال‌شده با ماندهٔ قابل دریافت نمایش داده می‌شوند. سقف هر ردیف جداگانه محاسبه شده است.'
            : mode === 'pending'
              ? 'کالا و بازپرداخت قبلاً ثبت شده‌اند. در این صف فقط سند اصلاحی صادر می‌شود.'
              : '';
        const empty = filter.q
            ? 'نتیجه‌ای برای این جست‌وجو پیدا نشد.'
            : {
                  pending: 'مرجوعی منتظر صدور سند ندارید.',
                  posted: 'سند برگشتی در این محدوده ثبت نشده است.',
                  debt: 'قلم اعتباری قابل برگشت در این محدوده وجود ندارد.',
                  available:
                      'رسید دارای ماندهٔ برگشت در این محدوده وجود ندارد.',
              }[mode];
        $('#results').innerHTML =
            `${note ? hint(note) : ''}${table(headers, result, empty)}<div class="listfoot"><span role="status">${fa(records.length)} مورد</span>${records.length > limit ? btn('more', 'نمایش بیشتر', null, 'link') : ''}${posted || mode === 'pending' ? `<span>جمع برگشت　<b>${money(sum(records, sales ? 'amount' : 'total'))}</b> تومان</span>` : ''}</div>`;
    }
    function show(title, body, foot) {
        if (!modal.open) opener = document.activeElement;
        modal.className = 'wide';
        modal.innerHTML = `<div class="bar"><h2 id="modal-title" tabindex="-1">${title}</h2>${btn('close', '', X, 'quiet square', 'aria-label="بستن"')}</div>
        <div class="modalbody"><div id="error" role="alert" hidden tabindex="-1"></div>${body}</div><div class="bar end">${foot}</div>`;
        if (!modal.open) modal.showModal();
        modal.scrollTop = 0;
        (modal.querySelector('[autofocus]') || $('#modal-title')).focus({
            preventScroll: true,
        });
    }
    function error(message) {
        const el = $('#error');
        el.hidden = false;
        el.textContent = message;
        el.focus();
    }
    const heading = (x) =>
        `<div class="pair"><b>${esc(x.customer || x.supplier)}</b><span>فاکتور ${num(x.invoice)}${sales ? '' : ` · رسید ${num(x.receipt)} · ${esc(x.warehouse)}`}</span></div>`;
    function summary(x) {
        if (sales)
            return `<div class="summary">${pair('کالا', esc(x.product))}${pair('تعداد', fa(x.quantity))}${pair('روش', method[x.method])}${pair('مبلغ برگشت', money(x.amount))}</div>`;
        return `<div class="summary">${pair('مبلغ برگشت', money(x.total))}${pair('بهای انبار', money(x.cost))}${pair('مالیات', money(x.tax))}${pair('اختلاف بها', money(x.variance))}</div>`;
    }
    function detail(x) {
        const posted = x.status === 'posted';
        const body = sales
            ? summary(x)
            : table(
                  [
                      'کالا / کد',
                      'تعداد',
                      posted ? 'مبلغ برگشت' : 'باقی‌مانده',
                      posted ? 'مالیات' : 'آزاد',
                  ],
                  x.lines.map((l) => [
                      ident(l.name, num(l.sku)),
                      fa(l.qty),
                      posted ? money(l.total) : fa(l.remaining),
                      posted ? money(l.tax) : fa(l.free),
                  ]),
              ) + (posted ? summary(x) : '');
        show(
            posted ? 'مرجوعی ثبت‌شده · ' + num(x.date) : 'جزئیات فاکتور',
            heading(x) +
                body +
                (x.reason
                    ? hint(
                          esc(x.reason) +
                              (x.reference ? ' · ' + esc(x.reference) : ''),
                      )
                    : '') +
                (posted
                    ? ''
                    : hint(
                          !sales && !x.lines.some((l) => returnLimit(l) > 0)
                              ? 'موجودی آزاد این رسید برای برگشت کافی نیست.'
                              : 'دسترسی ثبت این مرجوعی را ندارید.',
                          'amber',
                      )),
            originLink(x) +
                (posted
                    ? journalLink(
                          x.journal,
                          sales ? 'سند ' + fa(x.number) : 'مشاهدهٔ سند',
                      )
                    : '') +
                btn('close', 'بستن'),
        );
    }
    function editor() {
        const x = active,
            debt = x.status === 'debt',
            card = x.method === 'card';
        if (
            x.status === 'posted' ||
            !(sales
                ? debt
                    ? db.canDebt
                    : db.canRefund
                : db.canWrite && x.lines.some((l) => returnLimit(l) > 0))
        )
            return detail(x);
        const reason = `<label class="full">دلیل برگشت<input required id="reason" maxlength="${sales ? 255 : 500}" placeholder="دلیل مرجوعی را وارد کنید" value="${esc(input?.reason)}"></label>`;
        const reference = `<label>${card ? 'کد پیگیری بازپرداخت' : 'شماره مرجع (اختیاری)'}<input id="reference" maxlength="${sales ? 100 : 64}" value="${esc(input?.reference)}" ${card ? 'required' : ''}></label>`;
        let body = heading(x);
        if (sales) {
            body += debt
                ? `<div class="summary">${pair('کالا', esc(x.product))}${pair('فی واحد', money(x.price))}${pair('طلب باز', money(x.open))}${pair('سقف برگشت', fa(x.quantity))}</div>`
                : summary(x) + hint(esc(x.reason));
            body += `<div class="return-fields"><label>تاریخ سند<input id="date" dir="ltr" value="${esc(input?.date || db.today)}" ${debt ? 'readonly' : 'required'}></label>${debt ? `<label>تعداد برگشتی<input id="quantity" inputmode="numeric" dir="ltr" value="${esc(input?.quantity ?? 1)}" required autofocus maxlength="7"></label>${reason}` : card ? `<label>حساب بانکی${select('bank', 'حساب بانکی', { '': 'انتخاب حساب', ...db.banks }, input?.bank)}</label>${reference}` : ''}</div>`;
            body += debt
                ? hint(
                      'کالا به انبار فاکتور برمی‌گردد و بدهی مشتری کاهش می‌یابد. پرداخت نقدی انجام نمی‌شود.',
                  )
                : hint(
                      'این عملیات فقط ثبت حسابداری بازپرداخت انجام‌شده است. موجودی و پرداخت تکرار نمی‌شوند.',
                  );
        } else {
            body += table(
                [
                    'کالا / کد',
                    'دریافت',
                    'برگشتی',
                    'آزاد',
                    'سقف برگشت',
                    'تعداد برگشت',
                ],
                x.lines.map((l) => {
                    const max = returnLimit(l);
                    const qty = input?.lines.find(
                        (r) => r.product === l.product,
                    )?.qty;
                    return [
                        ident(l.name, num(l.sku)),
                        fa(l.qty),
                        fa(l.returned),
                        fa(l.free),
                        fa(max),
                        `<input data-qty dir="ltr" inputmode="numeric" maxlength="10" aria-label="تعداد برگشت ${esc(l.name)}" placeholder="۰" value="${qty || ''}" ${max ? '' : 'disabled'}>`,
                    ];
                }),
            );
            body +=
                `<div class="return-fields"><label>تاریخ برگشت<input dir="ltr" readonly value="${esc(db.today)}"></label>${reference}${reason}</div>` +
                hint(
                    'فقط اقلام دارای تعداد از همین انبار خارج می‌شوند. سهم تخفیف، کرایه و مالیات در پیش‌نمایش محاسبه می‌شود.',
                );
        }
        show(
            debt
                ? 'برگشت اعتباری'
                : sales
                  ? 'صدور سند بازپرداخت'
                  : 'برگشت به تأمین‌کننده',
            body,
            originLink(x) +
                btn('close', 'انصراف') +
                btn('preview', 'پیش‌نمایش سند', ArrowLeft, 'primary'),
        );
    }
    function readForm() {
        const x = active,
            reason = $('#reason')?.value.trim(),
            date = latin($('#date')?.value).trim(),
            reference = $('#reference')?.value.trim();
        if (!sales) {
            const lines = selectedLines(
                x.lines,
                [...modal.querySelectorAll('[data-qty]')].map((el) => el.value),
            );
            if (!lines)
                throw Error(
                    'برای حداقل یک کالا تعداد صحیح و در محدودهٔ سقف برگشت وارد کنید.',
                );
            if (!reason) throw Error('دلیل برگشت را وارد کنید.');
            return {
                purchase_id: x.id,
                receipt_id: x.receipt_id,
                reason,
                reference,
                lines,
            };
        }
        if (x.status === 'debt') {
            const qty = quantity($('#quantity').value, x.quantity);
            if (!qty)
                throw Error(
                    'تعداد برگشت باید بین ۱ و ' + fa(x.quantity) + ' باشد.',
                );
            if (!reason) throw Error('دلیل برگشت را وارد کنید.');
            return { item_id: x.item, quantity: qty, reason, date };
        }
        if (x.method === 'card') {
            const bank = Number($('#bank').value);
            if (!bank || !reference)
                throw Error('حساب بانکی و کد پیگیری را وارد کنید.');
            return { return_id: x.id, date, bank, reference };
        }
        return { return_id: x.id, date };
    }
    function review() {
        const x = active,
            d = quote,
            debt = x.status === 'debt';
        const note = debt
            ? 'کالا به انبار برمی‌گردد و بدهی مشتری کاهش می‌یابد.'
            : sales
              ? 'بازپرداخت و ورود کالا قبلاً ثبت شده‌اند. فقط سند اصلاحی صادر می‌شود.'
              : 'کالا از انبار خارج و سند اصلاحی خرید ثبت می‌شود. وجهی دریافت نمی‌شود.';
        const items = sales
            ? esc(x.product) + ' · تعداد ' + fa(input.quantity ?? x.quantity)
            : input.lines
                  .map(
                      (l) =>
                          esc(
                              x.lines.find((item) => item.product === l.product)
                                  .name,
                          ) +
                          ' × ' +
                          fa(l.qty),
                  )
                  .join('، ');
        const sideEffect = sales
            ? debt
                ? pair('طلب پس از برگشت', money(x.open - d.amount))
                : pair('روش', method[x.method])
            : pair('مالیات', money(d.tax)) +
              pair('اختلاف بها', money(d.variance)) +
              (d.credit
                  ? pair('طلب از تأمین‌کننده', money(d.credit))
                  : pair('مانده پرداخت', money(d.open)));
        show(
            'تأیید سند اصلاحی · ' + num(d.date),
            heading(x) +
                `<div class="return-items">${items}</div><div class="summary">${pair('مبلغ برگشت', money(d.amount))}${sideEffect}</div>` +
                '<div class="return-posting">' +
                table(
                    ['حساب', 'بدهکار', 'بستانکار'],
                    d.lines.map((l) => [
                        num(l.code) +
                            ' · ' +
                            esc(l.name) +
                            (l.detail ? `<small>${esc(l.detail)}</small>` : ''),
                        l.debit ? money(l.debit) : '—',
                        l.credit ? money(l.credit) : '—',
                    ]),
                ) +
                `</div><div class="pair"><b>جمع سند · تومان</b><span>بدهکار ${money(sum(d.lines, 'debit'))}　 بستانکار ${money(sum(d.lines, 'credit'))}</span></div>` +
                hint(
                    note + ' این سند به‌تنهایی قابل معکوس کردن نیست.',
                    'amber',
                ),
            btn('edit', 'ویرایش', ArrowRight) +
                btn('post', 'تأیید و ثبت قطعی', Check, 'primary'),
        );
    }
    async function submit(post) {
        if (busy) return;
        const button = modal.querySelector(
            '[data-action="' + (post ? 'post' : 'preview') + '"]',
        );
        const text = button.innerHTML;
        try {
            if (!post) input = readForm();
            busy = true;
            modal.setAttribute('aria-busy', 'true');
            button.disabled = true;
            button.textContent = post ? 'در حال ثبت…' : 'در حال بررسی…';
            if (!post) {
                quote = await request({ ...input, action: 'preview' });
                token = crypto.randomUUID();
                review();
                return;
            }
            const result = await request({
                ...input,
                action: 'post',
                token,
                digest: quote.digest,
            });
            // Never make a second posting dependent on refreshing the directory.
            const destination = new URL(url, location.origin);
            destination.searchParams.set('year', result.year || db.year);
            destination.searchParams.set('journal', result.journal);
            location.replace(destination);
        } catch (e) {
            error(e.message);
        } finally {
            busy = false;
            modal.removeAttribute('aria-busy');
            button.disabled = false;
            button.innerHTML = text;
        }
    }
    function close() {
        if (busy) return;
        modal.close();
        modal.innerHTML = '';
        (opener?.isConnected ? opener : main).focus({ preventScroll: true });
    }
    modal.addEventListener('cancel', (e) => {
        e.preventDefault();
        close();
    });
    root.addEventListener('input', (e) => {
        if (modal.open && $('#error')) $('#error').hidden = true;
        if (e.target.id === 'search') {
            filter.q = e.target.value;
            limit = 50;
            list();
        }
    });
    root.addEventListener('change', (e) => {
        if (modal.open && $('#error')) $('#error').hidden = true;
        if (e.target.id === 'year')
            location.assign(url + '?year=' + Number(e.target.value));
    });
    root.addEventListener('click', (e) => {
        const el = e.target.closest('[data-action]');
        if (!el || busy) return;
        const [action, value] = el.dataset.action.split(':');
        if (action === 'open') {
            active = rows[Number(value)];
            input = quote = token = null;
            editor();
        } else if (action === 'mode' || action === 'clear') {
            if (action === 'clear') filter.origin = filter.journal = 0;
            else {
                filter.mode = value;
                filter.journal = 0;
            }
            filter.q = '';
            limit = 50;
            const next = new URL(url, location.origin);
            next.searchParams.set('year', db.year);
            next.searchParams.set('mode', filter.mode);
            if (filter.origin) next.searchParams.set(db.side, filter.origin);
            history.replaceState(null, '', next);
            render();
            $('.tab[aria-pressed=true]').focus({ preventScroll: true });
        } else if (action === 'more') {
            limit += 50;
            list();
            ($('#results [data-action="more"]') || $('#results button'))?.focus(
                { preventScroll: true },
            );
        } else if (action === 'close') close();
        else if (action === 'edit') editor();
        else if (action === 'preview' || action === 'post')
            submit(action === 'post');
    });
    render();
    if (filter.journal && subset('posted').length === 1)
        detail(subset('posted')[0]);
}

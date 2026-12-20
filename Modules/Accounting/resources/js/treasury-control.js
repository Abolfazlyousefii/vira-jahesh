import {
    ArrowLeft,
    Landmark,
    CalendarRange,
    Printer,
    Sheet,
    Search,
    Upload,
    CreditCard,
    ListChecks,
    CircleCheck,
    Undo2,
    ArrowDownLeft,
    ArrowUpRight,
    BookOpen,
    FileDown,
    X,
    Check,
    Plus,
    Wallet,
    Clock,
    Info,
    ChevronLeft,
} from 'lucide';
import {
    icon,
    esc,
    fa,
    money,
    num,
    btn,
    link,
    select,
    hint,
    pill,
    table,
    sum,
} from './finance-view.js';
import { financeRequest } from './finance-request.js';
import { latin } from './collection-math.js';
import { lookup, filterLines, matchState } from './treasury-control-math.js';

const root = document.querySelector('.treasury-control');

const value = (n) => `<b class="${n < 0 ? 'negative' : ''}">${money(n)}</b>`;
const flow = (n) =>
    `<span class="${n < 0 ? 'negative' : 'positive'}">${icon(n < 0 ? ArrowUpRight : ArrowDownLeft, 16)} ${money(Math.abs(n))}</span>`;
const ident = (name, sub) =>
    `<strong>${esc(name)}</strong><small>${esc(sub)}</small>`;
const pair = (title, v) => `<div><span>${title}</span><b>${v}</b></div>`;
const nav = (href, label, i) =>
    `<a class="btn" href="${esc(href)}">${icon(i)}${label}</a>`;
const metric = (title, n, i, color, note) =>
    `<div class="metric"><span class="symbol ${color}">${icon(i, 21)}</span><div class="metric-txt"><span>${title}</span><strong>${value(n)} <small>تومان</small></strong></div><small class="metric-count">${note}</small></div>`;
const search = (id, label, q = '') =>
    `<label class="finder">${icon(Search)}<input type="search" id="${id}" aria-label="${label}" placeholder="${label}…" maxlength="120" value="${esc(q)}"></label>`;
const primary = (k, title, i = Check, attrs = '') =>
    btn(k, title, i, 'primary', attrs);
const status = (text, color = 'blue') => pill(text, color);
const closeBtn = btn('close', 'انصراف', null, '');
const details = (x) =>
    ident(
        x.description || 'بدون شرح',
        x.reference ? 'پیگیری ' + x.reference : '',
    );
const planHeader = (x) => ident(x.title, x.reason);
const statementHead = 'تاریخ,واریز,برداشت,شماره پیگیری,شرح';

function start(root) {
    const $ = (s) => root.querySelector(s),
        main = $('#collection-main'),
        modal = $('#collection-dialog');
    const { side, url, back, other, journal, title, cheques } = root.dataset,
        bank = side === 'reconcile',
        request = financeRequest(url);
    let db = JSON.parse($('#control-data').textContent),
        mode = bank ? 'open' : 'due',
        query = '',
        kind = '',
        limit = 50,
        busy = false,
        opener,
        token,
        chosen,
        selected,
        draft,
        preview,
        confirmAction,
        notice = '';
    const journalLink = (x) =>
        link(
            journal.replace('_id_', x.journal),
            'سند ' + fa(x.number),
            BookOpen,
        );
    const params = () =>
        new URLSearchParams(
            bank
                ? { year: db.year, fund: db.fund }
                : { year: db.year, days: db.days },
        );
    const account = () => db.funds.find((x) => x.key === db.fund);
    const batch = (id) => db.batches.find((x) => x.id === id);
    const dataRows = () =>
        bank
            ? {
                  open: db.rows.filter((x) => !x.match),
                  ledger: db.lines.filter((x) => !x.match),
                  matched: db.matches.filter((x) => !x.undone),
                  batches: db.batches,
                  history: db.matches.filter((x) => x.undone),
              }
            : {
                  due: db.rows.filter((x) => !x.overdue),
                  late: db.rows.filter((x) => x.overdue),
                  daily: db.daily,
                  history: db.history,
              };
    const labels = bank
        ? {
              open: 'باز در صورت‌حساب',
              ledger: 'باز در دفتر',
              matched: 'تطبیق‌شده',
              batches: 'ورودی‌ها',
              history: 'تطبیق‌های لغوشده',
          }
        : {
              due: 'سررسیدها',
              late: 'معوق',
              daily: 'مانده روزانه',
              history: 'سوابق برنامه',
          };
    function heading() {
        const primaryAction = bank
            ? db.writable && db.fund
                ? primary('import', 'ورود صورت‌حساب', Upload)
                : ''
            : db.canWrite
              ? primary('create', 'برنامه جدید', Plus)
              : '';
        return `<div class="heading"><div class="title"><span class="symbol">${icon(bank ? Landmark : CalendarRange, 23)}</span><div><h1>${title}</h1><p>${bank ? 'گردش‌های قطعیِ تفصیلی انتخاب‌شده در این سال مالی' : `از ${num(db.today)} تا ${num(db.until)} · ${esc(db.years[db.year])}`}</p></div></div>
  <div class="tools">${nav(back, 'خزانه‌داری', ArrowLeft)}${nav(other, bank ? 'برنامه نقدینگی' : 'مغایرت‌گیری', bank ? CalendarRange : ListChecks)}${primaryAction}</div></div>${notice ? `<div role="status" class="bk-success">${icon(CircleCheck)}${esc(notice)}</div>` : ''}`;
    }
    function summary() {
        if (bank) {
            const fund = account(),
                rows = dataRows();
            const gap = sum(rows.open, 'amount') - sum(rows.ledger, 'amount');
            const diff = db.rows.length
                ? `<div class="bk-delta"><span>خالص صورت‌حساب منهای دفتر</span>${value(gap)} تومان <small>${rows.open.length + rows.ledger.length ? 'فقط گردش‌های واردشده و دفتر این حساب، بدون افتتاحیه' : 'همهٔ ردیف‌های موجود تطبیق شده‌اند'}</small></div>`
                : '';
            return `<div class="metrics">${metric('ماندهٔ دفتر تا امروز', fund.balance, fund.method === 'bank' ? Landmark : CreditCard, 'blue', '') + metric('خالص باز در صورت‌حساب', sum(rows.open, 'amount'), Clock, 'amber', fa(rows.open.length) + ' ردیف') + metric('خالص باز در دفتر', sum(rows.ledger, 'amount'), BookOpen, 'violet', fa(rows.ledger.length) + ' ردیف')}</div>${diff}`;
        }
        return `<div class="metrics">${metric('صندوق و بانک تا امروز', db.opening, Wallet, 'blue', '') + metric('خالص جریان پیش‌بینی‌شده', db.incoming - db.outgoing, CalendarRange, 'violet', fa(db.days) + ' روز') + metric('ماندهٔ پایان بازه', db.closing, Landmark, db.closing < 0 ? 'rose' : 'green', '')}</div>
  <div class="bk-forecast"><span>${icon(ArrowDownLeft)} ورود ${value(db.incoming)}</span><span>${icon(ArrowUpRight)} خروج ${value(db.outgoing)}</span><span>${icon(CreditCard)} در راه کارت‌خوان ${value(db.terminal)}</span>${btn('balances', 'ریز پیش‌بینی', ChevronLeft, 'link')}</div>
  ${db.shortage ? hint(`بیشترین کسری ${value(db.shortage)} تومان در ${num(db.opening === -db.shortage ? db.today : db.daily.find((x) => x.balance === -db.shortage)?.date)} پیش‌بینی می‌شود. ${btn('tab:daily', 'بررسی روزها', null, 'link')}`, 'amber') : ''}
  ${db.message ? hint(esc(db.message), 'amber') : ''}${db.canCheques ? '' : hint('به دفتر چک دسترسی ندارید. پیش‌بینی فقط برنامه‌های دستی را در بر می‌گیرد.', 'amber')}`;
    }
    function render() {
        const valid = bank ? db.fund : db.available;
        const period = bank
            ? select('year', 'سال مالی', db.years, db.year)
            : select(
                  'days',
                  'بازهٔ پیش‌بینی',
                  { 7: '۷ روز آینده', 30: '۳۰ روز آینده', 90: '۹۰ روز آینده' },
                  db.days,
              );
        if (!valid) {
            main.innerHTML =
                heading() +
                `<div class="panel"><div class="filters">${bank ? period : ''}</div><div class="empty">${icon(bank ? Landmark : CalendarRange, 28)}<h2>${bank ? 'حسابی برای تطبیق پیدا نشد' : 'برنامهٔ امروز در دسترس نیست'}</h2><p>${bank ? 'برای شروع، در خزانه‌داری از «تعریف حساب» بانک یا کارت‌خوان را اضافه کنید.' : esc(db.message)}</p>${nav(back, 'بازگشت به خزانه', ArrowLeft)}</div></div>`;
            return;
        }
        const opts = bank
            ? select(
                  'fund',
                  'حساب بانکی یا کارت‌خوان',
                  Object.fromEntries(
                      db.funds.map((f) => [
                          f.key,
                          (f.method === 'bank' ? 'بانک' : 'کارت‌خوان') +
                              ' · ' +
                              f.name,
                      ]),
                  ),
                  db.fund,
              )
            : '';
        const output = `<div class="bk-actions">${link(url + '/print?' + params(), 'چاپ کامل', Printer)}${link(url + '/xlsx?' + params(), 'اکسل کامل', Sheet)}</div>`;
        const sets = dataRows();
        main.innerHTML =
            heading() +
            `<div class="bk-context">${opts}${period}${output}</div>` +
            summary() +
            `<section class="panel"><div class="tabs bk-tabs">${Object.entries(
                labels,
            )
                .map(([m, t]) =>
                    btn(
                        'tab:' + m,
                        `${t}<span>${fa(sets[m].length)}</span>`,
                        null,
                        'tab',
                        `aria-pressed="${m === mode}"`,
                    ),
                )
                .join('')}</div>
   <div class="filters">${search('q', bank ? 'شرح، پیگیری، تاریخ یا مبلغ' : 'عنوان، شرح، تاریخ یا مبلغ', query)}
   ${['batches', 'daily'].includes(mode) ? '' : select('kind', 'نوع گردش', { '': 'همهٔ گردش‌ها', in: bank ? 'واریز' : 'ورودی', out: bank ? 'برداشت' : 'خروجی' }, kind)}
   <span class="unit">مبالغ به تومان</span></div><div id="results"></div></section>
   <footer>${icon(Info, 16)}${bank ? (account().method === 'terminal' ? 'گزارش پذیرنده را با ردیف‌های همین پایانه تطبیق دهید. تطبیق، وجه را به حساب بانک منتقل نمی‌کند.' : 'مبالغ باز خالص واریز و برداشت‌اند. تطبیق فقط ارتباط بین گردش‌ها را ثبت می‌کند و سند مالی نمی‌سازد.') : 'چک‌های تجاری باز و برنامه‌های دستی در پیش‌بینی هستند. مبالغ معوق و وجوه در راه کارت‌خوان جدا محاسبه می‌شوند.'}</footer>`;
        list();
    }
    function list() {
        const records = dataRows()[mode].filter((x) => {
            const incoming = bank ? x.amount > 0 : x.kind === 'in';
            return (
                (!kind || kind === (incoming ? 'in' : 'out')) &&
                lookup(
                    [
                        x.title,
                        x.description,
                        x.reference,
                        x.reason,
                        x.finishReason,
                        x.voidReason,
                        x.date,
                        x.rowDate,
                        x.actor,
                        x.number,
                        x.amount,
                        x.total,
                        x.incoming,
                        x.outgoing,
                        x.balance,
                        x.id,
                    ],
                    query,
                )
            );
        });
        const note = bank
            ? mode === 'open' && !db.writable
                ? 'این حساب فقط برای مشاهده در دسترس است.'
                : mode === 'ledger'
                  ? 'برای تطبیق، ابتدا تراکنش متناظر را از «باز در صورت‌حساب» انتخاب کنید.'
                  : ''
            : mode === 'late'
              ? `ورود معوق ${money(db.overdueIn)} و خروج معوق ${money(db.overdueOut)} تومان است. این مبالغ در پیش‌بینی نیستند.`
              : mode === 'daily'
                ? 'فقط روزهای دارای گردش برنامه‌ریزی‌شده نمایش داده می‌شوند.'
                : mode === 'history'
                  ? 'سوابق بستن برنامه‌های دستی در همهٔ بازه‌ها'
                  : '';
        const cols = bank
            ? {
                  open: ['تاریخ', 'شرح و پیگیری', 'مبلغ', 'وضعیت', 'عملیات'],
                  ledger: ['سند', 'تاریخ', 'شرح و مرجع', 'مبلغ'],
                  matched: [
                      'تاریخ تراکنش',
                      'پیگیری',
                      'مبلغ',
                      'تطبیق‌دهنده',
                      'عملیات',
                  ],
                  history: [
                      'تاریخ لغو',
                      'پیگیری',
                      'مبلغ',
                      'دلیل و کاربر',
                      'عملیات',
                  ],
                  batches: [
                      'ورودی',
                      'تاریخ ورود',
                      'تعداد',
                      'خالص گردش',
                      'وضعیت',
                      'عملیات',
                  ],
              }
            : {
                  due: ['سررسید', 'عنوان و شرح', 'منبع', 'مبلغ', 'عملیات'],
                  late: ['سررسید', 'عنوان و شرح', 'منبع', 'مبلغ', 'عملیات'],
                  daily: [
                      'تاریخ',
                      'ورود',
                      'خروج',
                      'ماندهٔ پیش‌بینی‌شده',
                      'عملیات',
                  ],
                  history: ['موعد', 'عنوان', 'مبلغ', 'وضعیت', 'دلیل و تاریخ'],
              };
        const empty =
            query || kind
                ? 'نتیجه‌ای با این فیلترها پیدا نشد.'
                : {
                      open: db.rows.length
                          ? 'تراکنش بازی در این صورت‌حساب باقی نمانده است.'
                          : 'هنوز صورت‌حسابی برای این حساب وارد نشده است.',
                      ledger: 'ردیف تطبیق‌نشده‌ای در دفتر نیست.',
                      due: 'در این بازه سررسیدی ثبت نشده است.',
                      late: 'مورد معوقی وجود ندارد.',
                      daily: 'گردش پیش‌بینی‌شده‌ای برای این بازه وجود ندارد.',
                  }[mode] || 'هنوز سابقه‌ای ثبت نشده است.';
        const visible = records.slice(0, limit);
        $('#results').innerHTML =
            `${note ? hint(note) : ''}${table(cols[mode], visible.map(bank ? bankRow : planRow), empty)}<div class="listfoot"><span role="status">${fa(records.length)} مورد</span>${records.length > limit ? btn('more', 'نمایش بیشتر', null, 'link') : ''}${query || kind ? btn('clear', 'پاک کردن فیلترها', X, 'link') : ''}</div>`;
    }
    function bankRow(x) {
        const button = (act, label = 'جزئیات') =>
            btn(act + ':' + x.id, label, ChevronLeft, 'link');
        if (mode === 'open')
            return [
                num(x.date),
                details(x),
                flow(x.amount),
                x.suggested?.length
                    ? status('دارای پیشنهاد', 'green')
                    : status('نیازمند بررسی', 'amber'),
                button('review', db.writable ? 'بررسی' : 'مشاهده'),
            ];
        if (mode === 'ledger')
            return [journalLink(x), num(x.date), details(x), flow(x.amount)];
        if (mode === 'batches')
            return [
                ident('ورودی ' + fa(x.id), x.actor),
                num(x.date),
                fa(x.count),
                value(x.total),
                x.voidReason
                    ? status('باطل‌شده', 'rose')
                    : status('ثبت‌شده', 'green'),
                button('batch'),
            ];
        return [
            num(x.undone ? x.undoneDate : x.rowDate),
            num(x.reference || '—'),
            flow(x.amount),
            x.undone ? ident(x.reason, x.undoneBy) : esc(x.actor),
            button('past'),
        ];
    }
    function planRow(x) {
        if (mode === 'daily')
            return [
                num(x.date),
                money(x.incoming),
                money(x.outgoing),
                value(x.balance),
                btn('day:' + x.date, 'ریز روز', ChevronLeft, 'link'),
            ];
        const amt = flow(x.kind === 'in' ? x.amount : -x.amount);
        if (mode === 'history')
            return [
                num(x.date),
                planHeader(x),
                amt,
                x.status === 'done'
                    ? status('انجام‌شده', 'green')
                    : status('لغوشده', 'amber'),
                ident(x.finishReason, fa(x.finished)),
            ];
        const ch = x.source === 'cheque';
        return [
            num(x.date),
            planHeader(x),
            status(ch ? 'چک تجاری' : 'برنامه دستی', ch ? 'violet' : 'blue'),
            amt,
            ch && cheques
                ? link(cheques, 'دفتر چک', BookOpen)
                : btn('plan:' + x.id, 'جزئیات', ChevronLeft, 'link'),
        ];
    }

    function show(heading, body, foot = btn('close', 'بستن')) {
        if (!modal.open) opener = document.activeElement;
        modal.className = 'wide';
        modal.innerHTML = `<div class="bar"><h2 id="modal-title" tabindex="-1">${heading}</h2>${btn('close', '', X, 'quiet square', 'aria-label="بستن"')}</div>
  <div class="modalbody"><div id="error" role="alert" hidden tabindex="-1"></div>${body}</div><div class="bar end bk-foot">${foot}</div>`;
        if (!modal.open) modal.showModal();
        modal.scrollTop = 0;
        ($('#collection-dialog [autofocus]') || $('#modal-title')).focus({
            preventScroll: true,
        });
    }
    function fail(message) {
        const el = $('#error');
        el.textContent = message;
        el.hidden = false;
        el.focus();
    }
    function importForm() {
        show(
            'ورود صورت‌حساب',
            `<div class="pair"><b>${esc(account().name)}</b><a class="btn link" href="data:text/csv;charset=utf-8,%EF%BB%BF${encodeURIComponent(statementHead + '\r\n')}" download="vira-statement.csv">${icon(FileDown)}دریافت الگو</a></div>
  <div class="grid bk-upload"><label>واحد مبالغ ورودی${select('unit', 'واحد مبالغ ورودی', { toman: 'تومان', rial: 'ریال' }, draft.unit)}</label>
  <div class="bk-label">فایل متنی UTF-8<input hidden id="file" type="file" accept=".csv,.tsv,.txt">${btn('choose-file', 'انتخاب فایل', Upload)}</div></div>
  <label class="bk-label">ردیف‌ها را از اکسل بچسبانید یا با ویرگول جدا کنید
  <textarea id="statement" rows="6" spellcheck="false" placeholder="${statementHead}">${esc(draft.text)}</textarea></label>
  <small>ترتیب ستون‌ها در الگو · تاریخ شمسی، واریز، برداشت، شماره پیگیری و شرح. دو ستون آخر اختیاری‌اند. حداکثر ۵۰۰ ردیف و ۵۱۲ کیلوبایت.</small>
  <div class="grid"><label>ماندهٔ آغاز (اختیاری)<input id="opening" dir="ltr" maxlength="32" placeholder="—" value="${esc(draft.opening)}"></label>
  <label>ماندهٔ پایان (اختیاری)<input id="closing" dir="ltr" maxlength="32" placeholder="—" value="${esc(draft.closing)}"></label></div>
  ${hint('برای کنترل جمع گردش، هر دو مانده را در واحد انتخابی وارد کنید. ورود صورت‌حساب سند مالی ایجاد نمی‌کند.')}`,
            closeBtn + primary('preview', 'پیش‌نمایش', ListChecks),
        );
    }
    const statementTable = (rows) =>
        table(
            ['تاریخ', 'شرح و پیگیری', 'واریز', 'برداشت'],
            rows.map((x) => [
                num(x.date),
                details(x),
                x.amount > 0 ? money(x.amount) : '—',
                x.amount < 0 ? money(-x.amount) : '—',
            ]),
        );
    const source = () => ({
        unit: draft.unit,
        statement: JSON.stringify(draft.text),
        opening: draft.opening || null,
        closing: draft.closing || null,
    });
    const balances = (x) =>
        x.opening == null
            ? ''
            : pair('ماندهٔ آغاز', money(x.opening)) +
              pair('ماندهٔ پایان', money(x.closing));
    function previewImport(p) {
        show(
            'تأیید ورود صورت‌حساب',
            `<div class="pair"><b>${esc(account().name)}</b><small>${fa(p.count)} ردیف · تومان</small></div>
   <div class="summary">${pair('واریز', money(p.incoming)) + pair('برداشت', money(p.outgoing)) + pair('خالص', money(p.total)) + balances(p)}</div>
   ${statementTable(p.rows)}`,
            btn('edit', 'ویرایش', ArrowLeft) + primary('save', 'تأیید و ورود'),
        );
    }
    function review(x) {
        selected = new Set(x.suggested);
        chosen = x;
        show(
            'تطبیق با دفتر',
            `<div class="summary">${pair('تاریخ تراکنش', num(x.date)) + pair('پیگیری', num(x.reference || '—')) + pair(x.amount > 0 ? 'واریز · تومان' : 'برداشت · تومان', flow(x.amount))}</div>
    <div class="pair">${details(x)}<small>${esc(account().name)}</small></div>
    ${search('find-line', 'جست‌وجو در ردیف‌های دفتر')}
    <small>یک یا چند ردیف هم‌جهت را انتخاب کنید. فقط ردیف‌های باز تا مبلغ تراکنش نمایش داده می‌شوند.</small>
    <div id="selected-lines" class="bk-selections" hidden></div>
    <div id="candidates"></div>`,
            `<div id="totals" aria-live="polite"></div>${db.writable ? primary('match', 'ثبت تطبیق', Check, 'disabled') : closeBtn}`,
        );
        candidates();
    }
    function candidates() {
        const lines = filterLines(db.lines, chosen, $('#find-line').value);
        $('#candidates').innerHTML = table(
            ['انتخاب', 'سند و تاریخ', 'شرح و پیگیری', 'مبلغ'],
            lines.map((x) => [
                `<label class="bk-choice"><input type="checkbox" data-line="${x.id}" aria-label="انتخاب ردیف ${x.id} سند ${x.number}" ${selected.has(x.id) ? 'checked' : ''} ${db.writable ? '' : 'disabled'}>${chosen.suggested.includes(x.id) ? status('پیشنهاد', 'green') : ''}</label>`,
                journalLink(x) + `<small>${num(x.date)}</small>`,
                details(x),
                flow(x.amount),
            ]),
            'ردیف بازی با این شرایط در دفتر وجود ندارد.',
        );
        updateTotals();
    }
    function updateTotals() {
        const s = matchState(chosen.amount, db.lines, [...selected]);
        $('#totals').innerHTML =
            `<span>${fa(selected.size)} ردیف · جمع ${money(Math.abs(s.total))}</span><b class="${s.valid ? 'positive' : 'negative'}">اختلاف ${money(Math.abs(s.diff))} تومان</b>`;
        const hidden = db.lines.filter(
            (x) =>
                selected.has(x.id) &&
                !modal.querySelector(`[data-line="${x.id}"]`),
        );
        const extra = $('#selected-lines');
        extra.hidden = !hidden.length;
        extra.innerHTML = hidden.length
            ? 'انتخاب خارج از جست‌وجو ' +
              hidden
                  .map((x) =>
                      btn(
                          'deselect:' + x.id,
                          'سند ' +
                              fa(x.number) +
                              ' · ' +
                              money(Math.abs(x.amount)),
                          X,
                          'quiet',
                      ),
                  )
                  .join('')
            : '';
        const submit = modal.querySelector('[data-action="match"]');
        if (submit) submit.disabled = !s.valid;
    }
    function past(x) {
        const lines = db.lines.filter((l) => x.lines.includes(l.id));
        show(
            x.undone ? 'سابقهٔ لغو تطبیق' : 'جزئیات تطبیق',
            `<div class="summary">${pair('تراکنش', num(x.rowDate)) + pair('پیگیری', num(x.reference || '—')) + pair('مبلغ · تومان', flow(x.amount)) + pair('تطبیق در', num(x.date))}</div>
  <div>${ident(x.description, x.actor)}</div>${table(
      ['سند', 'تاریخ', 'شرح', 'مبلغ'],
      lines.map((l) => [
          journalLink(l),
          num(l.date),
          details(l),
          flow(l.amount),
      ]),
  )}
  ${x.undone ? hint(esc(x.reason) + ' · ' + esc(x.undoneBy) + ' · ' + num(x.undoneDate), 'amber') : ''}`,
            btn('close', 'بستن') +
                (!x.undone && db.writable
                    ? btn('unmatch:' + x.id, 'لغو تطبیق', Undo2)
                    : ''),
        );
    }
    function showBatch(x) {
        const rows = db.rows.filter((r) => r.batch === x.id);
        const cancellable =
            !x.voidReason && db.writable && !rows.some((r) => r.match);
        show(
            'صورت‌حساب ورودی ' + fa(x.id),
            `<div class="summary">${pair('ثبت‌کننده', esc(x.actor)) + pair('تاریخ', num(x.date)) + pair('خالص · تومان', value(x.total)) + balances(x)}</div>
   ${x.voidReason ? hint(esc(x.voidReason) + ' · ' + esc(x.voidedBy) + ' · ' + num(x.voidedDate), 'amber') : (rows.some((r) => r.match) ? hint('برای ابطال این ورودی، ابتدا تطبیق‌های آن را لغو کنید.') : '') + statementTable(rows)}`,
            btn('close', 'بستن') +
                (cancellable ? btn('void:' + x.id, 'ابطال ورودی', Undo2) : ''),
        );
    }
    function planForm() {
        show(
            'ثبت برنامه نقدینگی',
            `<div class="grid">
  <label class="full">عنوان برنامه<input id="name" autofocus maxlength="120" placeholder="مثلاً اجارهٔ دفتر"></label>
  <label>جهت گردش${select('direction', 'جهت گردش', { out: 'پرداخت مورد انتظار', in: 'دریافت مورد انتظار' }, 'out')}</label>
  <label>مبلغ به تومان<input id="amount" dir="ltr" inputmode="numeric" maxlength="20" placeholder="۰"></label>
  <label class="full">سررسید شمسی · از ${num(db.today)} تا ${num(db.maxDate)}<input id="date" dir="ltr" inputmode="numeric" maxlength="10" value="${esc(db.today)}"></label>
  <label class="full">شرح برنامه<textarea id="reason" maxlength="500" rows="3" placeholder="مبنای مبلغ و زمان پرداخت یا دریافت"></textarea></label>
  </div>${hint('فقط مواردی را اضافه کنید که در چک‌ها یا برنامه‌های باز ثبت نشده‌اند. این برنامه، دریافت یا پرداخت واقعی ایجاد نمی‌کند.')}`,
            closeBtn + primary('save-plan', 'ثبت برنامه'),
        );
    }
    function planDetail(x) {
        show(
            'جزئیات برنامه',
            `<div class="summary">${pair('عنوان', esc(x.title)) + pair('سررسید', num(x.date)) + pair('مبلغ · تومان', flow(x.kind === 'in' ? x.amount : -x.amount))}</div><p>${esc(x.reason)}</p>${hint('برای ثبت عملیات واقعی از خزانه‌داری استفاده کنید. تعیین وضعیت فقط برنامه را از پیش‌بینی خارج می‌کند.')}`,
            btn('close', 'بستن') +
                (db.canWrite
                    ? btn('cancelled:' + x.id, 'لغو برنامه', Undo2) +
                      primary('done:' + x.id, 'انجام شد')
                    : ''),
        );
    }
    function confirm(a, id) {
        const labels = {
            done: 'انجام برنامه',
            cancelled: 'لغو برنامه',
            unmatch: 'لغو تطبیق',
            void: 'ابطال ورودی',
        };
        confirmAction = bank
            ? { action: a, id }
            : { action: 'finish', id, status: a };
        const item = bank
            ? a === 'void'
                ? batch(id)
                : db.matches.find((x) => x.id === id)
            : db.rows.find((x) => x.source === 'plan' && x.id === id);
        const caption = bank
            ? a === 'void'
                ? 'ورودی ' + fa(id) + ' · ' + fa(item.count) + ' ردیف'
                : 'پیگیری ' + (item.reference || '—')
            : item.title;
        show(
            'تأیید ' + labels[a],
            `<div class="pair"><strong>${esc(caption)}</strong><span>${money(item.amount ?? item.total)} تومان</span></div>
   ${hint({ unmatch: 'ردیف‌های دفتر و صورت‌حساب دوباره برای تطبیق آزاد می‌شوند.', void: 'همهٔ ردیف‌های این ورودی از بررسی خارج می‌شوند. سابقهٔ ابطال حفظ می‌شود.' }[a] || 'این برنامه از پیش‌بینی خارج می‌شود. هیچ سند یا انتقال وجهی ثبت نمی‌شود.', 'amber')}
   <label class="bk-label">دلیل ${labels[a]}<textarea autofocus id="reason" rows="3" maxlength="${bank ? 255 : 500}"></textarea></label>`,
            closeBtn + primary('confirm', labels[a]),
        );
    }
    function balanceDetail() {
        show(
            'ریز پیش‌بینی نقدینگی',
            `<div class="summary">${pair('صندوق', value(db.cash)) + pair('بانک', value(db.bank)) + pair('ماندهٔ امروز', value(db.opening))}</div>
   ${table(
       ['شرح', 'مبلغ · تومان'],
       [
           ['ورودی‌های بازه', money(db.incoming)],
           ['خروجی‌های بازه', money(db.outgoing)],
           ['ماندهٔ پایان بازه', value(db.closing)],
           ['بیشترین کسری', value(db.shortage)],
       ],
   )}
   ${hint('ماندهٔ امروز از اسناد قطعی دفتر تا امروز محاسبه شده است. وجوه در راه، معوقات و مبالغ بدون سررسید وارد پیش‌بینی نمی‌شوند.')}`,
        );
    }

    function view(tab, focus = true) {
        mode = tab;
        limit = 50;
        kind = query = '';
        render();
        if (focus)
            main.querySelector('[aria-pressed=true]')?.focus({
                preventScroll: true,
            });
    }
    function navigate(next) {
        const u = new URL(url, location.href);
        u.search = next;
        location.assign(u);
    }
    async function run(fn) {
        if (busy) return;
        busy = true;
        const bar = modal.querySelector('.bk-foot');
        $('#error').hidden = true;
        bar?.setAttribute('inert', '');
        modal.setAttribute('aria-busy', 'true');
        modal.querySelector('.modalbody').setAttribute('inert', '');
        const message = document.createElement('span');
        message.setAttribute('role', 'status');
        message.textContent = 'در حال بررسی…';
        bar?.before(message);
        try {
            await fn();
        } catch (error) {
            modal.querySelector('.modalbody')?.removeAttribute('inert');
            fail(error.message);
        } finally {
            busy = false;
            bar?.removeAttribute('inert');
            message.remove();
            modal.removeAttribute('aria-busy');
            modal.querySelector('.modalbody')?.removeAttribute('inert');
        }
    }
    async function save(data, tab, message, extend = false) {
        await request({
            year: db.year,
            ...(bank ? { fund: db.fund } : {}),
            ...data,
        });
        const next = params();
        if (extend) next.set('days', '90');
        try {
            db = await request(null, url + '?' + next);
        } catch {
            show(
                'عملیات ثبت شد',
                hint(
                    'اطلاعات جدید دریافت نشد. برای مشاهدهٔ نتیجه صفحه را به‌روز کنید.',
                ),
                primary('reload', 'بازخوانی'),
            );
            return;
        }
        history.replaceState(null, '', url + '?' + next);
        notice = message;
        modal.close();
        view(tab, false);
        main.focus({ preventScroll: true });
        main.scrollIntoView({ block: 'start' });
    }
    modal.addEventListener('cancel', (e) => {
        if (busy) e.preventDefault();
    });
    modal.addEventListener('close', () => {
        if (opener?.isConnected) opener.focus({ preventScroll: true });
    });
    root.addEventListener('click', (e) => {
        const button = e.target.closest('button[data-action]');
        if (!button || busy) return;
        const [action, arg] = button.dataset.action.split(':'),
            id = Number(arg);
        if (!modal.open) token = crypto.randomUUID();
        switch (action) {
            case 'tab':
                notice = '';
                view(arg);
                break;
            case 'clear':
                view(mode, false);
                $('#q').focus();
                break;
            case 'more':
                limit += 50;
                list();
                break;
            case 'close':
                modal.close();
                break;
            case 'reload':
                location.reload();
                break;
            case 'import':
                draft = { unit: 'toman', text: '' };
                importForm();
                break;
            case 'edit':
                importForm();
                break;
            case 'choose-file':
                $('#file').click();
                break;
            case 'preview':
                run(async () => {
                    draft = {
                        text: $('#statement').value,
                        opening: $('#opening').value,
                        closing: $('#closing').value,
                        unit: $('#unit').value,
                    };
                    preview = await request({
                        year: db.year,
                        fund: db.fund,
                        action: 'preview',
                        ...source(),
                    });
                    previewImport(preview);
                });
                break;
            case 'save':
                run(() =>
                    save(
                        {
                            action: 'import',
                            ...source(),
                            token,
                            digest: preview.digest,
                        },
                        'open',
                        'صورت‌حساب وارد شد. ردیف‌های آن را با دفتر تطبیق دهید.',
                    ),
                );
                break;
            case 'review':
                review(db.rows.find((x) => x.id === id));
                break;
            case 'deselect':
                selected.delete(id);
                updateTotals();
                $('#find-line').focus();
                break;
            case 'match':
                run(() =>
                    save(
                        {
                            action: 'match',
                            row: chosen.id,
                            lines: [...selected],
                            token,
                        },
                        'open',
                        'تطبیق ثبت شد. جزئیات در فهرست تطبیق‌شده در دسترس است.',
                    ),
                );
                break;
            case 'past':
                past(db.matches.find((x) => x.id === id));
                break;
            case 'batch':
                showBatch(batch(id));
                break;
            case 'unmatch':
            case 'void':
            case 'done':
            case 'cancelled':
                confirm(action, id);
                break;
            case 'confirm':
                run(() =>
                    save(
                        { ...confirmAction, reason: $('#reason').value },
                        bank
                            ? confirmAction.action === 'void'
                                ? 'batches'
                                : 'open'
                            : 'history',
                        bank
                            ? confirmAction.action === 'void'
                                ? 'ورودی باطل شد.'
                                : 'تطبیق لغو شد.'
                            : 'وضعیت برنامه در سوابق ثبت شد.',
                    ),
                );
                break;
            case 'balances':
                balanceDetail();
                break;
            case 'plan':
                planDetail(
                    db.rows.find((x) => x.source === 'plan' && x.id === id),
                );
                break;
            case 'day':
                show(
                    'گردش روز ' + num(arg),
                    table(
                        ['عنوان و شرح', 'منبع', 'مبلغ · تومان'],
                        db.rows
                            .filter((x) => x.date === arg)
                            .map((x) => [
                                planHeader(x),
                                x.source === 'plan'
                                    ? 'برنامه دستی'
                                    : 'چک تجاری',
                                flow(x.kind === 'in' ? x.amount : -x.amount),
                            ]),
                    ),
                );
                break;
            case 'create':
                planForm();
                break;
            case 'save-plan':
                run(() => {
                    const date = latin($('#date').value.trim());
                    return save(
                        {
                            action: 'create',
                            token,
                            kind: $('#direction').value,
                            title: $('#name').value,
                            date,
                            amount: $('#amount').value,
                            reason: $('#reason').value,
                        },
                        'due',
                        'برنامه به پیش‌بینی نقدینگی اضافه شد.',
                        date > db.until,
                    );
                });
                break;
        }
    });
    root.addEventListener('input', (e) => {
        const el = e.target;
        if (el.id === 'q') {
            query = el.value;
            limit = 50;
            list();
        }
        if (el.id === 'find-line') candidates();
        if (
            el.id === 'date' &&
            e.inputType !== 'deleteContentBackward' &&
            /^[0-9۰-۹٠-٩]{5,8}$/.test(el.value.replaceAll('/', ''))
        ) {
            el.value = el.value
                .replaceAll('/', '')
                .replace(
                    /^(.{4})(.{1,2})(.*)$/,
                    (_, y, m, d) => y + '/' + m + (d ? '/' + d : ''),
                );
        }
    });
    root.addEventListener('change', (e) => {
        const el = e.target;
        if (el.id === 'year') navigate(new URLSearchParams({ year: el.value }));
        if (el.id === 'fund' || el.id === 'days') {
            const next = params();
            next.set(el.id, el.value);
            navigate(next);
        }
        if (el.id === 'kind') {
            kind = el.value;
            limit = 50;
            list();
        }
        if (el.dataset.line) {
            const id = Number(el.dataset.line);
            if (el.checked && selected.size >= 100) {
                el.checked = false;
                return fail(
                    'حداکثر ۱۰۰ ردیف دفتر را برای هر تراکنش انتخاب کنید.',
                );
            }
            $('#error').hidden = true;
            if (el.checked) selected.add(id);
            else selected.delete(id);
            updateTotals();
        }
        if (el.id === 'file' && el.files.length)
            run(async () => {
                const file = el.files[0];
                el.value = '';
                if (file.size > 524288)
                    throw Error('حجم فایل باید حداکثر ۵۱۲ کیلوبایت باشد.');
                try {
                    $('#statement').value = new TextDecoder('utf-8', {
                        fatal: true,
                    }).decode(await file.arrayBuffer());
                    modal.querySelector(
                        '[data-action="choose-file"]',
                    ).textContent = file.name;
                } catch {
                    throw Error('فایل متنی با رمزگذاری UTF-8 انتخاب کنید.');
                }
            });
    });
    render();
}

if (root?.querySelector('#control-data')) start(root);

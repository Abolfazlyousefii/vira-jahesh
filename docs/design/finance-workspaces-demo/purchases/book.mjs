// Standalone demonstration. Numbers and the business date belong to the sample book only.
export const today = '1405/09/29';
export const vendors = [
    'پخش همراه آریا',
    'بازرگانی سپهر',
    'تجهیزات دیجیتال پارس',
    'پخش آوا تک',
    'گروه تجاری رایان',
    'توسعه ارتباطات نیکان',
];
export const goods = {
    10101: 'شارژر دیواری ۲۵ وات',
    10102: 'پاوربانک ۱۰ هزار',
    10103: 'کابل شارژ تایپ C',
    10201: 'هندزفری بلوتوثی',
    10202: 'اسپیکر قابل حمل',
    10301: 'قاب سیلیکونی A15',
    10302: 'محافظ نمایشگر A14',
    10401: 'پایه نگهدارنده خودرو',
};
export const methods = { bank: 'حواله بانکی', cash: 'نقدی', cheque: 'چک پرداختی' };
export const banks = ['بانک ملت', 'بانک ملی', 'بانک سامان'];
export const digits = (s) => String(s ?? '').replace(/[۰-۹٠-٩]/g, (d) => d.charCodeAt(0) % 16);
export const norm = (s) =>
    digits(s)
        .replace(/[يى]/g, 'ی')
        .replace(/ك/g, 'ک')
        .replace(/[\s\u200c,٬-]/g, '')
        .toLowerCase();
export const sum = (rows, fn) => rows.reduce((v, r) => v + fn(r), 0);
export const example = () => [
    { method: 'bank', amount: 30000000, bank: banks[0], ref: '783062' },
    { method: 'cheque', amount: 40000000, bank: banks[1], ref: '1405092900027816', due: '1405/11/15' },
];
export const empty = (id, vendor = 0) => ({
    id,
    vendor,
    ref: '',
    date: today,
    due: '1405/10/29',
    links: [],
    lines: [],
    discount: 0,
    freight: 0,
    tax: 0,
    posted: false,
    note: '',
    payments: [],
    events: [],
});
const line = (sku, qty, price) => ({ sku: String(sku), qty, price });
export function fixture() {
    const db = { invoices: [], receipts: [] };
    function receipt(id, vendor, date, ...lines) {
        db.receipts.push({ id, vendor, date, lines });
    }
    receipt(312, 0, '1405/09/23', line(10101, 40, 1000000));
    receipt(315, 0, '1405/09/26', line(10102, 15, 2000000));
    receipt(318, 0, today, line(10101, 30, 1000000));
    receipt(314, 1, '1405/09/27', line(10301, 120, 185000), line(10302, 100, 80000));
    receipt(313, 2, '1405/09/27', line(10201, 36, 1250000));
    receipt(310, 3, '1405/09/25', line(10202, 12, 2400000));
    receipt(309, 4, '1405/09/25', line(10103, 100, 180000));
    receipt(308, 5, '1405/09/24', line(10401, 40, 320000));
    receipt(319, 2, today, line(10301, 50, 175000), line(10302, 40, 85000));
    receipt(320, 2, today, line(10301, 20, 175000));
    receipt(321, 4, today, line(10101, 25, 970000));
    const draft = (id, vendor, ref, date, links, details = {}) => {
        const row = { ...empty(id, vendor), ref, date, links, lines: fromReceipts(db, links), ...details };
        row.events.push({ title: 'ثبت پیش‌نویس فاکتور', date, by: 'کارشناس خرید' });
        db.invoices.push(row);
        return row;
    };
    draft(128, 0, '4581', '1405/09/23', [312, 315], {
        lines: [line(10101, 70, 1000000), line(10102, 15, 2000000)],
    });
    draft(127, 1, '8263', '1405/09/27', [314], { discount: 200000 });
    draft(126, 2, '3105', '1405/09/27', [313], { lines: [line(10201, 36, 1270000)] });
    draft(125, 3, '9026', '1405/09/25', [310], { freight: 300000 });
    draft(124, 4, '1748', '1405/09/25', [309], { lines: [line(10103, 150, 180000)] });
    draft(123, 5, '6612', '1405/09/24', [308]);
    [
        [122, 1, '8124', '09/16', 10103, 200, 190000, 12000000, '09/25'],
        [121, 0, '4532', '09/13', 10102, 40, 1900000, 40000000, '10/05'],
        [120, 3, '8886', '09/11', 10201, 50, 1200000, 60000000, '09/20'],
        [119, 2, '3018', '09/08', 10101, 30, 960000, 0, '09/29'],
        [118, 4, '1634', '09/02', 10301, 200, 160000, 8500000, '09/22'],
        [117, 5, '6251', '08/25', 10401, 50, 350000, 17500000, '09/05'],
        [116, 0, '4201', '08/22', 10202, 20, 2200000, 0, '10/12'],
    ].forEach(([id, vendor, ref, day, sku, qty, price, paid, due]) => {
        const date = '1405/' + day;
        receipt(id + 180, vendor, date, line(sku, qty, price));
        const r = draft(id, vendor, ref, date, [id + 180], {
            posted: true,
            postDate: date,
            due: '1405/' + due,
        });
        r.events.push({ title: 'تأیید مالی و صدور سند', by: 'مسئول مالی', date });
        if (paid) {
            r.payments.push({ method: 'bank', amount: paid, ref: '535' + id, bank: banks[2], date });
            r.events.push({ title: 'ثبت حواله بانکی', by: 'خزانه‌دار', date });
        }
    });
    return db;
}
export function fromReceipts(db, links) {
    const map = new Map();
    for (const id of links) {
        const rec = db.receipts.find((x) => x.id === id);
        if (!rec) throw Error('رسید پیدا نشد.');
        for (const row of rec.lines) {
            if (!map.has(row.sku)) map.set(row.sku, { ...row, qty: 0, value: 0 });
            const group = map.get(row.sku);
            group.qty += row.qty;
            group.value += row.qty * row.price;
        }
    }
    return [...map.values()].map(({ sku, qty, value, price }) => ({
        sku,
        qty,
        price: value % qty === 0 ? value / qty : price,
    }));
}
export function totals(r) {
    const subtotal = sum(r.lines, (l) => l.qty * l.price);
    const stock = subtotal - r.discount + r.freight;
    const total = stock + r.tax,
        paid = sum(r.payments, (p) => p.amount);
    return { subtotal, stock, total, paid, open: total - paid };
}
export function match(db, r) {
    const a = fromReceipts(db, r.links);
    const details = r.lines.map((l) => {
        const qty = a.find((g) => g.sku === l.sku)?.qty || 0;
        const value = sum(r.links, (id) =>
            sum(db.receipts.find((x) => x.id === id).lines, (v) => (v.sku === l.sku ? v.qty * v.price : 0)),
        );
        return { ...l, got: qty, delta: l.qty - qty, diff: qty * l.price - value };
    });
    const extra = a.filter((g) => !r.lines.some((l) => l.sku === g.sku));
    const complete = details.length > 0 && details.every((l) => l.delta === 0) && extra.length === 0;
    const ordered = sum(details, (l) => l.qty),
        got = sum(details, (l) => Math.min(l.got, l.qty));
    return {
        details,
        extra,
        complete,
        ordered,
        got,
        priceDiff: details.some((l) => l.diff !== 0),
        over: extra.length > 0 || details.some((l) => l.delta < 0),
    };
}
function ensure(ok, message) {
    if (!ok) throw Error(message);
}
function dateOk(d) {
    if (!/^1405\/(0[1-9]|1[0-2])\/(0[1-9]|[12]\d|3[01])$/.test(d)) return false;
    const [, month, day] = d.split('/').map(Number);
    return day <= (month < 7 ? 31 : month === 12 ? 29 : 30);
}
const amountOk = (n) => Number.isSafeInteger(n) && n >= 0 && n <= 9000000000000;
export function validate(db, r) {
    ensure(!db.invoices.some((x) => x.id === r.id && x.posted), 'این فاکتور قبلاً قطعی شده است.');
    ensure(vendors[r.vendor] && norm(r.ref), 'شماره فاکتور تأمین‌کننده را وارد کنید.');
    ensure(
        !db.invoices.some((x) => x.id !== r.id && x.vendor === r.vendor && norm(x.ref) === norm(r.ref)),
        'شماره فاکتور برای این تأمین‌کننده تکراری است.',
    );
    ensure(
        dateOk(r.date) && r.date <= today,
        'تاریخ فاکتور باید در سال ۱۴۰۵ و حداکثر تا امروز نمونه باشد.',
    );
    ensure(
        dateOk(r.due) && r.due >= r.date,
        'تاریخ سررسید معتبر در سال ۱۴۰۵، از تاریخ فاکتور به بعد وارد کنید.',
    );
    ensure(new Set(r.links).size === r.links.length, 'رسید تکراری است.');
    for (const id of r.links) {
        ensure(
            db.receipts.some((x) => x.id === id && x.vendor === r.vendor),
            'رسید متعلق به تأمین‌کننده دیگری است.',
        );
        ensure(
            !db.invoices.some((x) => x.id !== r.id && x.links.includes(id)),
            'رسید در فاکتور دیگری استفاده شده است.',
        );
    }
    ensure(
        r.lines.length &&
            r.lines.every(
                (l) =>
                    goods[l.sku] &&
                    Number.isInteger(l.qty) &&
                    l.qty > 0 &&
                    l.qty <= 1000000 &&
                    amountOk(l.price) &&
                    l.price > 0,
            ),
        'کالا، تعداد و بهای واحد هر ردیف را بررسی کنید.',
    );
    ensure(
        new Set(r.lines.map((l) => l.sku)).size === r.lines.length,
        'کالای تکراری را در یک ردیف وارد کنید.',
    );
    const t = totals(r);
    ensure(
        [r.discount, r.tax, r.freight, t.subtotal, t.total].every(amountOk) && r.discount < t.subtotal,
        'مبالغ را بررسی کنید. تخفیف باید کمتر از جمع کالاها باشد و سقف کل ۹ هزار میلیارد تومان است.',
    );
}
export function verifyPayments(db, rows, open) {
    const taken = db.invoices.flatMap((r) => r.payments);
    for (const p of rows) {
        ensure(
            methods[p.method] && amountOk(p.amount) && p.amount > 0,
            'مبلغ هر پرداخت باید عددی مثبت باشد.',
        );
        if (p.method !== 'cash') {
            ensure(banks.includes(p.bank), 'بانک مبدأ را انتخاب کنید.');
            ensure(
                p.method === 'cheque'
                    ? /^\d{16}$/.test(digits(p.ref)) && dateOk(p.due) && p.due >= today
                    : /^\d{4,24}$/.test(digits(p.ref)),
                p.method === 'cheque'
                    ? 'شناسه صیادی ۱۶ رقمی و سررسید معتبر چک از امروز نمونه به بعد لازم است.'
                    : 'شماره پیگیری بانکی را با ۴ تا ۲۴ رقم وارد کنید.',
            );
            ensure(
                !taken.some(
                    (x) =>
                        x.method === p.method &&
                        norm(x.ref) === norm(p.ref) &&
                        (p.method === 'cheque' || (p.bank === x.bank && x.date === today)),
                ),
                'این شناسه چک یا پیگیری بانکی تکراری است.',
            );
            taken.push({ ...p, date: today });
        }
    }
    ensure(sum(rows, (p) => p.amount) <= open, 'مبلغ پرداخت بیشتر از مانده فاکتور است.');
}
export function save(db, r) {
    validate(db, r);
    const copy = structuredClone(r),
        idx = db.invoices.findIndex((x) => x.id === r.id);
    copy.events.push({
        title: idx < 0 ? 'ایجاد پیش‌نویس' : 'ذخیره تغییرات پیش‌نویس',
        by: 'کارشناس خرید',
        date: today,
    });
    if (idx < 0) db.invoices.unshift(copy);
    else db.invoices[idx] = copy;
    return copy;
}
function pay(r, rows) {
    for (const p of rows) {
        r.payments.push({ ...p, date: today });
        r.events.push({ title: 'ثبت ' + methods[p.method], by: 'خزانه‌دار', date: today });
    }
}
export function verifyPurchase(db, r) {
    validate(db, r);
    const status = match(db, r);
    ensure(status.complete, 'برای تأیید مالی، تحویل هر کالا باید دقیقاً با فاکتور برابر باشد.');
    ensure(!status.priceDiff || r.note.trim().length >= 5, 'دلیل اختلاف بهای واحد را در توضیحات بنویسید.');
}
export function post(db, r, rows) {
    verifyPurchase(db, r);
    verifyPayments(db, rows, totals(r).total);
    const copy = structuredClone(r);
    copy.posted = true;
    copy.postDate = today;
    copy.events.push({ title: 'تأیید مالی و صدور سند', by: 'مسئول مالی', date: today });
    pay(copy, rows);
    const idx = db.invoices.findIndex((x) => x.id === r.id);
    if (idx < 0) db.invoices.unshift(copy);
    else db.invoices[idx] = copy;
    return copy;
}
export function settle(db, id, rows) {
    const r = db.invoices.find((x) => x.id === id);
    ensure(r?.posted && rows.length, 'یک روش پرداخت انتخاب کنید.');
    verifyPayments(db, rows, totals(r).open);
    pay(r, rows);
    return r;
}
export function journal(r) {
    const t = totals(r),
        out = [];
    const row = (code, label, debit, credit, group) => out.push({ code, label, debit, credit, group });
    row('1301', 'موجودی کالا', t.stock, 0, 0);
    if (r.tax) row('', 'اعتبار مالیات خرید', r.tax, 0, 0);
    row('2101', vendors[r.vendor], 0, t.total, 0);
    r.payments.forEach((p, i) => {
        row('2101', vendors[r.vendor], p.amount, 0, i + 1);
        const [code, label] = {
            bank: ['1102', p.bank],
            cash: ['1101', 'صندوق مرکزی'],
            cheque: ['2102', 'اسناد پرداختنی'],
        }[p.method];
        row(code, label, 0, p.amount, i + 1);
    });
    return out;
}

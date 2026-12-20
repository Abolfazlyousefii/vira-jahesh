// Standalone, synthetic, single-period ledger. Money is always whole toman.
export const sites = ['انبار مرکزی', 'انبار شعبه'];
export const products = [
    ['گارد سیلیکونی', 'A15 · مشکی', 'محافظ گوشی', 'آرکا', 'Smartphone'],
    ['گارد سیلیکونی', 'A15 · یاسی', 'محافظ گوشی', 'آرکا', 'Smartphone'],
    ['شارژر دیواری', '۲۵ وات · سفید', 'شارژ و کابل', 'ویستا', 'Plug'],
    ['هندزفری بی‌سیم', 'مدل Air · سفید', 'صوتی', 'آوا', 'Headphones'],
    ['کابل شارژ', 'Type-C · یک متر', 'شارژ و کابل', 'ویستا', 'Cable'],
    ['گلس تمام‌صفحه', 'A14 · شفاف', 'محافظ گوشی', 'آرکا', 'Layers'],
    ['پاوربانک', '۱۰ هزار · مشکی', 'شارژ و کابل', 'نوا', 'BatteryCharging'],
    ['هدفون بی‌سیم', 'سری H · سرمه‌ای', 'صوتی', 'آوا', 'Headphones'],
].map(([name, variant, category, brand, icon], i) => ({
    name,
    variant,
    category,
    brand,
    icon,
    sku: [
        '10100000101',
        '10100000102',
        '10200000101',
        '10300000101',
        '10200000201',
        '10100000201',
        '10200000301',
        '10300000201',
    ][i],
}));
export const buyers = [
    'فروشگاه موج',
    'همراه البرز',
    'موبایل آریا',
    'پخش سپهر',
    'دیجیتال آبان',
];
export const sellers = ['نگار احمدی', 'رضا مرادی', 'سارا امینی'];
export const sum = (arr, key) => arr.reduce((s, x) => s + x[key], 0);
export const allocate = (value, qty, out) =>
    Number((BigInt(value) * BigInt(out) + BigInt(qty) / 2n) / BigInt(qty));
export const keyFor = (wh, item) => wh + ':' + item;
const check = (ok, message) => {
    if (!ok) throw new Error(message);
};
export function sample() {
    const events = [];
    function move(day, kind, item, qty, price, wh = 0, extra = {}) {
        const id = 101 + events.length;
        events.push({
            day,
            id,
            kind,
            item,
            qty,
            price,
            wh,
            ...(kind === 'sale'
                ? {
                      invoice: 700 + id,
                      customer: buyers[id % buyers.length],
                      seller: sellers[id % 3],
                  }
                : {}),
            ...extra,
        });
    }
    move(1, 'opening', 0, 100, 100000);
    move(1, 'opening', 0, 40, 107000, 1);
    move(1, 'opening', 1, 80, 115000);
    move(1, 'opening', 2, 75, 385000);
    move(1, 'opening', 3, 35, 680000, 1);
    move(1, 'opening', 4, 180, 75000);
    move(1, 'opening', 5, 60, null);
    move(1, 'opening', 6, 25, 940000);
    move(4, 'buy', 3, 15, 780000, 1, {
        discount: 300000,
        freight: 100000,
        tax: 1140000,
    });
    move(5, 'sale', 2, 15, 520000);
    move(8, 'buy', 4, 120, 82000, 0, { freight: 60000 });
    move(11, 'sale', 3, 10, 960000, 1);
    move(12, 'sale', 1, 20, 179000);
    move(13, 'transfer', 4, 50, null, 0, { to: 1 });
    move(15, 'buy', 0, 100, 140000);
    move(16, 'sale', 6, 8, 1210000);
    move(18, 'sale', 4, 30, 125000, 1);
    move(21, 'buy', 7, 20, null, 1);
    move(23, 'sale', 5, 10, 89000);
    move(26, 'sale', 2, 12, 540000);
    move(28, 'sale', 0, 50, 200000, 0, {
        customer: buyers[0],
        seller: sellers[0],
    });
    const db = {
        events,
        journals: [],
        waiting: [
            {
                id: 912,
                invoice: 912,
                wh: 0,
                item: 1,
                qty: 8,
                price: 180000,
                customer: buyers[2],
                seller: sellers[1],
                day: 29,
            },
        ],
    };
    for (const e of events.filter((e) => e.kind === 'sale' && e.day < 18))
        post(db, [e.id]);
    return db;
}
export function calculate(db) {
    const balances = new Map(),
        rows = [],
        sales = [],
        missing = [];
    let book = 0;
    const journalMap = new Map(
        db.journals.flatMap((j) => j.ids.map((id) => [id, j])),
    );
    for (const e of db.events) {
        const { wh, item, qty, kind } = e;
        const entry = ['buy', 'opening'].includes(kind);
        const balance = (w) => {
            const key = keyFor(w, item);
            if (!balances.has(key))
                balances.set(key, {
                    key,
                    item,
                    wh: w,
                    qty: 0,
                    value: 0,
                    avg: null,
                });
            return balances.get(key);
        };
        const b = balance(wh);
        const apply = (s, inward, cost) => {
            const before = s.qty;
            s.qty += inward ? qty : -qty;
            s.value =
                s.value === null || cost === null
                    ? null
                    : s.value + (inward ? cost : -cost);
            s.avg =
                s.qty && s.value !== null ? allocate(s.value, s.qty, 1) : null;
            rows.push({
                ...e,
                key: s.key,
                inward,
                cost,
                after: s.qty,
                value: s.value,
                avg: s.avg,
                before,
            });
        };
        if (entry) {
            const cost =
                e.price === null
                    ? null
                    : qty * e.price + (e.freight || 0) - (e.discount || 0);
            if (cost === null) missing.push(e);
            else book += cost;
            apply(b, true, cost);
        } else {
            check(b.qty >= qty, 'تعداد خروج از موجودی این انبار بیشتر است.');
            const cost =
                b.value === null ? null : allocate(b.value, b.qty, qty);
            apply(b, false, cost);
            if (kind === 'transfer') apply(balance(e.to), true, cost);
            else {
                const journal = journalMap.get(e.id);
                sales.push({
                    ...e,
                    cost,
                    journal,
                    revenue: e.price * qty,
                    profit: cost === null ? null : e.price * qty - cost,
                });
            }
        }
    }
    const stock = [...balances.values()],
        value = sum(
            stock.filter((s) => s.value !== null),
            'value',
        );
    const known = sales.filter((s) => s.cost !== null),
        done = known.filter((s) => s.journal);
    book -= sum(db.journals, 'amount');
    return {
        rows,
        stock,
        sales,
        missing,
        value,
        book,
        gap: book - value,
        cogs: sum(done, 'cost'),
        confirmed: sum(done, 'profit'),
        estimated: sum(known, 'profit'),
        pending: known.filter((s) => !s.journal),
        unknown: sales.filter((s) => s.cost === null),
    };
}
export function post(db, ids) {
    check(
        ids.length && new Set(ids).size === ids.length,
        'حواله‌های انتخابی معتبر نیستند.',
    );
    const { pending } = calculate(db);
    const selected = pending.filter((s) => ids.includes(s.id));
    check(
        selected.length === ids.length,
        'برای هر حواله فقط یک سند با بهای مشخص قابل ثبت است.',
    );
    const j = {
        id: 401 + db.journals.length,
        ids: [...ids],
        amount: sum(selected, 'cost'),
        day: Math.max(...selected.map((s) => s.day)),
    };
    db.journals.push(j);
    return j;
}
function valid(value, max = 1000000000, min = 0) {
    check(
        Number.isSafeInteger(value) && value >= min && value <= max,
        'مقدار واردشده خارج از محدوده است.',
    );
}
export function resolveCost(db, id, price) {
    valid(price, 1000000000, 1);
    const e = db.events.find(
        (e) =>
            e.id === id &&
            ['opening', 'buy'].includes(e.kind) &&
            e.price === null,
    );
    check(e, 'این مبنا قبلاً تکمیل شده است.');
    e.price = price;
}
export function add(db, data) {
    const {
        wh,
        item,
        kind,
        qty,
        price,
        to,
        freight = 0,
        tax = 0,
        discount = 0,
    } = data;
    valid(wh, sites.length - 1);
    valid(item, products.length - 1);
    valid(qty, 10000, 1);
    check(
        ['sale', 'transfer', 'buy', 'opening'].includes(kind),
        'نوع گردش معتبر نیست.',
    );
    const b = calculate(db).stock.find((s) => s.key === keyFor(wh, item));
    if (kind === 'buy')
        check(
            b?.value !== null,
            'ابتدا ورودی بدون بها را در تطبیق انبار و دفتر تکمیل کنید.',
        );
    if (kind === 'opening')
        check(
            !b,
            'این کالا در انبار انتخابی سابقه دارد. برای موجودی جدید خرید ثبت کنید.',
        );
    if (kind === 'transfer' || kind === 'sale') {
        check(b && b.qty >= qty, 'موجودی این انبار برای خروج کافی نیست.');
        check(
            b.value !== null,
            'ابتدا بهای مبنای کالا را در بخش تطبیق تکمیل کنید.',
        );
    }
    if (kind === 'transfer') {
        valid(to, sites.length - 1);
        check(to !== wh, 'مبدأ و مقصد باید متفاوت باشند.');
        const target = calculate(db).stock.find(
            (s) => s.key === keyFor(to, item),
        );
        check(
            target?.value !== null,
            'ابتدا بهای مبنای انبار مقصد را تکمیل کنید.',
        );
    } else valid(price, 1000000000, 1);
    if (kind === 'buy') {
        for (const n of [freight, tax, discount]) valid(n);
        check(
            discount <= qty * (price - 1),
            'پس از تخفیف باید برای هر واحد دست‌کم یک تومان باقی بماند.',
        );
    }
    const id = 101 + db.events.length;
    const event = { ...data, id, day: kind === 'opening' ? 1 : 29 };
    if (kind === 'sale') event.invoice = data.invoice ?? 1000 + id;
    check(
        db.events.length < 200,
        'ظرفیت گردش‌های آزمایشی تکمیل است. دمو را بازنشانی کنید.',
    );
    if (kind === 'opening') db.events.unshift(event);
    else db.events.push(event);
    return event;
}
export function dispatch(db, id) {
    const p = db.waiting.find((x) => x.id === id);
    check(p, 'این فاکتور قبلاً ارسال شده است.');
    const e = add(db, { ...p, kind: 'sale' });
    db.waiting = db.waiting.filter((x) => x !== p);
    return e;
}
export function groupSales(sales, key) {
    const groups = new Map();
    for (const x of sales) {
        const id = key === 'category' ? products[x.item].category : x[key];
        if (!groups.has(id))
            groups.set(id, {
                id,
                rows: [],
                cost: 0,
                revenue: 0,
                profit: 0,
                unknown: 0,
                pending: 0,
            });
        const g = groups.get(id);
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
    return [...groups.values()].sort((a, b) => b.profit - a.profit);
}

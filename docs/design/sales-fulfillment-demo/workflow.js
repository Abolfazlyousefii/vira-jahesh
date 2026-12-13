const items = {
    lamp: ['چراغ رومیزی آوا', '10100002101', 3250000],
    wall: ['چراغ دیواری هور', '10100001302', 2450000],
    bulb: ['لامپ روشنایی آفتاب', '10100004201', 650000],
    cable: ['کابل روکش‌دار سپهر', '10100008601', 485000],
    pendant: ['چراغ آویز آذین', '10100001901', 9720000],
};

const stages = {
    finance: 'بررسی مالی', pick: 'جمع‌آوری', pack: 'بسته‌بندی', ship: 'ارسال',
};

function make(number, customer, seller, time, plan, entries, stage = 'finance') {
    return {
        number, customer, seller, time, plan, stage,
        items: entries.map(([key, qty]) => {
            const [name, sku, price] = items[key];
            return { name, sku, price, qty, checked: ['pack', 'ship', 'done'].includes(stage) };
        }),
        payments: [], journal: null, approved: null, boxes: null, outbound: null, shortage: '', returnReason: '',
        history: [{ title: 'ارسال فاکتور به مالی', actor: seller, time }],
    };
}

export function createDemo() {
    const orders = [
        make('10481', 'خانهٔ روشن', 'نازنین احمدی', '۱۰:۴۲', 'mixed', [['lamp', 4], ['wall', 4], ['bulb', 3]]),
        make('10480', 'بازرگانی سپهر', 'آرمان رضایی', '۱۰:۲۶', 'cheque', [['pendant', 2], ['bulb', 6]]),
        make('10479', 'فروشگاه هور', 'نازنین احمدی', '۰۹:۵۸', 'cash', [['wall', 3], ['cable', 5]]),
        make('10478', 'گالری آذین', 'مهدی فرهمند', '۰۹:۳۴', 'mixed', [['lamp', 2], ['pendant', 1]]),
        make('10477', 'روشنایی ماهور', 'مهدی فرهمند', '۰۹:۱۲', 'cash', [['lamp', 3], ['bulb', 8]], 'pick'),
        make('10476', 'فروشگاه آبان', 'آرمان رضایی', '۰۸:۵۸', 'cheque', [['wall', 2], ['bulb', 5]], 'pick'),
        make('10475', 'بازرگانی آفتاب', 'آرمان رضایی', '۰۸:۴۶', 'cash', [['cable', 8], ['wall', 4]], 'pack'),
        make('10474', 'نورآوران آریا', 'نازنین احمدی', '۰۸:۳۵', 'cash', [['lamp', 5]], 'ship'),
        make('10473', 'گالری پرتو', 'نازنین احمدی', '۰۸:۱۵', 'cash', [['pendant', 2]], 'done'),
        make('10472', 'الکتریکی سامان', 'آرمان رضایی', '۰۸:۰۲', 'cheque', [['cable', 3]], 'returned'),
    ];
    orders[0].payments.push({ kind: 'cash', amount: 8000000, ref: 'RC-2317' });
    orders[2].payments.push({ kind: 'cash', amount: formatBalance(orders[2]).total, ref: 'RC-2301' });

    const completedStages = ['pick', 'pack', 'ship', 'done'];
    for (const order of orders.filter(item => completedStages.includes(item.stage))) {
        const total = formatBalance(order).total;
        order.payments.push(order.plan === 'cheque'
            ? { kind: 'cheque', amount: total, ref: '22004321', due: '1405/10/15' }
            : { kind: 'cash', amount: total, ref: `RC-${order.number}` });
        order.journal = `AC-${order.number}`;
        order.approved = { actor: 'سارا امینی', time: order.time };
        order.history.push({ title: 'تأیید مالی و تحویل به انبار', ...order.approved });
        if (order.stage === 'ship' || order.stage === 'done') order.boxes = 2;
        if (order.stage === 'done') order.outbound = { number: `WH-${order.number}`, method: 'courier', ref: 'QA-3128' };
    }
    orders.at(-1).returnReason = 'شرایط پرداخت و تاریخ سررسید بازبینی شود.';
    orders.at(-1).history.push({ title: 'بازگشت برای اصلاح', actor: 'سارا امینی', time: '۰۸:۲۱' });
    return orders;
}

export function formatBalance(order) {
    const total = order.items.reduce((sum, item) => sum + item.qty * item.price, 0);
    const cash = order.payments.filter(item => item.kind === 'cash').reduce((sum, item) => sum + item.amount, 0);
    const cheques = order.payments.filter(item => item.kind === 'cheque').reduce((sum, item) => sum + item.amount, 0);
    return { total, cash, cheques, remaining: total - cash - cheques };
}

function require(condition, message) {
    if (!condition) throw new Error(message);
}

export function changeOrder(order, action, input = {}) {
    const allowed = {
        finance: ['payment', 'journal', 'approve', 'return'], pick: ['pickItem', 'finishPick', 'shortage', 'resolveShortage'],
        pack: ['pack'], ship: ['ship'], returned: ['resubmit'], done: [],
    };
    require(allowed[order.stage].includes(action), 'این اقدام در مرحلهٔ فعلی مجاز نیست.');
    const { remaining } = formatBalance(order);
    const time = new Intl.DateTimeFormat('fa-IR', { timeZone: 'Asia/Tehran', hour: '2-digit', minute: '2-digit', hour12: false }).format();
    const log = (title, actor) => order.history.push({ title, actor, time });

    switch (action) {
        case 'payment': {
            const { kind, amount, ref, due } = input;
            require(!order.journal, 'سند حسابداری این فاکتور ثبت شده است.');
            require(kind === 'cash' || kind === 'cheque', 'روش دریافت معتبر را انتخاب کنید.');
            require(Number.isSafeInteger(amount) && amount > 0 && amount <= remaining, 'مبلغ باید بیشتر از صفر و حداکثر برابر مانده باشد.');
            if (kind === 'cheque') {
                require(/^\d{6,16}$/.test(ref ?? ''), 'شماره چک را با ۶ تا ۱۶ رقم وارد کنید.');
                require(/^14\d{2}\/(0[1-9]|1[0-2])\/(0[1-9]|[12]\d|3[01])$/.test(due ?? ''), 'سررسید را با قالب ۱۴۰۵/۱۰/۱۵ وارد کنید.');
                const [, month, day] = due.split('/').map(Number);
                require(month <= 6 || day <= 30, 'روز سررسید در ماه انتخابی معتبر نیست.');
                require(!order.payments.some(item => item.kind === 'cheque' && item.ref === ref), 'این شماره چک قبلاً ثبت شده است.');
            }
            order.payments.push({ kind, amount, ref, due });
            log(kind === 'cash' ? 'ثبت دریافت نقدی' : 'ثبت چک در انتظار وصول', 'سارا امینی');
            break;
        }
        case 'journal':
            require(remaining === 0, 'ابتدا دریافت‌ها و چک‌ها را تکمیل کنید.');
            require(!order.journal, 'سند حسابداری این فاکتور قبلاً ثبت شده است.');
            order.journal = `AC-${order.number}`;
            log('ثبت سند حسابداری نمونه', 'سارا امینی');
            break;
        case 'approve':
            require(remaining === 0, 'ابتدا دریافت‌ها و چک‌ها را تکمیل کنید.');
            require(order.journal, 'ابتدا سند حسابداری نمونه را ثبت کنید.');
            order.approved = { actor: 'سارا امینی', time };
            order.stage = 'pick';
            log('تأیید مالی و تحویل به انبار', order.approved.actor);
            break;
        case 'return':
            require(!order.journal, 'برای سند ثبت‌شده، گردش اصلاح اسناد مالی لازم است.');
            require(input.reason?.trim(), 'دلیل بازگشت را وارد کنید.');
            order.returnReason = input.reason.trim();
            order.stage = 'returned';
            log('بازگشت برای اصلاح', 'سارا امینی');
            break;
        case 'resubmit':
            order.stage = 'finance';
            order.returnReason = '';
            log('ارسال مجدد به مالی', order.seller);
            break;
        case 'pickItem':
            require(order.approved && order.items[input.index], 'این قلم در فهرست جمع‌آوری نیست.');
            order.items[input.index].checked = Boolean(input.checked);
            break;
        case 'shortage':
            require(input.reason?.trim(), 'شرح کسری را وارد کنید.');
            order.shortage = input.reason.trim();
            log('ثبت کسری جمع‌آوری', 'امین رستمی');
            break;
        case 'resolveShortage':
            order.shortage = '';
            log('رفع کسری جمع‌آوری', 'امین رستمی');
            break;
        case 'finishPick':
            require(order.approved && !order.shortage, 'پیش از تحویل، کسری ثبت‌شده را بررسی کنید.');
            require(order.items.every(item => item.checked), 'ابتدا همهٔ اقلام جمع‌آوری‌شده را علامت بزنید.');
            order.stage = 'pack';
            log('اتمام جمع‌آوری و تحویل به بسته‌بندی', 'امین رستمی');
            break;
        case 'pack':
            require(Number.isInteger(input.boxes) && input.boxes >= 1 && input.boxes <= 99, 'تعداد بسته باید بین ۱ و ۹۹ باشد.');
            order.boxes = input.boxes;
            order.stage = 'ship';
            log('کنترل بسته‌ها و تحویل به ارسال', 'سحر کیانی');
            break;
        case 'ship':
            require(['courier', 'freight', 'pickup'].includes(input.method), 'روش تحویل را انتخاب کنید.');
            require(input.method === 'pickup' || input.ref?.trim(), 'کد رهگیری یا شمارهٔ بارنامه را وارد کنید.');
            order.outbound = { number: `WH-${order.number}`, method: input.method, ref: input.ref?.trim() };
            order.stage = 'done';
            log('ثبت خروج و تحویل مرسوله', 'پویان کریمی');
            break;
    }
    return stages[order.stage] ?? (order.stage === 'done' ? 'ارسال‌شده' : 'اصلاح فروش');
}

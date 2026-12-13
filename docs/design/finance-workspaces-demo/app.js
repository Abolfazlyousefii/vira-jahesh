'use strict';

const main = document.querySelector('main');
const dialog = document.querySelector('#operation');
const modalContent = document.querySelector('#modal-content');
const modalTitle = document.querySelector('#modal-title');
const numbers = new Intl.NumberFormat('fa-IR');
const money = amount => numbers.format(amount);
const fa = value => String(value).replace(/[0-9]/g, digit => '۰۱۲۳۴۵۶۷۸۹'[digit]);
const latin = value => String(value).replace(/[۰-۹]/g, digit => String('۰۱۲۳۴۵۶۷۸۹'.indexOf(digit)))
    .replace(/[٠-٩]/g, digit => String('٠١٢٣٤٥٦٧٨٩'.indexOf(digit)));
const normalize = value => latin(value).toLowerCase().replace(/ي/g, 'ی').replace(/ك/g, 'ک').trim();
const code = value => `<bdi dir="ltr">${fa(value)}</bdi>`;
const amount = value => value ? money(value) : '—';

const parties = [
    {key:'101-c', id:'P-000101', name:'فروشگاه سپنتا', role:'customer', city:'تهران', opening:12000000, rows:[
        ['1405/09/04', '146', 'فاکتور فروش نسیه', 100000000, 0],
        ['1405/09/12', '149', 'دریافت بانکی بابت فاکتور', 0, 30000000],
    ]},
    {key:'202-s', id:'P-000202', name:'بازرگانی راه روشن', role:'supplier', city:'کرج', opening:0, rows:[
        ['1405/09/05', '147', 'صورتحساب خرید کالا', 0, 90000000],
        ['1405/09/14', '150', 'پرداخت بانکی به تأمین‌کننده', 32000000, 0],
    ]},
    {key:'303-c', id:'P-000303', name:'فروشگاه آبان', role:'customer', city:'اصفهان', opening:0, rows:[
        ['1405/09/15', '151', 'فروش نسیه', 25600000, 0],
    ]},
    {key:'404-c', id:'P-000404', name:'گروه تجاری سپیدارکوه', role:'customer', city:'شیراز', opening:0, dual:true, rows:[
        ['1405/09/16', '152', 'فروش قطعات', 14500000, 0],
    ]},
    {key:'404-s', id:'P-000404', name:'گروه تجاری سپیدارکوه', role:'supplier', city:'شیراز', opening:-18000000, dual:true, rows:[]},
    {key:'505-c', id:'P-000505', name:'مجموعهٔ خانهٔ نو', role:'customer', city:'مشهد', opening:0, rows:[
        ['1405/09/06', '148', 'فروش کالا', 18000000, 0],
        ['1405/09/17', '154', 'تسویهٔ فروش', 0, 18000000],
    ]},
];
const journals = [
    ['154','1405/09/17','تسویهٔ فروش مجموعهٔ خانهٔ نو','دریافت بانکی',18000000,'posted','505-c'],
    ['—','1405/09/17','هزینهٔ اجارهٔ دفتر','سند دستی',13000000,'draft',''],
    ['152','1405/09/16','فروش قطعات گروه تجاری سپیدارکوه','فروش',14500000,'posted','404-c'],
    ['151','1405/09/15','فروش نسیه به فروشگاه آبان','فروش',25600000,'posted','303-c'],
    ['150','1405/09/14','پرداخت به بازرگانی راه روشن','پرداخت بانکی',32000000,'posted','202-s'],
    ['149','1405/09/12','دریافت وجه از فروشگاه سپنتا','دریافت بانکی',30000000,'posted','101-c'],
    ['148','1405/09/06','فروش کالا به مجموعهٔ خانهٔ نو','فروش',18000000,'posted','505-c'],
    ['147','1405/09/05','صورتحساب بازرگانی راه روشن','خرید',90000000,'posted','202-s'],
    ['146','1405/09/04','فاکتور فروش نسیهٔ فروشگاه سپنتا','فروش',100000000,'posted','101-c'],
];
const chequeStates = {
    held:['نزد صندوق','blue'], bank:['در جریان وصول','amber'], cleared:['وصول / پاس‌شده','teal'],
    endorsed:['واگذارشده به شخص','violet'], returned:['برگشتی','red'], delivered:['تحویل‌شده','blue'],
};
function chequeState(item) {
    if (item[2] === 'cleared') return [item[1] === 'out' ? 'پاس‌شده' : 'وصول‌شده','teal'];
    return chequeStates[item[2]];
}
const cheques = [
    ['CH-0082','in','held','303-c','1405/09/24',16000000,'صندوق دفتر',false],
    ['CH-0081','in','bank','101-c','1405/09/22',44000000,'حساب جاری نمونه',false],
    ['CH-0080','out','delivered','202-s','1405/09/28',25500000,'حساب جاری نمونه',false],
    ['CH-0079','in','endorsed','404-c','1405/09/26',9500000,'تحویل به تأمین‌کننده',false],
    ['CH-0078','out','cleared','404-s','1405/09/13',18000000,'حساب جاری نمونه',false],
    ['CH-0077','in','returned','101-c','1405/09/12',20000000,'بازگشت از بانک',false],
    ['CH-0076','in','cleared','505-c','1405/09/10',12000000,'حساب تجاری نمونه',false],
    ['CH-0075','in','held','404-c','1405/10/12',50000000,'امانت واحد مالی',true],
];
const chart = [
    ['1','دارایی‌ها',[
        ['11','وجه نقد و بانک',[['1101','صندوق','بدهکار','صندوق'],['1102','بانک','بدهکار','حساب بانکی'],['1103','وجوه در راه کارت‌خوان','بدهکار','پایانهٔ کارت‌خوان']]],
        ['12','مطالبات تجاری',[['1201','حساب‌های دریافتنی تجاری','بدهکار','شخص · الزامی'],['1202','اسناد دریافتنی','بدهکار','شخص · الزامی']]],
        ['13','موجودی کالا',[['1301','موجودی کالای بازرگانی','بدهکار','انبار']]],
    ]],
    ['2','بدهی‌ها',[['21','بدهی‌های تجاری',[['2101','حساب‌های پرداختنی تجاری','بستانکار','شخص · الزامی'],['2102','اسناد پرداختنی','بستانکار','شخص · الزامی']]]]],
    ['3','حقوق مالکانه',[['30','سرمایه',[['3001','سرمایهٔ مالک','بستانکار','اختیاری']]]]],
    ['4','درآمدها',[['40','درآمد عملیاتی',[['4001','فروش کالا','بستانکار','اختیاری']]]]],
    ['5','بهای تمام‌شده',[['50','بهای فروش',[['5001','بهای کالای فروش‌رفته','بدهکار','انبار']]]]],
    ['6','هزینه‌ها',[['60','هزینه‌های عملیاتی',[['6001','اجاره','بدهکار','مرکز هزینه']]]]],
];
const roleLabel = role => role === 'customer' ? 'مشتری' : 'تأمین‌کننده';
const roleTone = role => role === 'customer' ? 'blue' : 'teal';
const partyByKey = key => parties.find(party => party.key === key);
const metricState = {
    parties: {role:'all', side:'all', search:''},
    journals: {status:'all', search:''},
    cheques: {direction:'all', status:'all', search:''},
};
let route = 'overview';
let opener;

function statement(party) {
    let balance = party.opening;
    const movements = party.rows.map(([date, id, label, debit, credit]) => {
        balance += debit - credit;
        return {date, id, label, debit, credit, balance};
    });
    return {
        balance, movements,
        debit: movements.reduce((total, item) => total + item.debit, 0),
        credit: movements.reduce((total, item) => total + item.credit, 0),
    };
}

function head(title, description, actions = '') {
    return `<header class="page-head"><div><h1>${title}</h1><p>${description}</p></div><div class="actions">${actions}</div></header>`;
}

function action(label, mode, party = '') {
    return `<button class="button primary" type="button" data-form="${mode}" data-party="${party}"><span class="plus" aria-hidden="true">+</span> ${label}</button>`;
}

function tag(text, tone) {
    return `<span class="tag" data-tone="${tone}">${text}</span>`;
}

function metric({label, value, note, tone, link, flag}) {
    const attributes = flag ? `data-status-card="${flag}" aria-pressed="${metricState.cheques.status === flag}"` : '';
    const content = `<span class="label">${label}</span><strong>${value}</strong><small>${note}</small>`;
    const classes = `class="metric" data-tone="${tone}"`;
    if (flag) return `<button type="button" ${classes} ${attributes}>${content}</button>`;
    if (link) return `<a href="${link}" ${classes}>${content}</a>`;
    return `<article ${classes}>${content}</article>`;
}

function rowEmpty(columns) {
    return `<tr><td class="empty" colspan="${columns}">موردی پیدا نشد.</td></tr>`;
}

function table(label, columns, rows, extra = '') {
    return `<p class="table-mobile-note">برای دیدن همهٔ ستون‌ها، جدول را افقی جابه‌جا کنید.</p>
        <div class="table-zone" tabindex="0" role="region" aria-label="${label}"><table class="tall-table ${extra}">
            <thead><tr>${columns.map(([title, numeric]) => `<th scope="col" ${numeric ? 'class="num"' : ''}>${title}</th>`).join('')}</tr></thead>
            <tbody id="results">${rows}</tbody>
        </table></div>`;
}

function tabs(key, items, selected) {
    return `<div class="filter-tabs" aria-label="فیلتر فهرست">${items.map(([value, name]) =>
        `<button type="button" data-filter="${key}" data-value="${value}" aria-pressed="${selected === value}">${name}</button>`).join('')}</div>`;
}

function search(placeholder, value) {
    const escaped = value.replace(/[&"<>]/g, symbol => ({'&':'&amp;','"':'&quot;','<':'&lt;','>':'&gt;'}[symbol]));
    return `<input type="search" data-search aria-label="${placeholder}" placeholder="${placeholder}" value="${escaped}" maxlength="100">`;
}

function balanceLabel(balance) {
    if (!balance) return money(0);
    return `${money(Math.abs(balance))} <small>${balance > 0 ? 'بدهکار' : 'بستانکار'}</small>`;
}

function viewOverview() {
    const receivable = parties.reduce((sum, party) => sum + Math.max(0, statement(party).balance), 0);
    const payable = parties.reduce((sum, party) => sum + Math.max(0, -statement(party).balance), 0);
    const inBank = cheques.filter(item => item[2] === 'bank');
    return `${head('نمای کلی مالی', 'وضعیت اشخاص، اسناد و چک‌ها در سال مالی انتخاب‌شده', action('سند جدید','journal'))}
        <div class="metrics">
            ${metric({label:'ماندهٔ بدهکار اشخاص',value:money(receivable),note:'تومان · مشاهدهٔ گردش اشخاص',tone:'blue',link:'#parties/debit'})}
            ${metric({label:'ماندهٔ بستانکار اشخاص',value:money(payable),note:'تومان · مشاهدهٔ گردش اشخاص',tone:'teal',link:'#parties/credit'})}
            ${metric({label:'چک‌های در جریان وصول',value:money(inBank.reduce((total,item) => total + item[5],0)),note:'تومان · مشاهدهٔ صف وصول',tone:'amber',link:'#cheques/bank'})}
        </div>
        <div class="card-grid">
            <section class="surface"><div class="surface-head"><h2>نیازمند اقدام</h2></div>
                <ul class="queue">
                    <li><a href="#journals/draft"><span>بررسی پیش‌نویس سند</span>${tag('۱ سند','amber')}</a></li>
                    <li><a href="#cheques/bank"><span>پیگیری نتیجهٔ وصول</span>${tag(fa(inBank.length)+' چک','blue')}</a></li>
                    <li><a href="#cheques/returned"><span>رسیدگی به چک برگشتی</span>${tag(fa(cheques.filter(item => item[2] === 'returned').length)+' چک','red')}</a></li>
                </ul>
            </section>
            <section class="surface"><div class="surface-head"><h2>سال مالی</h2>${tag('باز','teal')}</div>
                <div class="context"><h3>سال مالی ۱۴۰۵</h3><p>از ۱۴۰۵/۰۱/۰۱ تا ۱۴۰۵/۱۲/۲۹</p><p>واحد مبالغ · تومان</p><a class="button low" href="#chart">مشاهدهٔ کدینگ</a></div>
            </section>
        </div>`;
}

function partyRows() {
    const filter = metricState.parties;
    return parties.map(party => ({party,result:statement(party)}))
        .filter(({party,result}) => (filter.role === 'all' || filter.role === party.role)
            && (filter.side === 'all' || (filter.side === 'debit' && result.balance > 0) || (filter.side === 'credit' && result.balance < 0))
            && normalize(`${party.name} ${party.id} ${party.city}`).includes(normalize(filter.search)))
        .map(({party,result}) => {
            return `<tr>
                <td><div class="row-start"><span class="avatar" data-tone="${party.dual ? 'violet' : roleTone(party.role)}" aria-hidden="true">${party.name[0]}</span>
                    <div><a class="identity-link" href="#parties/${party.key}">${party.name}</a><span class="subline">${code(party.id)} · ${party.city}</span></div></div></td>
                <td>${tag(roleLabel(party.role),roleTone(party.role))}</td>
                <td class="num">${balanceLabel(party.opening)}</td><td class="num">${amount(result.debit)}</td><td class="num">${amount(result.credit)}</td>
                <td class="num balance" data-tone="${result.balance < 0 ? 'red' : 'blue'}">${balanceLabel(result.balance)}</td>
                <td><a class="button low link" href="#parties/${party.key}">ریز گردش</a></td>
            </tr>`;
        }).join('') || rowEmpty(7);
}

function viewParties() {
    return `${head('گردش حساب اشخاص','ماندهٔ مشتریان و تأمین‌کنندگان · تومان',action('عملیات مالی جدید','party'))}
        <section class="surface">
            <div class="toolbar">${tabs('role',[['all','همهٔ اشخاص'],['customer','مشتریان'],['supplier','تأمین‌کنندگان']],metricState.parties.role)}
                <div class="filters">
                    ${search('نام، شهر یا کد شخص',metricState.parties.search)}
                    <select class="balance-filter" data-balance aria-label="وضعیت مانده">
                        ${[['all','همهٔ مانده‌ها'],['debit','فقط بدهکار'],['credit','فقط بستانکار']].map(([value,label]) =>
                            `<option value="${value}" ${metricState.parties.side === value ? 'selected' : ''}>${label}</option>`).join('')}
                    </select>
                </div>
            </div>
            ${table('ماندهٔ اشخاص',[['شخص'],['نقش'],['ماندهٔ اول دوره',true],['گردش بدهکار',true],['گردش بستانکار',true],['ماندهٔ پایان',true],['عملیات']],partyRows(),'party-table')}
        </section>`;
}

function viewParty(party) {
    const result = statement(party);
    const rows = result.movements.map(item => `<tr><td>${code(item.date)}</td><td>${item.label}</td>
        <td><a class="button low link" href="#journal/${item.id}">${code(item.id)}</a></td><td class="num">${amount(item.debit)}</td>
        <td class="num">${amount(item.credit)}</td><td class="num balance">${balanceLabel(item.balance)}</td></tr>`).join('');
    const other = parties.find(item => item.id === party.id && item.role !== party.role);
    return `${head(party.name,`${roleLabel(party.role)} · ${fa(party.id)} · ${party.city}`,
        '<a class="button" href="#parties">بازگشت به اشخاص</a>'+action(party.role === 'customer' ? 'ثبت دریافت' : 'ثبت پرداخت','party',party.key))}
        ${other ? `<a class="button link" href="#parties/${other.key}">گردش همین شخص در نقش ${roleLabel(other.role)}</a>` : ''}
        <div class="metrics">
            ${metric({label:'ماندهٔ اول دوره',value:balanceLabel(party.opening),note:'تومان',tone:'blue'})}
            ${metric({label:'گردش دوره',value:money(result.debit)+' / '+money(result.credit),note:'بدهکار / بستانکار · تومان',tone:'teal'})}
            ${metric({label:'ماندهٔ پایان دوره',value:balanceLabel(result.balance),note:'تومان',tone:result.balance < 0 ? 'red' : 'blue'})}
        </div>
        <section class="surface"><div class="surface-head"><h2>ریز گردش قطعی</h2><span class="minor">از دید دفتر ویرا · تومان</span></div>
            ${table('ریز گردش شخص',[['تاریخ'],['رویداد'],['سند'],['بدهکار',true],['بستانکار',true],['مانده پس از ثبت',true]],rows || rowEmpty(6))}
        </section>`;
}

function journalRows() {
    const filter = metricState.journals;
    return journals.map((item, index) => ({item,index})).filter(({item}) => (filter.status === 'all' || item[5] === filter.status)
        && normalize(`${item[0]} ${item[2]} ${item[3]}`).includes(normalize(filter.search)))
        .map(({item,index}) => `<tr><td><a class="identity-link" aria-label="مشاهدهٔ سند ${fa(item[0])}" href="#journal/${item[0] === '—' ? 'draft-'+index : item[0]}">${code(item[0])}</a><span class="subline">${code(item[1])}</span></td>
            <td><strong>${item[2]}</strong></td><td>${item[3]}</td>
            <td class="num">${money(item[4])}</td><td>${tag(item[5] === 'posted' ? 'قطعی' : 'پیش‌نویس',item[5] === 'posted' ? 'teal' : 'amber')}</td>
            <td><a class="button low link" href="#journal/${item[0] === '—' ? 'draft-'+index : item[0]}">مشاهده</a></td></tr>`).join('') || rowEmpty(6);
}

function viewJournals() {
    return `${head('اسناد حسابداری','سندهای دستی و اسناد مرتبط با عملیات · تومان',action('سند جدید','journal'))}
        <section class="surface"><div class="toolbar">
            ${tabs('status',[['all','همهٔ اسناد'],['posted','قطعی'],['draft','پیش‌نویس']],metricState.journals.status)}
            ${search('شماره، شرح یا منشأ سند',metricState.journals.search)}
        </div>${table('فهرست اسناد',[['شماره / تاریخ'],['شرح سند'],['منشأ'],['جمع سند',true],['وضعیت'],['عملیات']],journalRows(),'journal-table')}</section>`;
}

function journalAccounts(item) {
    const source = item[3];
    if (source === 'خرید') return ['موجودی کالای بازرگانی','حساب‌های پرداختنی تجاری'];
    if (source === 'دریافت بانکی') return ['بانک','حساب‌های دریافتنی تجاری'];
    if (source === 'پرداخت بانکی') return ['حساب‌های پرداختنی تجاری','بانک'];
    if (source === 'فروش') return ['حساب‌های دریافتنی تجاری','فروش کالا'];
    return ['هزینهٔ اجاره','حساب‌های پرداختنی'];
}

function viewJournal(item) {
    const party = partyByKey(item[6]);
    const [debit, credit] = journalAccounts(item);
    const detailRows = `<tr><td>${debit}</td><td>${party && (debit.includes('دریافتنی') || debit.includes('پرداختنی')) ? party.name : '—'}</td><td class="num">${money(item[4])}</td><td class="num">—</td></tr>
        <tr><td>${credit}</td><td>${party && (credit.includes('دریافتنی') || credit.includes('پرداختنی')) ? party.name : '—'}</td><td class="num">—</td><td class="num">${money(item[4])}</td></tr>`;
    return `${head(item[0] === '—' ? 'پیش‌نویس سند' : 'سند حسابداری '+fa(item[0]),item[2],'<a class="button" href="#journals">بازگشت به اسناد</a>')}
        <section class="surface"><div class="surface-head"><h2>اقلام سند</h2>${tag(item[5] === 'posted' ? 'قطعی' : 'پیش‌نویس',item[5] === 'posted' ? 'teal' : 'amber')}</div>
            <div class="statement-facts"><span>تاریخ · ${code(item[1])}</span><span>منشأ · <strong>${item[3]}</strong></span></div>
            ${table('ردیف‌های سند',[['حساب معین'],['تفصیلی شخص'],['بدهکار · تومان',true],['بستانکار · تومان',true]],detailRows)}
        </section>
        ${party ? `<div><a class="button link" href="#parties/${party.key}">مشاهدهٔ گردش ${party.name}</a></div>` : ''}`;
}

function chequeRows() {
    const filter = metricState.cheques;
    return cheques.filter(item => (filter.direction === 'all' || item[1] === filter.direction || (filter.direction === 'guarantee' && item[7]))
        && (filter.status === 'all' || item[2] === filter.status)
        && normalize(`${item[0]} ${partyByKey(item[3]).name} ${item[6]}`).includes(normalize(filter.search)))
        .map(item => {
            const [status,tone] = chequeState(item);
            return `<tr><td><a class="identity-link" href="#cheque/${item[0]}">${code(item[0])}</a><span class="subline">${item[1] === 'in' ? 'دریافتی' : 'پرداختی'}${item[7] ? ' · تضمینی' : ''}</span></td>
                <td><strong>${partyByKey(item[3]).name}</strong><span class="subline">${item[6]}</span></td>
                <td>${code(item[4])}</td><td class="num">${money(item[5])}</td><td>${tag(status,tone)}</td>
                <td><a class="button low link" href="#cheque/${item[0]}">پروندهٔ چک</a></td></tr>`;
        }).join('') || rowEmpty(6);
}

function viewCheques() {
    const captions = {held:'نزد واحد مالی',bank:'واگذارشده به بانک',cleared:'با اعلام نتیجه نهایی',endorsed:'خرج چک دریافتی',returned:'نیازمند پیگیری'};
    return `${head('چک‌های حسابداری','چک را با نوع، سررسید و وضعیت پیگیری کنید.',action('ثبت چک','cheque'))}
        <div class="metrics cheque-metrics">${Object.entries(captions).map(([key,note]) => metric({
            label:chequeStates[key][0],value:fa(cheques.filter(item => item[2] === key).length)+' چک',note,tone:chequeStates[key][1],flag:key,
        })).join('')}</div>
        <section class="surface"><div class="surface-head"><h2>دفتر چک</h2><button type="button" class="button low" data-reset>نمایش همهٔ چک‌ها</button></div>
            <div class="toolbar">
                ${tabs('direction',[['all','همه'],['in','دریافتی'],['out','پرداختی'],['guarantee','تضمینی']],metricState.cheques.direction)}
                ${search('شماره چک، طرف‌حساب یا محل',metricState.cheques.search)}
            </div>${table('فهرست چک‌ها',[['شماره / نوع'],['طرف‌حساب / محل'],['سررسید'],['مبلغ · تومان',true],['وضعیت'],['عملیات']],chequeRows(),'cheque-table')}
        </section>`;
}

function viewCheque(item) {
    const [status,tone] = chequeState(item);
    const party = partyByKey(item[3]);
    return `${head('پروندهٔ چک '+fa(item[0]),party.name,'<a class="button" href="#cheques">بازگشت به دفتر چک</a>')}
        <div class="metrics">
            ${metric({label:'مبلغ',value:money(item[5]),note:'تومان',tone:'blue'})}
            ${metric({label:'سررسید',value:code(item[4]),note:item[1] === 'in' ? 'دریافتی' : 'پرداختی',tone:'amber'})}
            ${metric({label:'وضعیت داخلی',value:status,note:item[6],tone})}
        </div>
        <div class="card-grid">
            <section class="surface"><div class="surface-head"><h2>سابقهٔ رسیدگی</h2></div><ol class="history"><li>ثبت اطلاعات چک در خزانه</li><li>${status} · ${item[6]}</li></ol></section>
            <section class="surface"><div class="surface-head"><h2>طرف‌حساب و صیاد</h2></div><div class="context"><h3>${party.name}</h3>
                <p>وضعیت صیاد · استعلام در محیط نمونه انجام نمی‌شود.</p><a class="button low" href="#parties/${party.key}">گردش این طرف‌حساب</a></div></section>
        </div>`;
}

function chartDetails(accountId) {
    for (const [groupCode,group,parents] of chart) {
        for (const [parentCode,parent,accounts] of parents) {
            const entry = accounts.find(account => account[0] === accountId);
            if (entry) {
                return `<div class="surface-head"><h2>${entry[1]}</h2>${tag('معین · قابل ثبت','teal')}</div>
                    <dl class="definition"><div><dt>کد حساب</dt><dd>${code(entry[0])}</dd></div><div><dt>گروه</dt><dd>${code(groupCode)} · ${group}</dd></div>
                    <div><dt>حساب کل</dt><dd>${code(parentCode)} · ${parent}</dd></div><div><dt>ماهیت معمول</dt><dd>${entry[2]}</dd></div>
                    <div><dt>تفصیلی پیشنهادی</dt><dd>${entry[3]}</dd></div></dl>`;
            }
        }
    }
    return '';
}

function viewChart() {
    const navigation = chart.map(([groupCode,group,parents],index) => `<details ${index === 0 ? 'open' : ''}><summary>${code(groupCode)} · ${group}</summary>
        ${parents.map(([parentCode,parent,accounts]) => `<div class="tree-path"><p>${code(parentCode)} · ${parent}</p>
            ${accounts.map(account => `<button type="button" data-chart="${account[0]}" aria-pressed="${account[0] === '1201'}">${code(account[0])} · ${account[1]}</button>`).join('')}</div>`).join('')}
        </details>`).join('');
    return `${head('کدینگ حساب‌ها','الگوی پیشنهادی بازرگانی · گروه، کل و معین')}
        <div class="chart-layout"><section class="surface"><div class="surface-head"><h2>درخت حساب‌ها</h2></div><div class="tree">${navigation}</div></section>
            <div><section class="surface" id="chart-detail" aria-live="polite">${chartDetails('1201')}</section>
                <p class="warn">اشخاص در تفصیلی انتخاب می‌شوند. هر مشتری کد معین جداگانه نمی‌گیرد.</p></div>
        </div>`;
}

function render() {
    const [target,key] = (location.hash.slice(1) || 'overview').split('/');
    route = target;
    let output;
    if (target === 'parties') {
        const party = partyByKey(key);
        if (key === 'debit' || key === 'credit') Object.assign(metricState.parties,{side:key,role:'all',search:''});
        output = party ? viewParty(party) : viewParties();
    } else if (target === 'journals') {
        if (key === 'draft') Object.assign(metricState.journals,{status:'draft',search:''});
        output = viewJournals();
    } else if (target === 'journal') {
        const item = key?.startsWith('draft-') ? journals[Number(key.slice(6))] : journals.find(row => row[0] === key);
        output = item ? viewJournal(item) : viewJournals();
    } else if (target === 'cheques') {
        if (chequeStates[key]) Object.assign(metricState.cheques,{status:key,direction:'all',search:''});
        output = viewCheques();
    } else if (target === 'cheque') {
        const item = cheques.find(row => row[0] === key);
        output = item ? viewCheque(item) : viewCheques();
    } else {
        route = target === 'chart' ? 'chart' : 'overview';
        output = route === 'chart' ? viewChart() : viewOverview();
    }
    const nav = ({journal:'journals',cheque:'cheques'})[route] || route;
    document.querySelectorAll('[data-nav]').forEach(link => {
        if (link.dataset.nav === nav) {
            link.setAttribute('aria-current','page');
            document.querySelector('#active-section').textContent = link.childNodes[link.childNodes.length - 1].textContent.trim();
        } else link.removeAttribute('aria-current');
    });
    main.innerHTML = output;
}

function refreshRows() {
    const rows = ({parties:partyRows,journals:journalRows,cheques:chequeRows})[route];
    if (!rows) return;
    main.querySelector('#results').innerHTML = rows();
    main.querySelectorAll('[data-filter]').forEach(button => button.setAttribute('aria-pressed',String(metricState[route][button.dataset.filter] === button.dataset.value)));
    main.querySelectorAll('[data-status-card]').forEach(button => button.setAttribute('aria-pressed',String(metricState.cheques.status === button.dataset.statusCard)));
}

function openOperation(trigger) {
    opener = trigger;
    const mode = trigger.dataset.form;
    const party = partyByKey(trigger.dataset.party);
    modalTitle.textContent = ({journal:'سند حسابداری جدید',party:'عملیات مالی برای شخص',cheque:'ثبت چک'})[mode];
    const partyOptions = parties.map(item => `<option value="${item.key}" ${party?.key === item.key ? 'selected' : ''}>${item.name} · ${roleLabel(item.role)}</option>`).join('');
    let fields;
    if (mode === 'journal') {
        const accountOptions = chart.flatMap(item => item[2].flatMap(parent => parent[2])).map(item => `<option>${fa(item[0])} · ${item[1]}</option>`).join('');
        fields = `<div class="form-cols"><label>حساب بدهکار<select name="debit" required><option value="">انتخاب حساب معین</option>${accountOptions}</select></label>
            <label>حساب بستانکار<select name="credit" required><option value="">انتخاب حساب معین</option>${accountOptions}</select></label></div>`;
    } else {
        const choices = mode === 'cheque' ? [['in','چک دریافتی'],['out','چک پرداختی']] : [['receipt','ثبت دریافت بانکی'],['payment','ثبت پرداخت بانکی']];
        const defaultChoice = party?.role === 'supplier' ? choices[1][0] : choices[0][0];
        fields = `<div class="form-cols"><label>عملیات<select name="kind">${choices.map(([value,label]) =>
            `<option value="${value}" ${defaultChoice === value ? 'selected' : ''}>${label}</option>`).join('')}</select></label>
            <label>طرف‌حساب<select name="party" required><option value="">انتخاب شخص</option>${partyOptions}</select></label></div>`;
        if (mode === 'cheque') fields += '<label>سررسید شمسی<input class="field" placeholder="۱۴۰۵/۰۹/۲۵" maxlength="10" required></label>';
    }
    modalContent.innerHTML = `<form class="form" data-operation="${mode}">
        <p class="minor">پیش‌نمایش تعاملی با دادهٔ نمونه</p>${fields}
        <label>مبلغ به تومان<input name="amount" class="field" inputmode="numeric" dir="ltr" maxlength="15" placeholder="۰" required></label>
        <div class="actions"><button type="submit" class="button primary">نمایش اثر ثبت</button><button type="button" class="button" data-close>انصراف</button></div>
        <div id="preview" aria-live="polite"></div></form>`;
    dialog.showModal();
}

function previewOperation(form) {
    const data = new FormData(form);
    const digits = latin(data.get('amount')).replace(/[,٬]/g,'').trim();
    const preview = document.querySelector('#preview');
    if (!/^[0-9]{1,14}$/.test(digits) || Number(digits) <= 0) {
        preview.innerHTML = '<p class="warn">مبلغ مثبت و معتبر وارد کنید.</p>';
        return;
    }
    const party = partyByKey(data.get('party'));
    const printed = money(Number(digits));
    if (form.dataset.operation === 'cheque') {
        preview.innerHTML = `<p class="notice">${printed} تومان · ${party.name} · پیش‌نمایش ثبت اولیهٔ چک</p>
            <p class="minor">برای ادامهٔ واقعی، هویت چک و وضعیت صیاد بررسی می‌شود.</p>`;
        return;
    }
    let debit;
    let credit;
    if (form.dataset.operation === 'journal') {
        debit = data.get('debit');
        credit = data.get('credit');
        if (debit === credit) {
            preview.innerHTML = '<p class="warn">برای این مثال، دو حساب متفاوت انتخاب کنید.</p>';
            return;
        }
    } else if (data.get('kind') === 'receipt' && party.role === 'customer') {
        debit = 'بانک';
        credit = 'حساب دریافتنی · '+party.name;
    } else if (data.get('kind') === 'payment' && party.role === 'supplier') {
        debit = 'حساب پرداختنی · '+party.name;
        credit = 'بانک';
    } else {
        preview.innerHTML = '<p class="warn">برای این نمونه، دریافت از مشتری یا پرداخت به تأمین‌کننده را انتخاب کنید.</p>';
        return;
    }
    preview.innerHTML = `<p class="notice">پیش‌نمایش سند متوازن · ${printed} تومان</p>
        <dl class="definition"><div><dt>بدهکار</dt><dd>${debit}</dd></div><div><dt>بستانکار</dt><dd>${credit}</dd></div></dl>`;
}

main.addEventListener('input', event => {
    if (!event.target.matches('[data-search]')) return;
    metricState[route].search = event.target.value;
    refreshRows();
});
main.addEventListener('change', event => {
    if (!event.target.matches('[data-balance]')) return;
    metricState.parties.side = event.target.value;
    refreshRows();
});
main.addEventListener('click', event => {
    const filter = event.target.closest('[data-filter]');
    const card = event.target.closest('[data-status-card]');
    const reset = event.target.closest('[data-reset]');
    const account = event.target.closest('[data-chart]');
    const form = event.target.closest('[data-form]');
    if (filter) {
        metricState[route][filter.dataset.filter] = filter.dataset.value;
        refreshRows();
    } else if (card) {
        metricState.cheques.status = metricState.cheques.status === card.dataset.statusCard ? 'all' : card.dataset.statusCard;
        refreshRows();
    } else if (reset) {
        Object.assign(metricState.cheques,{status:'all',direction:'all',search:''});
        main.querySelector('[data-search]').value = '';
        refreshRows();
    } else if (account) {
        main.querySelectorAll('[data-chart]').forEach(button => button.setAttribute('aria-pressed',String(button === account)));
        main.querySelector('#chart-detail').innerHTML = chartDetails(account.dataset.chart);
    } else if (form) {
        openOperation(form);
    }
});
dialog.addEventListener('click', event => { if (event.target.closest('[data-close]')) dialog.close(); });
dialog.addEventListener('close', () => opener?.focus());
dialog.addEventListener('submit', event => {
    event.preventDefault();
    previewOperation(event.target);
});
const menu = document.querySelector('.mobile-nav-button');
menu.addEventListener('click', () => menu.setAttribute('aria-expanded',String(menu.getAttribute('aria-expanded') === 'false')));
document.querySelector('.sidebar').addEventListener('keydown', event => {
    if (event.key === 'Escape' && menu.getAttribute('aria-expanded') === 'true') {
        menu.setAttribute('aria-expanded','false');
        menu.focus();
    }
});
window.addEventListener('hashchange', () => {
    render();
    menu.setAttribute('aria-expanded','false');
    window.scrollTo(0,0);
    main.focus({preventScroll:true});
});
render();

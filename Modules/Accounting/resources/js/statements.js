import {
    createIcons,
    ChartNoAxesCombined,
    ArrowRight,
    ArrowLeft,
    Printer,
    Sheet,
    TrendingUp,
    Calculator,
    Landmark,
    CreditCard,
    Scale,
    Wallet,
    ArrowLeftRight,
    CalendarDays,
    ChevronDown,
    ChevronLeft,
    Columns2,
    Check,
    X,
} from 'lucide';
import { financeRequest } from './finance-request.js';
import { esc, fa, fmt } from './finance-view.js';
import { normalized } from './collection-math.js';

const root = document.querySelector('#statements');
if (root) start(root);

function start(root) {
    const base = root.dataset.endpoint;
    const content = root.querySelector('#fs-body'),
        status = root.querySelector('.fs-status');
    const request = financeRequest(base);
    const box = root.querySelector('dialog'),
        panel = box.querySelector('.fs-scroll');
    let focusBefore,
        pending = false,
        traceId = 0;
    const paint = () =>
        createIcons({
            root,
            icons: {
                ChartNoAxesCombined,
                ArrowRight,
                ArrowLeft,
                Printer,
                Sheet,
                TrendingUp,
                Calculator,
                Landmark,
                CreditCard,
                Scale,
                Wallet,
                ArrowLeftRight,
                CalendarDays,
                ChevronDown,
                ChevronLeft,
                Columns2,
                Check,
                X,
            },
            attrs: { width: 18, height: 18, 'aria-hidden': 'true' },
        });
    paint();
    function notice(message = '', error = false) {
        status.hidden = !message;
        status.textContent = message;
        status.classList.toggle('fs-problem', error);
    }
    function issue(form, message) {
        const node = form.querySelector('.fs-problem');
        node.hidden = false;
        node.textContent = message;
        node.tabIndex = -1;
        node.focus();
    }
    async function load(url, success = '', form = null, back = false) {
        if (pending) return;
        pending = true;
        const activeGroup = content
            .querySelector('[aria-current=page]')
            ?.textContent.trim();
        const activeYear = content.querySelector('.fs-sheet')?.dataset.year;
        notice('در حال خواندن دفتر…');
        content.setAttribute('aria-busy', 'true');
        try {
            const r = await fetch(url, {
                headers: {
                    Accept: 'application/json',
                    'X-Statement': 'content',
                },
                cache: 'no-store',
            });
            if (
                !r.ok ||
                r.redirected ||
                !r.headers.get('content-type')?.includes('text/html')
            ) {
                const info = await r.json().catch(() => null);
                const msg =
                    (r.status === 422 &&
                        Object.values(info?.errors || {}).flat()[0]) ||
                    (r.status === 403
                        ? 'دسترسی لازم را ندارید.'
                        : 'گزارش دریافت نشد. صفحه را تازه کنید.');
                if (form && r.status === 422) {
                    issue(form, msg);
                    notice();
                } else notice(msg, true);
                return;
            }
            content.innerHTML = await r.text();
            if (!back && new URL(url, location.href).href !== location.href)
                history.pushState(null, '', url);
            paint();
            notice(success);
            const active = content.querySelector('[aria-current=page]');
            const target =
                activeGroup !== active?.textContent.trim()
                    ? active
                    : activeYear !==
                        content.querySelector('.fs-sheet')?.dataset.year
                      ? content.querySelector('select')
                      : content;
            (target ?? content).focus({ preventScroll: true });
            if (success || back || content.getBoundingClientRect().top < 0)
                content.scrollIntoView({ block: 'start' });
        } catch {
            notice(
                success
                    ? 'تغییر ثبت شد. گزارش را برای دیدن آخرین وضعیت تازه کنید.'
                    : 'ارتباط با دفتر برقرار نشد. اتصال را بررسی کنید.',
                true,
            );
        } finally {
            const yearSelect = content.querySelector('select');
            if (yearSelect)
                yearSelect.selectedIndex = [...yearSelect.options].findIndex(
                    (x) => x.defaultSelected,
                );
            content.removeAttribute('aria-busy');
            pending = false;
        }
    }
    window.addEventListener('popstate', () => {
        if (box.open) box.close();
        if (pending) location.reload();
        else load(location.href, '', null, true);
    });
    box.addEventListener('cancel', (e) => {
        if (pending) e.preventDefault();
    });
    box.addEventListener('close', () => {
        traceId++;
        if (focusBefore?.isConnected)
            focusBefore.focus({ preventScroll: true });
        panel.replaceChildren();
    });
    root.addEventListener('change', (e) => {
        if (e.target.matches('[data-year-select]')) load(e.target.value);
    });
    root.addEventListener('click', (e) => {
        const button = e.target.closest('button,a');
        if (!button || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
        if (button.matches('[data-nav]')) {
            e.preventDefault();
            load(button.href);
        } else if (button.matches('[data-range]')) {
            const form = content.querySelector('#fs-dates');
            form.hidden = !form.hidden;
            button.setAttribute('aria-expanded', String(!form.hidden));
            if (!form.hidden) form.querySelector('[name=from]').focus();
        } else if (button.matches('[data-expand]')) {
            const sections = [...content.querySelectorAll('details')];
            const expand = sections.some((x) => !x.open);
            sections.forEach((x) => (x.open = expand));
        } else if (button.matches('[data-trace]') && !pending) trace(button);
        else if (button.matches('[data-close]') && !pending) box.close();
    });
    function expandLabel() {
        const toggle = content.querySelector('[data-expand]');
        if (!toggle) return;
        const all = content.querySelectorAll('details');
        toggle.hidden = !all.length;
        toggle.textContent = [...all].some((x) => !x.open)
            ? 'باز کردن همه'
            : 'بستن همه';
    }
    root.addEventListener('toggle', expandLabel, true);
    new MutationObserver(expandLabel).observe(content, { childList: true });
    expandLabel();
    root.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (pending) return;
        const form = e.target;
        const body = Object.fromEntries(new FormData(form));
        if (form.id === 'fs-dates') {
            load(base + '?' + new URLSearchParams(body), '', form);
            return;
        }
        const action = form.dataset.write;
        if (!action) return;
        pending = true;
        form.setAttribute('aria-busy', 'true');
        const submit = form.querySelector('[type=submit]');
        submit.disabled = true;
        const text = submit.textContent;
        submit.textContent = 'در حال ثبت…';
        let saved;
        try {
            saved = await request(body, base + '/' + action);
        } catch (err) {
            issue(form, err.message);
        } finally {
            pending = false;
            form.removeAttribute('aria-busy');
            submit.disabled = false;
            submit.textContent = text;
        }
        if (saved) {
            if (box.open) box.close();
            load(location.href, saved.message);
        }
    });
    async function trace(button) {
        focusBefore = button;
        const seq = ++traceId,
            args = new URLSearchParams(button.dataset.trace);
        const group = args.get('group'),
            year = args.get('year'),
            cash = !args.has('account');
        const editable =
            cash &&
            content.querySelector('[data-classify="1"]')?.dataset.year ===
                year &&
            !['transfer', 'opening'].includes(group);
        const label = box.querySelector('h2'),
            context = box.querySelector('#fs-context');
        label.textContent = 'اسناد مؤثر';
        context.textContent = button.dataset.label;
        panel.innerHTML =
            '<p class="fs-empty" role="status">در حال دریافت ریز سندها…</p>';
        box.showModal();
        try {
            const data = await request(null, base + '/trace?' + args);
            if (seq !== traceId || !box.open) return;
            label.textContent = data.title;
            context.textContent =
                button.dataset.label +
                ' · ' +
                fmt.format(data.rows.length) +
                ' سند · تومان';
            panel.innerHTML =
                '<div class="fs-search"><input type="search" aria-label="جست‌وجو در سندها" placeholder="شماره سند، شرح، تاریخ یا مبلغ…"></div><div class="fs-results"></div><button type="button" class="fs-btn fs-more">نمایش بیشتر</button>';
            const input = panel.querySelector('input'),
                list = panel.querySelector('.fs-results'),
                more = panel.querySelector('.fs-more');
            let filtered, loaded;
            const append = () => {
                const slice = filtered.slice(loaded, loaded + 40);
                list.insertAdjacentHTML(
                    'beforeend',
                    slice
                        .map((row) => line(row, year, group, cash, editable))
                        .join(''),
                );
                loaded += slice.length;
                more.hidden = loaded >= filtered.length;
                if (!loaded)
                    list.innerHTML =
                        '<p class="fs-empty">سندی با این عبارت پیدا نشد.</p>';
            };
            const search = () => {
                const key = normalized(input.value).replace(/[,٬]/g, '');
                filtered = data.rows.filter((row) =>
                    normalized(
                        [
                            row.number,
                            row.description,
                            row.jalali,
                            row.amount,
                            row.basis,
                        ].join(' '),
                    ).includes(key),
                );
                list.replaceChildren();
                loaded = 0;
                append();
            };
            input.oninput = search;
            more.onclick = append;
            search();
            input.focus({ preventScroll: true });
        } catch (err) {
            if (seq === traceId)
                panel.innerHTML =
                    '<p role="alert" class="fs-problem">' +
                    esc(err.message) +
                    '</p>';
        }
    }
    function line(row, year, group, cash, editable) {
        const link = root.dataset.journal.replace('_id_', row.journal);
        const amounts = cash
            ? 'ورود ' +
              fmt.format(row.incoming) +
              ' · خروج ' +
              fmt.format(row.outgoing)
            : 'بدهکار ' +
              fmt.format(row.debit) +
              ' · بستانکار ' +
              fmt.format(row.credit);
        const log = (row.history || [])
            .map(
                (h) =>
                    `<p>${esc(h.name)} · ${fa(h.date)} · ${esc(h.category)} · ${esc(h.reason)}</p>`,
            )
            .join('');
        return `<article class="fs-voucher">
     <div class="fs-flex"><a class="fs-link" href="${esc(link)}" target="_blank" rel="noopener">سند ${fa(row.number)} ↗</a>
     <bdi dir="ltr">${fa(row.jalali)}</bdi><strong class="${row.amount < 0 ? 'fs-negative' : ''}"><bdi dir="ltr">${fmt.format(row.amount)}</bdi> تومان</strong></div>
     <strong>${esc(row.description)}</strong><p>${amounts}</p>
     ${cash ? '<p>' + esc(row.basis) + '</p>' : ''}
     ${log ? '<details><summary>سابقه طبقه‌بندی</summary>' + log + '</details>' : ''}
     ${editable ? editor(row, year, group) : ''}</article>`;
    }
    function editor(row, year, group) {
        const categories = {
            operating: 'عملیاتی',
            investing: 'سرمایه‌گذاری',
            financing: 'تأمین مالی',
        };
        if (row.manual) categories.auto = 'بازگشت به تشخیص خودکار';
        return `<details><summary>${row.manual ? 'اصلاح طبقه‌بندی' : 'طبقه‌بندی جریان'}</summary>
       <form data-write="classify">
        <input type="hidden" name="year" value="${esc(year)}"><input type="hidden" name="journal" value="${esc(row.journal)}">
        <input type="hidden" name="revision" value="${esc(row.revision)}">
        <label>نوع فعالیت<select required name="group"><option value="">انتخاب کنید</option>${Object.entries(
            categories,
        )
            .map(
                ([k, v]) =>
                    `<option value="${k}" ${k === group ? 'selected' : ''}>${v}</option>`,
            )
            .join('')}</select></label>
        <label>دلیل طبقه‌بندی<input name="reason" required maxlength="255" value="${esc(row.reason)}" placeholder="مبنای تشخیص برای کل این سند"></label>
        ${row.incoming && row.outgoing ? '<p>این طبقه‌بندی برای هر دو مبلغ ورود و خروج ثبت می‌شود. فقط اگر هر دو از یک نوع فعالیت‌اند، تأیید کنید.</p>' : '<p>این تغییر فقط در گزارش جریان نقدی اعمال می‌شود.</p>'}<p class="fs-problem" role="alert" hidden></p>
        <button type="submit" class="fs-btn fs-primary">ثبت طبقه‌بندی</button>
       </form></details>`;
    }
}

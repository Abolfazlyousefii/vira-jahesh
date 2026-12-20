import { Info, FileText } from 'lucide';
import { optionEntries } from './collection-math.js';

const icon = (data, size = 18) =>
    `<svg width="${size}" height="${size}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${data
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
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#39;',
                '&': '&amp;',
            })[k],
    );
const fa = (v) => esc(v).replace(/[0-9]/g, (d) => '۰۱۲۳۴۵۶۷۸۹'[d]);
const fmt = new Intl.NumberFormat('fa-IR'),
    money = (n) => `<bdi dir="ltr">${fmt.format(n)}</bdi>`;
const sum = (rows, key) => rows.reduce((n, r) => n + BigInt(r[key] || 0), 0n);
const num = (v) => `<bdi dir="ltr">${fa(v)}</bdi>`;
const btn = (act, text, i, cls = '', attrs = '') =>
    `<button type="button" class="btn ${cls}" data-action="${act}" ${attrs}>${i ? icon(i) : ''}${text}</button>`;
const link = (href, text, i, cls = 'link') =>
    `<a href="${esc(href)}" class="btn ${cls}" target="_blank" rel="noopener">${i ? icon(i) : ''}${text}</a>`;
const select = (key, label, options, val, attr = '') =>
    `<select aria-label="${label}" ${attr || `id="${key}"`}>${optionEntries(
        options,
    )
        .map(
            ([k, t]) =>
                `<option value="${esc(k)}" ${String(val ?? '') === k ? 'selected' : ''}>${esc(t)}</option>`,
        )
        .join('')}</select>`;
const hint = (text, cls = 'blue') =>
    `<div class="notice ${cls}">${icon(Info, 17)}<div>${text}</div></div>`;
const pill = (text, c) => `<span class="pill ${c}"><i></i>${esc(text)}</span>`;
const table = (headers, rows, empty = 'موردی پیدا نشد.') =>
    rows.length
        ? `<table class="responsive"><thead><tr>${headers.map((t) => `<th scope="col">${t}</th>`).join('')}</tr></thead><tbody>${rows.map((r) => `<tr>${r.map((v, i) => `<td data-label="${headers[i]}">${v}</td>`).join('')}</tr>`).join('')}</tbody></table>`
        : `<div class="empty">${icon(FileText, 26)}<p>${empty}</p></div>`;

export {
    icon,
    esc,
    fa,
    fmt,
    money,
    sum,
    num,
    btn,
    link,
    select,
    hint,
    pill,
    table,
};

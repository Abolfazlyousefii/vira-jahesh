export const salesReportCharts = (() => {
  'use strict';

  const PALETTE = ['#168b85', '#416cc4', '#8653bc', '#b38326', '#408fb4', '#c97b4e', '#b25d88', '#469775'];
  const fa = new Intl.NumberFormat('fa-IR', { maximumFractionDigits: 1 });
  const faInteger = new Intl.NumberFormat('fa-IR', { maximumFractionDigits: 0 });
  const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (character) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[character]));
  const number = (value) => Number.isFinite(Number(value)) ? Number(value) : 0;
  const point = (value) => Math.round(value * 1000) / 1000;
  const safeColor = (value, index = 0) => /^#[0-9a-f]{6}$/i.test(String(value)) ? String(value) : PALETTE[index % PALETTE.length];
  const clamp = (value, min, max) => Math.min(max, Math.max(min, value));
  const truncate = (value, maximum = 20) => {
    const characters = Array.from(String(value ?? ''));
    return characters.length > maximum ? characters.slice(0, Math.max(1, maximum - 1)).join('') + '…' : characters.join('');
  };

  function compact(value) {
    const amount = number(value);
    const magnitude = Math.abs(amount);
    if (magnitude >= 1e9) return fa.format(amount / 1e9) + ' میلیارد';
    if (magnitude >= 1e6) return fa.format(amount / 1e6) + ' میلیون';
    if (magnitude >= 1e3) return fa.format(amount / 1e3) + ' هزار';
    return fa.format(amount);
  }

  function formatWith(options, value) {
    if (typeof options.formatValue === 'function') {
      try { return String(options.formatValue(value)); } catch (_) { /* Use the numeric fallback. */ }
    }
    return fa.format(value);
  }

  function tint(color, amount = 0.14) {
    const values = [1, 3, 5].map((offset) => parseInt(color.slice(offset, offset + 2), 16));
    return '#' + values.map((value) => Math.round(255 + (value - 255) * amount).toString(16).padStart(2, '0')).join('');
  }

  function actionAttributes(action, id, label) {
    return ' data-action="' + esc(action) + '" data-id="' + esc(id) + '" aria-label="' + esc(label) + '"';
  }

  function empty(message = 'در این بازه داده‌ای برای نمایش وجود ندارد.') {
    return '<div class="chart-empty" role="status"><span class="chart-empty-symbol" aria-hidden="true">—</span><p>' + esc(message) + '</p></div>';
  }

  function barPath(x, y, width, height, negative) {
    const radius = Math.min(7, width / 2, height / 2);
    const right = x + width;
    const bottom = y + height;
    if (negative) {
      return 'M' + point(x) + ',' + point(y) + 'H' + point(right) + 'V' + point(bottom - radius) +
        'Q' + point(right) + ',' + point(bottom) + ' ' + point(right - radius) + ',' + point(bottom) +
        'H' + point(x + radius) + 'Q' + point(x) + ',' + point(bottom) + ' ' + point(x) + ',' + point(bottom - radius) + 'Z';
    }
    return 'M' + point(x) + ',' + point(bottom) + 'V' + point(y + radius) +
      'Q' + point(x) + ',' + point(y) + ' ' + point(x + radius) + ',' + point(y) +
      'H' + point(right - radius) + 'Q' + point(right) + ',' + point(y) + ' ' + point(right) + ',' + point(y + radius) +
      'V' + point(bottom) + 'Z';
  }

  function bar(input, suppliedOptions = {}) {
    const options = Object.assign({ horizontal: false, metricLabel: 'تومان', action: 'bar-detail', height: 260 }, suppliedOptions);
    const original = Array.isArray(input) ? input : [];
    const rows = original.slice(0, 12).map((row, index) => ({ ...row, exactValue: String(row.value), value: number(row.value), color: safeColor(row.color, options.horizontal ? index : 0) }));
    if (!rows.length) return empty();
    const minimum = Math.min(0, ...rows.map((row) => row.value));
    const maximum = Math.max(0, ...rows.map((row) => row.value));
    const allZero = minimum === 0 && maximum === 0;
    const range = maximum - minimum || 1;
    const suffix = options.metricLabel ? ' ' + options.metricLabel : '';
    const extra = original.length > rows.length ? '<p class="chart-footnote">' + faInteger.format(original.length - rows.length) + ' مورد دیگر در جدول جزئیات</p>' : '';

    if (options.horizontal) {
      const zero = (0 - minimum) / range * 100;
      return '<div class="hbar-chart' + (minimum < 0 ? ' has-negative' : '') + '">' + rows.map((row) => {
        const end = (row.value - minimum) / range * 100;
        const width = allZero ? 0 : Math.abs(end - zero);
        const formatted = formatWith(options, row.exactValue ?? row.value);
        const color = row.value < 0 && !row.color ? PALETTE[6] : row.color;
        const aria = String(row.label ?? '') + ': ' + formatted + suffix;
        return '<button type="button" class="hbar-row' + (row.value === 0 ? ' is-zero' : '') + '"' + actionAttributes(options.action, row.id, aria) + '>' +
          '<span class="hbar-name"><strong>' + esc(row.label) + '</strong>' + (row.sub ? '<small>' + esc(row.sub) + '</small>' : '') + '</span>' +
          '<span class="hbar-track" aria-hidden="true"><span class="hbar-fill" style="left:' + point(Math.min(zero, end)) + '%;width:' + point(width) + '%;--bar-color:' + color + ';background:' + color + '"></span>' +
          (minimum < 0 ? '<span class="hbar-zero-line" style="left:' + point(zero) + '%"></span>' : '') + '</span>' +
          '<span class="hbar-value">' + esc(formatted) + '</span></button>';
      }).join('') + (allZero ? '<p class="chart-footnote">برای این موارد فروشی ثبت نشده است.</p>' : '') + extra + '</div>';
    }

    if (allZero) {
      return empty('مقدار این بازه صفر است.') + '<div class="chart-zero-labels">' + rows.map((row) => '<button type="button"' + actionAttributes(options.action, row.id, String(row.label ?? '') + ': صفر') + '>' + esc(row.label) + '<span>۰</span></button>').join('') + '</div>' + extra;
    }

    const width = 1000;
    const height = 300;
    const plot = { left: 87, right: 21, top: 22, bottom: 58 };
    const plotWidth = width - plot.left - plot.right;
    const plotHeight = height - plot.top - plot.bottom;
    const y = (value) => plot.top + (maximum - value) / range * plotHeight;
    const baseline = y(0);
    const slot = plotWidth / rows.length;
    const barWidth = Math.min(46, slot * 0.54);
    const guides = Array.from({ length: 4 }, (_, index) => {
      const value = maximum - range * index / 3;
      const position = y(value);
      return '<line class="chart-grid" x1="' + plot.left + '" y1="' + point(position) + '" x2="' + (width - plot.right) + '" y2="' + point(position) + '" stroke="#e9eef3" stroke-width="1"/>' +
        '<text class="chart-axis-value" x="' + (plot.left - 13) + '" y="' + point(position + 6) + '" direction="ltr" text-anchor="end" font-size="16" fill="#8b9aaa">' + esc(compact(value)) + '</text>';
    }).join('');
    const bars = rows.map((row, index) => {
      const center = plot.left + slot * (index + 0.5);
      const target = y(row.value);
      const top = Math.min(target, baseline);
      const barHeight = Math.abs(target - baseline);
      const formatted = formatWith(options, row.exactValue ?? row.value);
      const aria = String(row.label ?? '') + ': ' + formatted + suffix;
      const mark = row.value === 0 ? '<circle cx="' + point(center) + '" cy="' + point(baseline) + '" r="2" fill="#b9c9d2"/>' :
        '<path class="vbar-shape" d="' + barPath(center - barWidth / 2, top, barWidth, barHeight, row.value < 0) + '" fill="' + row.color + '"/>';
      return '<g class="vbar-item" role="button" tabindex="0"' + actionAttributes(options.action, row.id, aria) + '><title>' + esc(aria + (row.sub ? ' — ' + row.sub : '')) + '</title>' +
        '<rect class="vbar-hit" x="' + point(center - slot * 0.43) + '" y="' + plot.top + '" width="' + point(slot * 0.86) + '" height="' + (plotHeight + 46) + '" fill="transparent"/>' + mark +
        '<text class="chart-axis-label" x="' + point(center) + '" y="' + (height - 24) + '" direction="rtl" text-anchor="middle" font-size="18" fill="#80909e">' + esc(truncate(row.label, rows.length > 8 ? 11 : 17)) + '</text></g>';
    }).join('');
    return '<div class="vbar-chart" style="--chart-height:' + clamp(number(options.height) || 260, 160, 600) + 'px"><svg class="bar-svg" viewBox="0 0 1000 300" xmlns="http://www.w3.org/2000/svg" role="group" aria-label="' + esc('نمودار ' + options.metricLabel) + '" style="font-family:inherit" preserveAspectRatio="xMidYMid meet">' + guides +
      (minimum < 0 ? '<line x1="' + plot.left + '" y1="' + point(baseline) + '" x2="' + (width - plot.right) + '" y2="' + point(baseline) + '" stroke="#c6d1da" stroke-width="1.5"/>' : '') + bars + '</svg></div>' + extra;
  }

  function polar(cx, cy, radius, angle) {
    const radians = (angle - 90) * Math.PI / 180;
    return [point(cx + radius * Math.cos(radians)), point(cy + radius * Math.sin(radians))];
  }

  function ringPath(start, span, outer = 104, inner = 77) {
    const cx = 120;
    const cy = 120;
    if (span >= 359.999999) {
      return 'M120,' + (cy - outer) + 'A' + outer + ',' + outer + ' 0 1 1 120,' + (cy + outer) + 'A' + outer + ',' + outer + ' 0 1 1 120,' + (cy - outer) +
        'M120,' + (cy - inner) + 'A' + inner + ',' + inner + ' 0 1 0 120,' + (cy + inner) + 'A' + inner + ',' + inner + ' 0 1 0 120,' + (cy - inner) + 'Z';
    }
    const end = start + span;
    const a = polar(cx, cy, outer, start);
    const b = polar(cx, cy, outer, end);
    const c = polar(cx, cy, inner, end);
    const d = polar(cx, cy, inner, start);
    const large = span > 180 ? 1 : 0;
    return 'M' + a.join(',') + 'A' + outer + ',' + outer + ' 0 ' + large + ' 1 ' + b.join(',') + 'L' + c.join(',') +
      'A' + inner + ',' + inner + ' 0 ' + large + ' 0 ' + d.join(',') + 'Z';
  }

  function donut(input, suppliedOptions = {}) {
    const options = Object.assign({ totalLabel: 'وصول در بازه', metricLabel: 'تومان' }, suppliedOptions);
    const rows = (Array.isArray(input) ? input : []).map((row, index) => ({ ...row, exactValue: String(row.value), value: number(row.value), color: safeColor(row.color, index) }));
    const positive = rows.filter((row) => row.value > 0);
    const total = positive.reduce((sum, row) => sum + row.value, 0);
    let angle = 0;
    const slices = positive.map((row) => {
      const percent = row.value / total * 100;
      const span = row.value / total * 360;
      const label = String(row.name ?? '') + ': ' + formatWith(options, row.exactValue ?? row.value) + ' ' + options.metricLabel + '، ' + fa.format(percent) + ' درصد';
      const path = '<path class="donut-segment" d="' + ringPath(angle, span) + '" fill="' + row.color + '" fill-rule="evenodd" stroke="#fff" stroke-width="2" role="button" tabindex="0"' + actionAttributes('payment-method', row.id, label) + '><title>' + esc(label) + '</title></path>';
      angle += span;
      return path;
    }).join('');
    const center = '<text class="donut-total" x="120" y="116" text-anchor="middle" font-size="' + (compact(total).length > 13 ? 19 : 23) + '" font-weight="700" fill="#274a58">' + esc(compact(total)) + '</text>' +
      '<text class="donut-total-label" x="120" y="140" text-anchor="middle" font-size="11" fill="#7e929c">' + esc(options.totalLabel) + '</text>';
    const legend = rows.map((row) => {
      const percent = total > 0 && row.value > 0 ? row.value / total * 100 : 0;
      const formatted = formatWith(options, row.exactValue ?? row.value);
      return '<button type="button" class="donut-legend-row' + (row.value <= 0 ? ' is-zero' : '') + '"' + actionAttributes('payment-method', row.id, String(row.name ?? '') + ': ' + formatted + ' ' + options.metricLabel) + '>' +
        '<span class="donut-legend-dot" style="--legend-color:' + row.color + ';background:' + row.color + '" aria-hidden="true"></span>' +
        '<span class="donut-legend-name">' + esc(row.name) + (number(row.count) > 0 ? '<small>' + faInteger.format(row.count) + ' دریافت</small>' : '') + '</span>' +
        '<span class="donut-legend-value"><strong>' + esc(formatted) + '</strong><small>' + fa.format(percent) + '٪</small></span></button>';
    }).join('');
    return '<div class="donut-chart"><div class="donut-visual"><svg viewBox="0 0 240 240" class="donut-svg" xmlns="http://www.w3.org/2000/svg" role="group" aria-label="' + esc(options.totalLabel + '؛ مجموع ' + formatWith(options, options.exactTotal ?? total) + ' ' + options.metricLabel) + '" style="font-family:inherit">' +
      '<circle cx="120" cy="120" r="90.5" fill="none" stroke="#edf2f5" stroke-width="27"/>' + slices + center + '</svg>' +
      (!total ? '<p class="chart-footnote">دریافتی برای این بازه ثبت نشده است.</p>' : '') + '</div><div class="donut-legend">' + legend + '</div></div>';
  }

  // Lay out areas without minimum tile sizes; every positive value keeps its true proportion.
  function squarify(items, width, height) {
    const output = [];
    let box = { x: 0, y: 0, w: width, h: height };
    const pending = items.slice();
    let row = [];
    const sum = (values) => values.reduce((total, item) => total + item.area, 0);
    const worst = (values, side) => {
      if (!values.length || !side) return Infinity;
      const total = sum(values);
      const areas = values.map((item) => item.area);
      return Math.max(side * side * Math.max(...areas) / (total * total), total * total / (side * side * Math.min(...areas)));
    };
    const layout = (values) => {
      const area = sum(values);
      if (box.w >= box.h) {
        const columnWidth = area / box.h;
        let currentY = box.y;
        values.forEach((item, index) => {
          const itemHeight = index === values.length - 1 ? box.y + box.h - currentY : item.area / columnWidth;
          output.push({ ...item, x: box.x, y: currentY, w: columnWidth, h: itemHeight });
          currentY += itemHeight;
        });
        box = { x: box.x + columnWidth, y: box.y, w: Math.max(0, box.w - columnWidth), h: box.h };
      } else {
        const rowHeight = area / box.w;
        let currentX = box.x;
        values.forEach((item, index) => {
          const itemWidth = index === values.length - 1 ? box.x + box.w - currentX : item.area / rowHeight;
          output.push({ ...item, x: currentX, y: box.y, w: itemWidth, h: rowHeight });
          currentX += itemWidth;
        });
        box = { x: box.x, y: box.y + rowHeight, w: box.w, h: Math.max(0, box.h - rowHeight) };
      }
    };
    while (pending.length) {
      const side = Math.min(box.w, box.h);
      const next = pending[0];
      if (!row.length || worst(row.concat(next), side) <= worst(row, side)) {
        row.push(pending.shift());
      } else {
        layout(row);
        row = [];
      }
    }
    if (row.length) layout(row);
    return output;
  }

  function treemap(input, suppliedOptions = {}) {
    const options = Object.assign({ action: 'treemap-drill', width: 1000, height: 340, metricLabel: 'تومان' }, suppliedOptions);
    const allRows = (Array.isArray(input) ? input : []).map((row, index) => ({ ...row, exactValue: String(row.value), value: number(row.value), color: safeColor(row.color, index) }));
    const rows = allRows.filter((row) => row.value > 0).sort((a, b) => b.value - a.value);
    if (!rows.length) return empty('فروش مثبتی برای نمایش سهم‌ها در این بازه وجود ندارد.');
    const width = clamp(number(options.width) || 1000, 320, 1200);
    const height = clamp(number(options.height) || 340, 180, 600);
    const total = rows.reduce((sum, row) => sum + row.value, 0);
    const tiles = squarify(rows.map((row) => ({ ...row, area: row.value / total * width * height })), width, height);
    const elements = tiles.map((tile) => {
      const label = String(tile.name ?? '') + ': ' + formatWith(options, tile.exactValue ?? tile.value) + ' ' + options.metricLabel + '، ' + fa.format(tile.value / total * 100) + ' درصد';
      const visibleName = tile.w >= 70 && tile.h >= 36;
      const visibleValue = tile.w >= 120 && tile.h >= 84;
      const large = tile.w >= 210 && tile.h >= 118;
      const visiblePercent = tile.w >= 150 && tile.h >= (large ? 114 : 102);
      const fontSize = large ? 24 : 19;
      const valueText = compact(tile.value);
      const valueSize = Math.max(12, Math.min(large ? 27 : 21, (tile.w - 38) / (Array.from(valueText).length * 0.56)));
      const textX = tile.x + tile.w - 19;
      const textY = tile.y + (large ? 34 : 29);
      const nameLength = Math.max(3, Math.floor((tile.w - 38) / (fontSize * 0.56)));
      return '<g class="treemap-tile" role="button" tabindex="0"' + actionAttributes(options.action, tile.id, label) + '><title>' + esc(label + (tile.sub ? ' — ' + tile.sub : '')) + '</title>' +
        '<rect x="' + point(tile.x) + '" y="' + point(tile.y) + '" width="' + point(tile.w) + '" height="' + point(tile.h) + '" rx="12" fill="' + tint(tile.color, 0.15) + '" stroke="#fff" stroke-width="6"/>' +
        (visibleName ? '<text x="' + point(textX) + '" y="' + point(textY) + '" direction="rtl" text-anchor="start" font-size="' + fontSize + '" font-weight="700" fill="#355563">' + esc(truncate(tile.name, nameLength)) + '</text>' : '') +
        (visibleValue ? '<text class="treemap-value" x="' + point(textX) + '" y="' + point(textY + (large ? 39 : 30)) + '" direction="rtl" text-anchor="start" font-size="' + point(valueSize) + '" font-weight="700" fill="' + tile.color + '">' + esc(valueText) + '</text>' : '') +
        (visiblePercent ? '<text x="' + point(textX) + '" y="' + point(textY + (large ? 65 : 52)) + '" direction="rtl" text-anchor="start" font-size="15" fill="#7e929c">' + fa.format(tile.value / total * 100) + (options.metricLabel === 'عدد' ? '٪ از تعداد' : '٪ از فروش') + '</text>' : '') +
        (large && tile.sub && tile.h > 165 ? '<text x="' + point(textX) + '" y="' + point(tile.y + tile.h - 23) + '" direction="rtl" text-anchor="start" font-size="16" fill="#8195a1">' + esc(truncate(tile.sub, Math.floor((tile.w - 38) / 9))) + '</text>' : '') + '</g>';
    }).join('');
    const omitted = allRows.length - rows.length;
    return '<div class="treemap-chart"><svg class="treemap-svg" viewBox="0 0 ' + width + ' ' + height + '" xmlns="http://www.w3.org/2000/svg" role="group" aria-label="سهم فروش گروه‌ها و کالاها" style="font-family:inherit">' + elements + '</svg></div>' +
      (omitted ? '<p class="chart-footnote">' + faInteger.format(omitted) + ' مورد با مقدار صفر یا منفی در جدول جزئیات قابل مشاهده است.</p>' : '');
  }

  function spark(input, suppliedColor = '#168b85') {
    const values = (Array.isArray(input) ? input : []).map(number);
    if (!values.length) return '';
    const color = safeColor(suppliedColor);
    const width = 160;
    const height = 42;
    const min = Math.min(...values);
    const max = Math.max(...values);
    const range = max - min;
    const coords = values.map((value, index) => [values.length === 1 ? width / 2 : 3 + index / (values.length - 1) * (width - 6), range ? 5 + (max - value) / range * (height - 10) : height / 2]);
    const points = coords.map(([x, y]) => point(x) + ',' + point(y)).join(' ');
    const last = coords[coords.length - 1];
    const area = 'M' + point(coords[0][0]) + ',' + (height - 1) + 'L' + coords.map(([x, y]) => point(x) + ',' + point(y)).join('L') + 'L' + point(last[0]) + ',' + (height - 1) + 'Z';
    return '<svg class="sparkline" viewBox="0 0 160 42" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false">' +
      (values.length > 1 ? '<path d="' + area + '" fill="' + color + '" opacity="0.075"/><polyline points="' + points + '" fill="none" stroke="' + color + '" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>' : '') +
      '<circle cx="' + point(last[0]) + '" cy="' + point(last[1]) + '" r="2.5" fill="' + color + '"/></svg>';
  }

  return Object.freeze({ bar, donut, treemap, spark });
})();

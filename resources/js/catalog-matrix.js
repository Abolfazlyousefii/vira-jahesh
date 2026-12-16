const range = (n) => Array.from({ length: n }, (_, i) => i);
const normalize = (value) =>
    String(value)
        .trim()
        .toLowerCase()
        .replace(/[۰-۹٠-٩]/g, (d) => String(d.charCodeAt(0) & 15))
        .replaceAll('ي', 'ی')
        .replaceAll('ك', 'ک');
const encode = (point) => point.join(':');

export function catalogMatrix({ axes, selected, locked, shared = [] }) {
    const rowSize = 20,
        colSize = 8,
        limit = 1000;

    return {
        axes,
        shared,
        axisIndex: 0,
        newValue: '',
        share: false,
        chosen: new Set(selected.map(encode)),
        locked: new Set(locked.map(encode)),
        filter: '',
        slice: axes.slice(2).map(() => 0),
        rowPage: 0,
        colPage: 0,
        message: '',
        source: '',
        sources: [],
        term: '',
        busy: false,
        get compact() {
            return (
                this.axes.reduce((n, axis) => n * axis.values.length, 1) <=
                limit
            );
        },
        startGroups() {
            if (this.compact && !this.chosen.size)
                this.togglePoints(this.filteredPoints, true);
        },
        get filteredPoints() {
            if (!this.compact) return [];
            const words = normalize(this.filter).split(/\s+/).filter(Boolean);
            const points = this.axes.reduce(
                (partial, axis) =>
                    partial.flatMap((p) =>
                        axis.values.map((_, i) => [...p, i]),
                    ),
                [[]],
            );
            if (!words.length) return points;
            return points.filter((p) => {
                const text = normalize(
                    p.map((v, i) => this.axes[i].values[v]).join(' '),
                );
                return words.every((word) => text.includes(word));
            });
        },
        get groups() {
            const groups = new Map();
            for (const point of this.filteredPoints) {
                const label =
                    this.axes.length === 1
                        ? this.axes[0].name
                        : this.axes[0].values[point[0]];
                if (!groups.has(label)) groups.set(label, []);
                groups.get(label).push(point);
            }
            return Array.from(groups, ([label, points]) => ({ label, points }));
        },
        pointName(point) {
            return point
                .map((v, i) => this.axes[i].values[v])
                .slice(point.length > 1 ? 1 : 0)
                .join(' / ');
        },
        togglePoints(points, add) {
            this.message = '';
            if (add) return this.merge(points.map(encode));
            for (const key of points.map(encode)) {
                if (!this.locked.has(key)) this.chosen.delete(key);
            }
        },
        fa(n) {
            return n.toLocaleString('fa-IR');
        },
        get width() {
            return this.axes[1]?.values.length ?? 1;
        },
        get matches() {
            const q = normalize(this.filter);
            return range(this.axes[0].values.length).filter((i) =>
                normalize(this.axes[0].values[i]).includes(q),
            );
        },
        get rows() {
            return this.matches.slice(
                this.rowPage * rowSize,
                (this.rowPage + 1) * rowSize,
            );
        },
        get columns() {
            return range(this.width).slice(
                this.colPage * colSize,
                (this.colPage + 1) * colSize,
            );
        },
        page(which) {
            return which === 'row' ? this.rowPage : this.colPage;
        },
        pageCount(which) {
            return which === 'row'
                ? Math.ceil(this.matches.length / rowSize)
                : Math.ceil(this.width / colSize);
        },
        step(which, delta) {
            if (which === 'row') this.rowPage += delta;
            else this.colPage += delta;
        },
        point(r, c) {
            return axes.length === 1 ? [r] : [r, c, ...this.slice];
        },
        key(r, c) {
            return encode(this.point(r, c));
        },
        labelFor(r, c) {
            return this.point(r, c)
                .map((v, i) => axes[i].name + ' ' + axes[i].values[v])
                .join('، ');
        },
        change(key, input) {
            this.message = '';
            if (input.checked && this.chosen.size >= limit) {
                input.checked = false;
                this.message = 'حداکثر ۱۰۰۰ تنوع انتخاب کنید.';
            } else if (input.checked) this.chosen.add(key);
            else if (!this.locked.has(key)) this.chosen.delete(key);
        },
        merge(keys) {
            const next = new Set([...this.chosen, ...keys]);
            if (next.size > limit) {
                this.message =
                    'این انتخاب از ۱۰۰۰ تنوع بیشتر می‌شود. جست‌وجو را محدود کنید.';
                return false;
            }
            this.chosen = next;
            this.message = '';
            return true;
        },
        toggleGroup(r, c) {
            const rows = r === null ? this.matches : [r],
                cols = c === null ? range(this.width) : [c];
            const keys = rows.flatMap((row) =>
                cols.map((col) => this.key(row, col)),
            );
            this.message = '';
            if (keys.every((k) => this.chosen.has(k)))
                keys.forEach((k) => {
                    if (!this.locked.has(k)) this.chosen.delete(k);
                });
            else this.merge(keys);
        },
        bulk(add) {
            const rows = this.matches;
            this.message = '';
            if (!add) {
                const matching = new Set(rows);
                for (const key of this.chosen) {
                    const point = key.split(':').map(Number);
                    if (
                        !this.locked.has(key) &&
                        matching.has(point[0]) &&
                        key === this.key(point[0], point[1])
                    )
                        this.chosen.delete(key);
                }
                return;
            }
            if (rows.length * this.width > limit) {
                this.message =
                    'بیش از ۱۰۰۰ ترکیب در این نما وجود دارد. جست‌وجو را محدود کنید.';
                return;
            }
            this.merge(
                rows.flatMap((r) =>
                    range(this.width).map((c) => this.key(r, c)),
                ),
            );
        },
        async append(wire) {
            if (this.busy || !this.newValue.trim()) return;
            const i = Number(this.axisIndex);
            const share = this.share && this.shared.includes(this.axes[i].name);
            this.busy = true;
            try {
                const result = await wire.appendMatrixValue(
                    i,
                    this.newValue,
                    share,
                );
                if (result.error) {
                    this.message = result.error;
                    return;
                }
                this.axes[i].values.push(result.value);
                this.newValue = '';
                this.share = false;
                if (i === 0) {
                    this.filter = '';
                    this.rowPage = this.pageCount('row') - 1;
                } else if (i === 1) this.colPage = this.pageCount('col') - 1;
                else this.slice[i - 2] = this.axes[i].values.length - 1;
                this.message = share
                    ? 'مقدار در فهرست مشترک ذخیره شد.'
                    : 'مقدار فقط به این محصول اضافه شد.';
            } finally {
                this.busy = false;
            }
        },
        async searchSources(wire) {
            const query = this.term;
            const results = await wire.findVariantSources(query);
            if (query === this.term) {
                this.sources = results;
                this.source = '';
            }
        },
        async copy(wire) {
            const points = await wire.copyCoordinates(Number(this.source));
            const before = this.chosen.size;
            if (this.merge(points.map(encode)))
                this.message = points.length
                    ? this.fa(this.chosen.size - before) +
                      ' ترکیب تازه اضافه شد.'
                    : 'ترکیب مشترکی با این محصول پیدا نشد.';
        },
        async apply(wire) {
            if (this.busy) return;
            this.busy = true;
            try {
                await wire.applyMatrix(
                    [...this.chosen].map((s) => s.split(':').map(Number)),
                );
            } finally {
                this.busy = false;
            }
        },
    };
}

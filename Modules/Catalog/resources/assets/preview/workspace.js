(() => {
    const { samples, presets, normalize, number, combinations, balance, amount } = window.viraPreviewModel;
    const clone = (value) => JSON.parse(JSON.stringify(value));
    const keyOf = (options) => JSON.stringify(options);
    const art = {};
    for (const [key, color] of Object.entries({
        case: '#55708a',
        lamp: '#188b83',
        cable: '#384764',
        bulb: '#edb753',
        glass: '#6096ae',
        jeans: '#4579ae',
        tshirt: '#cb775b',
    })) {
        art[key] = window.ViraPreviewArt.url(key, color);
    }
    const emptyRow = (options) => ({
        options,
        price: '',
        sale: true,
        stock: [
            [0, 0, 0],
            [0, 0, 0],
            [0, 0, 0],
        ],
    });
    const newProduct = () => ({
        name: '',
        brand: '',
        unit: 'عدد',
        category: '',
        kind: 'simple',
        spec: '',
        value: '',
        axes: [],
        rows: [emptyRow([])],
        sale: true,
        description: '',
        min: 0,
        image: '',
        mpn: '',
        barcode: '',
    });
    const textOf = (p, r) =>
        [p.name, p.brand, p.category, p.code, p.barcode, p.mpn, r?.code, ...(r?.options || [])].join(' ');
    const matches = (q, s) =>
        normalize(q)
            .split(' ')
            .every((t) => normalize(s).includes(t));
    const freshFilters = () => ({ q: '', cat: '', wh: '', stock: '', state: '', sort: 'default' });
    const getPrice = (rows) => {
        const values = rows.map((r) => amount(r.price)).filter((n) => n !== null);
        if (!values.length) return 'بدون قیمت';
        const low = Math.min(...values),
            high = Math.max(...values);
        return low === high ? number(low) : number(low) + ' – ' + number(high);
    };
    const positionTop = () => {
        window.scrollTo(0, 0);
        document.querySelector('.v4-panel-main')?.scrollTo(0, 0);
    };
    const isActive = (p, r) => !p.draft && p.sale && (!r || r.sale);
    window.viraCatalogPreview = () => ({
        products: samples(),
        presets,
        art,
        number,
        amount,
        balance,
        getPrice,
        keyOf,
        warehouses: ['انبار مرکزی', 'انبار مرجوعی', 'انبار ضایعات'],
        filters: freshFilters(),
        view: 'products',
        limit: 40,
        list: [],
        families: 0,
        units: 0,
        dense: false,
        profile: null,
        subset: [],
        focusCode: '',
        find: '',
        scope: '',
        pane: 'variants',
        profileLimit: 20,
        editing: false,
        form: newProduct(),
        step: 'main',
        dirty: false,
        error: '',
        notesOpen: false,
        axisName: '',
        axisValues: '',
        groupSearch: '',
        excluded: [],
        bulk: '',
        priceSearch: '',
        priceLimit: 24,
        focusedPrice: '',
        onlyEmpty: false,
        message: '',
        serial: 0,
        picker: '',
        pending: null,
        uploadedUrl: null,
        init() {
            this.refresh();
            this.$watch('filters', () => this.refresh());
            this.$watch('view', () => this.refresh());
            if (location.hash === '#new') this.start();
            window.addEventListener('beforeunload', (event) => {
                if (this.editing && this.dirty) {
                    event.preventDefault();
                    event.returnValue = '';
                }
            });
        },
        tell(msg) {
            clearTimeout(this.timer);
            this.message = msg;
            this.timer = setTimeout(() => (this.message = ''), 3400);
        },
        picture(p) {
            return p.image || this.art[p.key] || '';
        },
        get filtered() {
            return Object.keys(freshFilters()).some((k) => this.filters[k] !== freshFilters()[k]);
        },
        reset() {
            this.filters = freshFilters();
            this.refresh();
        },
        refresh() {
            const { q, wh, stock, cat, state, sort } = this.filters;
            const result = [];
            let families = 0,
                units = 0;
            const add = (p, rows, r) => {
                const totals = balance(rows, wh);
                const low = rows.filter((row) => {
                    const n = balance([row], wh).free;
                    return n > 0 && n <= Number(p.min);
                }).length;
                const status = p.draft ? 'پیش‌نویس' : isActive(p, r) ? 'فعال' : 'متوقف';
                result.push({
                    code: r?.code || p.code,
                    p,
                    r,
                    identity: r?.options.length ? r.options.join('  /  ') : p.name,
                    meta: r?.options.length
                        ? p.name
                        : [p.brand, p.category].filter(Boolean).join(' · ') || 'بدون دسته',
                    status,
                    price: getPrice(rows),
                    count: rows.length,
                    partial: !r && rows.length < p.rows.length ? rows.map((row) => row.code) : [],
                    low,
                    ...totals,
                });
            };
            for (const p of this.products) {
                if (cat && p.category !== cat) continue;
                const rows = p.rows.filter((r) => {
                    if (q && !matches(q, textOf(p, r))) return false;
                    if (
                        state === 'draft'
                            ? !p.draft
                            : state === 'active'
                              ? !isActive(p, r)
                              : state === 'off'
                                ? p.draft || isActive(p, r)
                                : false
                    )
                        return false;
                    const b = balance([r], wh);
                    return (
                        !stock ||
                        (stock === 'yes'
                            ? b.free > 0
                            : stock === 'no'
                              ? b.free === 0
                              : stock === 'low'
                                ? b.free > 0 && b.free <= p.min
                                : b.reserved > 0)
                    );
                });
                if (!rows.length) continue;
                families++;
                units += rows.length;
                if (this.view === 'products') add(p, rows, null);
                else for (const row of rows) add(p, [row], row);
            }
            if (sort === 'name') result.sort((a, b) => a.identity.localeCompare(b.identity, 'fa'));
            if (sort === 'stock') result.sort((a, b) => b.free - a.free);
            if (sort === 'low') result.sort((a, b) => a.free - b.free);
            this.families = families;
            this.units = units;
            this.list = result;
            this.limit = 40;
        },
        async copyCode(code) {
            try {
                await navigator.clipboard.writeText(code);
                this.tell('کد ' + code + ' کپی شد.');
            } catch {
                this.tell('کد را انتخاب و کپی کنید.');
            }
        },
        download() {
            const content = [
                ['کالا', 'کد', 'قیمت فروش (تومان)', 'فیزیکی', 'آزاد', 'وضعیت فروش'],
                ...this.list.map((x) => [
                    x.p.name + (x.r ? ' · ' + x.identity : ''),
                    x.code,
                    x.price,
                    x.physical,
                    x.free,
                    x.status,
                ]),
            ];
            const csv = content
                .map((row) =>
                    row
                        .map(
                            (val) =>
                                '"' +
                                String(val)
                                    .replace(/^([\s]*[=+@-])/, "'$1")
                                    .replaceAll('"', '""') +
                                '"',
                        )
                        .join(','),
                )
                .join('\r\n');
            const a = document.createElement('a');
            a.href = URL.createObjectURL(new Blob(['\ufeff', csv], { type: 'text/csv;charset=utf-8;' }));
            a.download = 'vira-demo.csv';
            a.click();
            setTimeout(() => URL.revokeObjectURL(a.href), 1000);
        },
        openProfile(item, pane) {
            this.profile = item.p;
            this.subset = item.partial;
            this.scope = this.filters.wh;
            this.find = '';
            this.profileLimit = 20;
            this.focusCode = pane === 'variants' ? '' : item.r?.code || '';
            this.pane = pane || (item.r || item.p.kind === 'simple' ? 'stock' : 'variants');
            this.$nextTick(() => {
                this.$refs.profile.showModal();
                this.$refs.drawerBody.scrollTop = 0;
            });
        },
        get scopedRows() {
            return (
                this.profile?.rows.filter((r) => !this.subset.length || this.subset.includes(r.code)) || []
            );
        },
        get profileRows() {
            return this.scopedRows.filter((r) => !this.focusCode || r.code === this.focusCode);
        },
        get results() {
            return this.scopedRows.filter((r) => matches(this.find, textOf(this.profile, r)));
        },
        get totals() {
            return balance(this.profileRows, this.scope);
        },
        changePane(tab, code = '') {
            this.pane = tab;
            this.focusCode = code;
            this.$refs.drawerBody.scrollTop = 0;
        },
        start(p = null, copy = false) {
            this.$refs.profile?.close();
            this.form = p ? clone(p) : newProduct();
            this.form.rows.forEach((row) => {
                if (amount(row.price) !== null) row.price = number(amount(row.price));
            });
            if (copy) {
                const f = this.form;
                delete f.code;
                f.name += ' (کپی)';
                f.barcode = '';
                f.rows = f.rows.map((r) => ({ ...emptyRow(r.options), price: r.price, sale: r.sale }));
            }
            this.editing = true;
            this.dirty = !!copy;
            this.error = '';
            this.step = 'main';
            this.notesOpen = false;
            this.axisName = '';
            this.axisValues = '';
            this.priceSearch = '';
            this.priceLimit = 24;
            this.focusedPrice = '';
            this.onlyEmpty = false;
            this.bulk = '';
            this.excluded = [];
            this.groupSearch = '';
            this.uploadedUrl = null;
            this.$nextTick(() => {
                positionTop();
                this.$refs.name.focus({ preventScroll: true });
            });
        },
        ask(action, caption) {
            this.pending = action;
            this.picker = caption;
            this.$refs.confirm.showModal();
        },
        accept() {
            this.$refs.confirm.close();
            const action = this.pending;
            this.pending = null;
            action?.();
        },
        cancel() {
            if (this.dirty) this.ask(() => this.finish(), 'تغییرات ذخیره‌نشدهٔ این کالا کنار گذاشته شود؟');
            else this.finish();
        },
        finish() {
            this.releaseImage();
            this.editing = false;
            this.dirty = false;
            this.refresh();
            this.error = '';
            this.step = 'main';
            if (location.hash === '#new') history.replaceState(null, '', location.pathname);
            this.$nextTick(() => {
                positionTop();
                this.$refs.add.focus({ preventScroll: true });
            });
        },
        go(tab) {
            this.error = '';
            this.step = tab;
            this.$nextTick(positionTop);
        },
        chooseCategory(value, el) {
            el.value = this.form.category;
            const apply = () => {
                const f = this.form,
                    p = presets.find((p) => p.category === value);
                f.category = value;
                this.dirty = true;
                if (f.code || !p) return;
                f.kind = p.axes.length ? 'variants' : 'simple';
                f.axes = clone(p.axes);
                f.spec = p.spec;
                f.value = '';
                this.excluded = [];
                this.groupSearch = '';
                this.axisName = '';
                this.axisValues = '';
                this.rebuild(false);
            };
            if (
                !this.form.code &&
                (this.form.axes.length ||
                    this.form.value ||
                    this.form.rows.some((r) => amount(r.price) !== null)) &&
                value
            )
                this.ask(apply, 'الگوی دستهٔ جدید جایگزین تنوع‌ها، مشخصه و قیمت‌های فعلی شود؟');
            else apply();
        },
        chooseKind(kind) {
            if (this.form.kind === kind || this.form.code) return;
            const change = () => {
                const f = this.form;
                f.kind = kind;
                this.dirty = true;
                const p = presets.find((p) => p.category === f.category);
                f.axes = kind === 'variants' && p ? clone(p.axes) : [];
                this.excluded = [];
                this.rebuild(false);
            };
            if (this.form.rows.some((r) => amount(r.price) !== null) || this.form.axes.length)
                this.ask(change, 'با تغییر نوع، تنوع‌ها و قیمت‌های فعلی کنار گذاشته شوند؟');
            else change();
        },
        rebuild(keep = true) {
            const f = this.form;
            const previous = new Map(keep ? f.rows.map((row) => [keyOf(row.options), row]) : []);
            const options = f.kind === 'simple' ? [[]] : f.axes.length ? combinations(f.axes) : [];
            f.rows = options.map((values) => previous.get(keyOf(values)) || emptyRow(values));
            this.excluded = [];
            this.groupSearch = '';
            this.priceSearch = '';
            this.onlyEmpty = false;
            this.dirty = true;
        },
        addAxis() {
            const name = this.axisName.trim(),
                values = [
                    ...new Map(
                        this.axisValues
                            .split(/[,،\n]/)
                            .map((s) => s.trim())
                            .filter(Boolean)
                            .map((s) => [normalize(s), s]),
                    ).values(),
                ];
            const axes = this.form.axes;
            if (!name || !values.length) return this.fail('عنوان ویژگی و حداقل یک مقدار را وارد کنید.');
            if (axes.some((a) => normalize(a.name) === normalize(name)))
                return this.fail('این ویژگی قبلاً اضافه شده است.');
            if (axes.length >= 8 || !combinations([...axes, { name, values }]).length)
                return this.fail('حداکثر ۸ ویژگی و ۱۰۰۰ ترکیب برای هر کالای دمو مجاز است.');
            const add = () => {
                axes.push({ name, values });
                this.rebuild();
                this.axisName = '';
                this.axisValues = '';
                this.error = '';
            };
            if (this.excluded.length || this.form.rows.some((r) => amount(r.price) !== null))
                this.ask(add, 'ترکیب‌ها با ویژگی جدید از نو ساخته شوند؟ انتخاب‌ها و قیمت‌ها پاک می‌شوند.');
            else add();
        },
        removeAxis(i) {
            this.ask(() => {
                this.form.axes.splice(i, 1);
                this.rebuild();
                this.error = '';
            }, 'این ویژگی حذف و ترکیب‌ها بدون قیمت از نو ساخته شوند؟');
        },
        get selected() {
            const avoid = new Set(this.excluded);
            return this.form.rows.filter((r) => !avoid.has(keyOf(r.options)));
        },
        get unpriced() {
            return this.selected.filter((r) => amount(r.price) === null).length;
        },
        get groups() {
            const sets = new Map();
            for (const row of this.form.rows) {
                if (!matches(this.groupSearch, row.options.join(' '))) continue;
                const key = this.form.axes.length === 1 ? this.form.axes[0].name : row.options[0];
                if (!sets.has(key)) sets.set(key, []);
                sets.get(key).push(row);
            }
            return Array.from(sets, ([name, rows]) => ({ name, rows }));
        },
        chosen(row) {
            return !this.excluded.includes(keyOf(row.options));
        },
        selectRows(rows, on) {
            const set = new Set(this.excluded);
            for (const row of rows) on ? set.delete(keyOf(row.options)) : set.add(keyOf(row.options));
            this.excluded = Array.from(set);
            this.dirty = true;
            this.error = '';
        },
        pricesForFilter(keepKey = '') {
            return this.selected.filter(
                (r) =>
                    matches(this.priceSearch, r.options.join(' ')) &&
                    (!this.onlyEmpty || amount(r.price) === null || keyOf(r.options) === keepKey),
            );
        },
        get priceRows() {
            return this.pricesForFilter();
        },
        get visiblePrices() {
            // While typing, keep the focused input in the list even after its first digit.
            return this.pricesForFilter(this.focusedPrice);
        },
        fillPrices() {
            const val = amount(this.bulk),
                rows = this.priceRows;
            if (val === null) return this.fail('قیمت را به تومان و با عدد صحیح وارد کنید.');
            if (!rows.length) return this.fail('ردیفی برای قیمت‌گذاری پیدا نشد.');
            const apply = () => {
                for (const r of rows) r.price = number(val);
                this.error = '';
                this.dirty = true;
                this.onlyEmpty = false;
                this.tell('قیمت ' + number(rows.length) + ' قلم تغییر کرد.');
            };
            if (rows.some((r) => amount(r.price) !== null))
                this.ask(
                    apply,
                    'قیمت ' + number(rows.length) + ' قلم مطابق با ' + number(val) + ' تومان جایگزین شود؟',
                );
            else apply();
        },
        releaseImage() {
            if (this.uploadedUrl && !this.products.some((p) => p.image === this.uploadedUrl))
                URL.revokeObjectURL(this.uploadedUrl);
            this.uploadedUrl = null;
        },
        upload(input) {
            const file = input.files[0];
            input.value = '';
            if (!file) return;
            if (
                !['image/png', 'image/jpeg', 'image/webp', 'image/gif'].includes(file.type) ||
                file.size > 5242880
            )
                return this.fail('یک تصویر JPG، PNG، GIF یا WebP تا ۵ مگابایت انتخاب کنید.');
            const url = URL.createObjectURL(file),
                target = this.form,
                image = new Image();
            image.onload = () => {
                if (target !== this.form || !this.editing) {
                    URL.revokeObjectURL(url);
                    return;
                }
                this.releaseImage();
                target.image = url;
                this.uploadedUrl = url;
                this.dirty = true;
                this.error = '';
            };
            image.onerror = () => {
                URL.revokeObjectURL(url);
                this.fail('تصویر خوانده نشد. تصویر دیگری انتخاب کنید.');
            };
            image.src = url;
        },
        fail(text, tab = this.step) {
            this.step = tab;
            this.error = text;
            this.$nextTick(() => {
                positionTop();
                this.$refs.problem.focus({ preventScroll: true });
            });
        },
        save(draft = false) {
            const f = this.form,
                rows = this.selected;
            if (!f.name.trim()) return this.fail('نام کالا را وارد کنید.', 'main');
            if (!f.unit.trim()) return this.fail('واحد شمارش را وارد کنید.', 'main');
            if (amount(f.min) === null)
                return this.fail('حداقل موجودی باید عدد صحیح و نامنفی باشد.', 'details');
            if (!rows.length) return this.fail('برای این کالا دست‌کم یک ترکیب انتخاب کنید.', 'options');
            if (rows.some((r) => String(r.price ?? '').trim() !== '' && amount(r.price) === null))
                return this.fail(
                    'قیمت باید عدد صحیح و نامنفی باشد.',
                    f.kind === 'simple' ? 'main' : 'prices',
                );
            const saved = clone(f);
            saved.name = f.name.trim();
            saved.draft = draft;
            saved.min = amount(f.min);
            if (!saved.code) saved.code = 'DEMO-' + String(++this.serial).padStart(3, '0');
            saved.rows = clone(rows).map((row, i) => ({
                ...row,
                price: amount(row.price) ?? '',
                code:
                    row.code ||
                    (f.kind === 'simple' ? saved.code : saved.code + '-' + String(i + 1).padStart(2, '0')),
            }));
            const oldImage = this.products.find((p) => p.code === saved.code)?.image;
            this.products = [saved, ...this.products.filter((p) => p.code !== saved.code)];
            if (oldImage?.startsWith('blob:') && !this.products.some((p) => p.image === oldImage))
                URL.revokeObjectURL(oldImage);
            this.view = 'products';
            this.filters = freshFilters();
            this.finish();
            this.tell(draft ? 'پیش‌نویس در دمو ذخیره شد.' : 'کالا در فهرست دمو ذخیره شد.');
        },
    });
})();

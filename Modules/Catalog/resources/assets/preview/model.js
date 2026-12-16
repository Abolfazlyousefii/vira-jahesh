// Local demonstration only. All quantities, prices and codes are fictional.
(() => {
    const normalize = (s) =>
        String(s ?? '')
            .trim()
            .toLowerCase()
            .replace(/ك/g, 'ک')
            .replace(/ي/g, 'ی')
            .replace(/[۰-۹٠-٩]/g, (d) => String(d.charCodeAt(0) & 15))
            .replace(/\s+/g, ' ');
    const amount = (input) => {
        const s = normalize(input).replace(/[,٬]/g, '');
        return /^\d+$/.test(s) && Number.isSafeInteger(Number(s)) ? Number(s) : null;
    };
    const number = (n) => Number(n).toLocaleString('fa-IR');
    const combinations = (axes) => {
        const size = axes.reduce((n, a) => n * a.values.length, 1);
        if (!size || size > 1000) return [];
        return axes.reduce((set, a) => set.flatMap((row) => a.values.map((v) => [...row, v])), [[]]);
    };
    const balance = (rows, warehouse) => {
        const b = { physical: 0, blocked: 0, reserved: 0, free: 0 };
        for (const row of rows)
            row.stock.forEach(([qty, blocked, reserved], i) => {
                if (warehouse !== '' && i !== Number(warehouse)) return;
                b.physical += qty;
                b.blocked += blocked;
                b.reserved += reserved;
            });
        b.free = b.physical - b.blocked - b.reserved;
        return b;
    };
    const models = [
        'Galaxy A12',
        'Galaxy A14',
        'Galaxy A15',
        'Galaxy A16',
        'Galaxy A24',
        'Galaxy A34',
        'Galaxy A54',
        'Galaxy S23',
        'Galaxy S24',
        'Galaxy S25',
        'iPhone 13',
        'iPhone 14',
        'iPhone 15',
        'iPhone 16',
        'Redmi Note 12',
        'Redmi Note 13',
    ];
    const colors = ['مشکی', 'سفید', 'آبی', 'یاسی', 'سبز'];
    const axis = (name, values) => ({ name, values });
    const presets = [
        {
            key: 'case',
            name: 'قاب سیلیکونی مات مدل هاله',
            brand: 'آوا تک',
            category: 'گارد و قاب',
            group: 'لوازم جانبی موبایل',
            base: 189000,
            max: 259000,
            axes: [axis('مدل گوشی', models), axis('رنگ بدنه', colors)],
            spec: 'جنس بدنه',
            value: 'سیلیکون',
        },
        {
            key: 'bulb',
            name: 'لامپ LED مدل تابان',
            brand: 'نورآرا',
            category: 'لامپ LED',
            group: 'روشنایی',
            base: 79000,
            max: 194000,
            axes: [
                axis('توان مصرفی', ['۷ وات', '۹ وات', '۱۲ وات', '۱۵ وات', '۲۰ وات']),
                axis('رنگ نور', ['آفتابی', 'مهتابی', 'طبیعی']),
                axis('نوع سرپیچ', ['E14', 'E27', 'GU10']),
            ],
            spec: 'گارانتی (ماه)',
            value: '۱۸',
        },
        {
            key: 'tshirt',
            name: 'تیشرت پنبه‌ای یقه‌گرد مدل نسیم',
            brand: 'نخ‌نما',
            category: 'تیشرت',
            group: 'پوشاک',
            base: 395000,
            max: 415000,
            axes: [axis('اندازه', ['XS', 'S', 'M', 'L', 'XL', 'XXL']), axis('رنگ پارچه', colors)],
            spec: 'جنس پارچه',
            value: 'پنبه',
        },
        {
            key: 'cable',
            name: 'کابل شارژ بافته‌شده مدل پیوند',
            brand: 'آوا تک',
            category: 'کابل شارژ',
            group: 'لوازم جانبی موبایل',
            base: 149000,
            max: 309000,
            axes: [
                axis('اتصال', [
                    'USB-A به USB-C',
                    'USB-C به USB-C',
                    'USB-C به Lightning',
                    'USB-A به Lightning',
                ]),
                axis('طول', ['۵۰ سانتی‌متر', '۱ متر', '۱٫۵ متر', '۲ متر']),
                axis('رنگ', colors),
            ],
            spec: 'روکش',
            value: 'بافته‌شده',
        },
        {
            key: 'lamp',
            name: 'چراغ مطالعه رومیزی مدل مهتاب',
            brand: 'نورآرا',
            category: 'چراغ مطالعه',
            group: 'روشنایی',
            base: 895000,
            max: 895000,
            axes: [],
            spec: 'جنس پایه',
            value: 'فلز',
        },
        {
            key: 'jeans',
            name: 'شلوار جین آبی مدل ساحل',
            brand: 'نخ‌نما',
            category: 'شلوار جین',
            group: 'پوشاک',
            base: 1190000,
            max: 1330000,
            axes: [axis('سایز', ['۳۰', '۳۲', '۳۴', '۳۶', '۳۸', '۴۰']), axis('برش', ['راسته', 'جذب', 'آزاد'])],
            spec: 'جنس',
            value: 'دنیم',
        },
        {
            key: 'glass',
            name: 'محافظ صفحه شیشه‌ای مدل سپر',
            brand: 'آوا تک',
            category: 'محافظ صفحه',
            group: 'لوازم جانبی موبایل',
            base: 99000,
            max: 229000,
            axes: [axis('مدل گوشی', models), axis('پوشش', ['شفاف', 'مات', 'حریم خصوصی'])],
            spec: 'سختی',
            value: '9H',
        },
    ];
    function samples() {
        return presets.map((preset, i) => {
            const code = '00' + [2, 7, 5, 4, 8, 6, 3][i] + '000001';
            const all = combinations(preset.axes);
            const rows = all.map((options, j) => {
                const id = all.length === 1 ? code : code + String(j + 1).padStart(2, '0');
                const price =
                    preset.base +
                    Math.round(((preset.max - preset.base) * j) / (all.length - 1 || 1) / 1000) * 1000;
                const low = i === 2 || (i === 3 && j === 5);
                const qty = i === 6 ? 0 : i === 4 ? 20 : low ? j % 2 : 9 + ((j * 19 + 3 * i) % 16);
                const reserved = qty > 5 ? (i === 4 ? 5 : j % 4) : 0;
                const blocked = qty > 5 ? (i === 4 ? 2 : j % 3) : 0;
                return {
                    code: id,
                    options,
                    price: i === 1 && [42, 43].includes(j) ? 179000 : price,
                    sale: i !== 6,
                    stock: [
                        [qty, blocked, reserved],
                        [j % 8 === 2 && i !== 6 ? 1 : 0, 0, 0],
                        [0, 0, 0],
                    ],
                };
            });
            return {
                name: preset.name,
                category: preset.category,
                brand: preset.brand,
                axes: structuredClone(preset.axes),
                key: preset.key,
                spec: preset.spec,
                value: preset.value,
                code,
                rows,
                unit: 'عدد',
                min: 2,
                sale: i !== 6,
                draft: false,
                image: '',
                description: '',
                barcode: '',
                mpn: '',
                kind: preset.axes.length ? 'variants' : 'simple',
            };
        });
    }
    globalThis.viraPreviewModel = { normalize, amount, number, combinations, balance, samples, presets };
})();

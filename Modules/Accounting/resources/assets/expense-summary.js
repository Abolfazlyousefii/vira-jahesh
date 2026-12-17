// Advisory display only. ExpenseBook recomputes every total under the book lock.
const localAmount = new Intl.NumberFormat('fa-IR');
export function expenseSummary() {
    return {
        money(input) {
            const value = String(input ?? '')
                .replace(/[۰-۹]/g, digit => digit.charCodeAt(0) - 0x06f0)
                .replace(/[٠-٩]/g, digit => digit.charCodeAt(0) - 0x0660);
            if (!/^(?:\d+|\d{1,3}(?:[,٬]\d{3})+)$/.test(value)) return null;
            const digits = value.replace(/[,٬]/g, '');
            if (digits.length > 13) return null;
            const amount = Number(digits);
            return amount > 0 && amount <= 1_000_000_000_000 ? amount : null;
        },
        display(value) {
            return value === null ? '—' : localAmount.format(value);
        },
        difference(form) {
            const total = this.money(form?.amount);
            if (total === null || !Array.isArray(form?.split) || !form.split.length) return null;
            const shares = form.split.map(row => this.money(row.amount));
            if (shares.includes(null)) return null;
            return shares.reduce((balance, amount) => balance - amount, total);
        },
        splitHint(form) {
            const diff = this.difference(form);
            if (diff === null) return 'مبلغ هر سهم را وارد کنید.';
            if (diff === 0) return 'جمع سهم‌ها با مبلغ برگه برابر است.';
            return (diff > 0 ? 'باقی‌مانده برای تسهیم ' : 'بیشتر از مبلغ برگه ') + this.display(Math.abs(diff)) + ' تومان';
        },
    };
}

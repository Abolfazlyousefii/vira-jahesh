function normalize(value) {
    return value.replace(/[۰-۹٠-٩]/g, digit => String(digit.charCodeAt(0) % 16))
        .replace(/[يى]/g, 'ی').replace(/ك/g, 'ک').replace(/[\s\u200c]+/g, ' ').trim().toLowerCase();
}

export function ledgerBrowser(open = true) {
    return {
        choosing: open,
        term: '',
        group: '',
        includes(text, branch) {
            if (this.group && branch !== this.group) return false;
            const candidate = normalize(text);
            return normalize(this.term).split(' ').every(word => candidate.includes(word));
        },
        results() {
            return [...this.$refs.chart.querySelectorAll('a')].filter(el => el.offsetWidth);
        },
        choose() {
            const matches = this.results();
            const code = normalize(this.term);
            const exact = matches.find(link => link.dataset.code === code);
            if (code && (exact || matches.length === 1)) (exact ?? matches[0]).click();
            else matches[0]?.focus();
        },
        step(direction) {
            const controls = [this.$refs.accountSearch, ...this.results()];
            const current = controls.indexOf(document.activeElement);
            controls[Math.max(0, Math.min(controls.length-1, current+direction))]?.focus();
        },
    };
}

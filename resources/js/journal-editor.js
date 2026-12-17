import { commerceDialog } from './commerce-dialogs.js';

const amountPattern = /^[0-9۰-۹٠-٩][0-9۰-۹٠-٩,٬]*$/;

// Keep the original digits and let the ledger reject invalid input. Never round or coerce money.
export function groupJournalAmount(value) {
    if (!amountPattern.test(value)) return value;
    return value.replace(/[,٬]/g, '').replace(/(?<=[0-9۰-۹٠-٩])(?=([0-9۰-۹٠-٩]{3})+$)/g, ',');
}

export function journalEditorUi() {
    return {
        ...commerceDialog(),
        active: 0,
        afterPick: null,
        row(index = this.active) {
            return this.$root.querySelector('[data-journal-row="'+index+'"]');
        },
        focusRow(index) {
            this.active = Number(index);
            this.row()?.querySelector('[data-journal-first]')?.focus();
        },
        shortcut(event) {
            if (this.isOpen || event.isComposing || event.repeat || event.defaultPrevented) return;
            let name;
            if (event.ctrlKey || event.metaKey) {
                if (event.code === 'KeyS') name = 'save';
                if (event.key === 'Enter') name = 'review';
            } else if (event.altKey) {
                name = ({Enter:'insert', ArrowUp:'up', ArrowDown:'down'})[event.key];
                if (event.code === 'KeyB') name = 'balance';
            } else if (!event.shiftKey) {
                name = ({F2:'save', F3:'remove', F4:'copy', F9:'ledger'})[event.key];
            }
            if (!name) return;
            event.preventDefault();
            this.command(name);
        },
        command(name) {
            const row = this.row();
            if (name === 'balance') {
                const amounts = [...(row?.querySelectorAll('[data-money]') ?? [])];
                if (amounts.length === 2 && amounts.every(field => field.value === '')) {
                    this.$wire.balanceRow(this.active);
                }
                return;
            }
            const buttons = {
                save: this.$refs.save, review: this.$refs.reviewButton, insert: this.$refs.insert,
                up: this.$refs.up, down: this.$refs.down,
                ledger: row?.querySelector('a.acct-account-path'),
                copy: row?.querySelector('[data-copy]'), remove: row?.querySelector('[data-remove]'),
            };
            buttons[name]?.click();
        },
        formatRow(index) {
            this.row(index)?.querySelectorAll('[data-money]').forEach(field => this.groupInput(field));
        },
        groupInput(field) {
            const value = field.value;
            if (!amountPattern.test(value)) return;
            // ASCII and Arabic-Indic digit blocks both start at a multiple of 16.
            const formatted = groupJournalAmount(value).replace(/[0-9٠-٩]/g,
                digit => '۰۱۲۳۴۵۶۷۸۹'[digit.charCodeAt(0) % 16]);
            if (value === formatted) return;
            const count = value.slice(0,field.selectionStart).replace(/[,٬]/g,'').length;
            let end = 0, digits = 0;
            while (end < formatted.length && digits < count) {
                if (formatted[end++] !== ',') digits++;
            }
            field.value = formatted;
            field.setSelectionRange(end,end);
        },
        nextCell(event) {
            if (event.altKey || event.ctrlKey || event.metaKey || event.isComposing) return;
            event.preventDefault();
            const cells = [...this.$root.querySelectorAll('[data-journal-field]')].filter(el=>!el.disabled && el.getClientRects().length);
            let i = cells.indexOf(event.target) + (event.shiftKey ? -1 : 1);
            if (!event.shiftKey && event.target.hasAttribute('data-debit') && /[1-9۱-۹١-٩]/.test(event.target.value) &&
                cells[i]?.hasAttribute('data-credit') && !cells[i].value) i++;
            if (cells[i]) cells[i].focus();
            else if (i >= cells.length) this.$refs.add?.click();
        },
        openPicker(index,kind,trigger) {
            this.active = index;
            this.opener = trigger;
            this.$wire.openPicker(index,kind);
        },
        pickerOpened() {
            this.open(this.$refs.picker, this.opener);
            const search = this.$refs.picker.querySelector('input[type="search"]');
            search?.focus();
            search?.select();
        },
        pickerClosed() {
            const picked = this.afterPick;
            this.afterPick = null;
            this.restore();
            if (this.$wire.pickerRow !== null) this.$wire.closePicker();
            if (!picked) return;
            this.$nextTick(() => {
                const row = this.row(picked.index);
                const required = picked.field === 'account' && row?.querySelector('[data-party-required]');
                const next = required || row?.querySelector('select[data-required], [data-debit]');
                next?.focus();
            });
        },
        movePicker(direction) {
            const controls = [...this.$refs.picker.querySelectorAll('input[type="search"], [data-journal-option]:not(:disabled)')];
            const current = controls.indexOf(document.activeElement);
            controls[Math.max(0, Math.min(controls.length - 1, current + direction))]?.focus();
        },
    };
}

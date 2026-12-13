import { commerceDialog } from './commerce-dialogs.js';

export function journalEditorUi() {
    return {
        ...commerceDialog(),
        focusRow(index) {
            this.$root.querySelector(`[data-journal-row="${index}"] [data-journal-first]`)?.focus();
        },
        nextCell(event) {
            if (event.altKey || event.isComposing) return;
            const cells = [...this.$root.querySelectorAll('[data-journal-field]')];
            const nextCell = cells[cells.indexOf(event.target) + 1];
            if (nextCell) {
                nextCell.focus();
            } else {
                this.$wire.addRow();
            }
        },
        movePicker(direction) {
            const controls = [...this.$refs.picker.querySelectorAll('input[type="search"], [data-journal-option]:not(:disabled)')];
            const current = controls.indexOf(document.activeElement);
            controls[Math.max(0, Math.min(controls.length - 1, current + direction))]?.focus();
        },
    };
}

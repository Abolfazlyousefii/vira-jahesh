<div class="jd-toolbar">
    <div class="jd-caption">
        <h2>ردیف‌های سند</h2><span>{{ count($rows) }}</span>
        <span class="jd-pending" role="status" wire:loading.delay wire:target="moveRow,addRow,insertAfter,duplicateRow,restoreRow,removeRow,balanceRow,pick,openPicker,review,save">در حال پردازش…</span>
    </div>
    <div class="jd-command" role="group" aria-label="عملیات ردیف فعال">
        <span class="jd-target">ردیف <b x-text="active+1"></b></span>
        <button type="button" class="jd-tool" title="بالا بردن ردیف (Alt + ↑)" aria-label="بالا بردن ردیف" x-ref="up"
            :disabled="active <= 0" @click="$wire.moveRow(active,-1)" aria-keyshortcuts="Alt+ArrowUp">
            <i data-lucide="arrow-up" aria-hidden="true"></i>
        </button>
        <button type="button" class="jd-tool" title="پایین بردن ردیف (Alt + ↓)" aria-label="پایین بردن ردیف" x-ref="down"
            :disabled="active >= $wire.rows.length - 1" @click="$wire.moveRow(active,1)" aria-keyshortcuts="Alt+ArrowDown">
            <i data-lucide="arrow-down" aria-hidden="true"></i>
        </button>
        <span class="jd-divider"></span>
        <button type="button" class="jd-tool jd-insert" x-ref="insert" title="درج پس از ردیف فعال (Alt + Enter)" aria-keyshortcuts="Alt+Enter"
            @click="$wire.insertAfter(active)" @disabled(count($rows) >= \Modules\Accounting\Actions\Ledger::MAX_ROWS)>
            <i data-lucide="plus" aria-hidden="true"></i> درج ردیف <kbd dir="ltr">Alt ↵</kbd>
        </button>
    </div>
</div>

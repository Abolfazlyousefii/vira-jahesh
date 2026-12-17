<section class="acct-card acct-evidence" aria-label="پیوست سند">
    <div class="acct-card-head"><h2>پیوست سند</h2></div>
    <div class="acct-evidence-body">
        @if($document->evidence_path)
            <a class="acct-button acct-small" href="{{ route('panel.accounting.evidence', $document->id) }}">
                <i data-lucide="download" aria-hidden="true"></i><bdi>{{ $document->evidence_name }}</bdi>
            </a>
        @endif
        @if($editable)
            <div class="acct-evidence-controls">
                <label class="acct-file" x-data="{ filename: '' }">
                    <span>{{ $document->evidence_path ? 'جایگزینی مدرک' : 'انتخاب مدرک' }}</span>
                    <span class="acct-file-button"><i data-lucide="upload" aria-hidden="true"></i><bdi x-text="filename || 'انتخاب فایل'"></bdi></span>
                    <input type="file" @change="filename = $el.files[0]?.name || ''" wire:model="journalEvidence" accept="application/pdf,image/jpeg,image/png" aria-describedby="journal-evidence-limits">
                </label>
                <button class="acct-button acct-small" type="button" wire:click="uploadEvidence"
                    wire:loading.attr="disabled" wire:target="journalEvidence,uploadEvidence,removeEvidence,post,save,discard" @disabled(! $journalEvidence)>
                    <i data-lucide="upload" aria-hidden="true"></i> ذخیرهٔ پیوست
                </button>
                @if($document->evidence_path)
                    <button class="acct-button acct-small acct-remove" type="button" wire:click="removeEvidence"
                        wire:loading.attr="disabled" wire:target="journalEvidence,uploadEvidence,removeEvidence,post,save,discard"
                        wire:confirm="پیوست این پیش‌نویس حذف شود؟">حذف پیوست</button>
                @endif
            </div>
            <small id="journal-evidence-limits" class="acct-muted">PDF، JPG یا PNG تا ۸ مگابایت</small>
            <small wire:loading.delay wire:target="journalEvidence,uploadEvidence" role="status" class="acct-muted">در حال بارگذاری مدرک…</small>
            @error('journalEvidence')<p class="acct-field-error">{{ $message }}</p>@enderror
        @endif
    </div>
</section>

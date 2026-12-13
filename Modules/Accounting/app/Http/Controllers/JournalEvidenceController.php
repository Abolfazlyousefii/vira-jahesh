<?php

namespace Modules\Accounting\Http\Controllers;

use Illuminate\Support\Facades\Storage;
use Modules\Accounting\Actions\Ledger;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class JournalEvidenceController
{
    public function __invoke(int $journalId, Ledger $ledger): StreamedResponse
    {
        $document = $ledger->journal($journalId);
        $disk = Storage::disk(Ledger::EVIDENCE_DISK);
        abort_unless($document->evidence_path && $disk->exists($document->evidence_path), 404);

        return $disk->download($document->evidence_path, $document->evidence_name, [
            'Cache-Control' => 'private, no-store',
            'Content-Type' => 'application/octet-stream',
        ]);
    }
}

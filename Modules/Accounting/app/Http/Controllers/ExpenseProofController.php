<?php

namespace Modules\Accounting\Http\Controllers;

use Illuminate\Support\Facades\Storage;
use Modules\Accounting\Actions\ExpenseBook;
use Modules\Accounting\Actions\Ledger;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ExpenseProofController
{
    public function __invoke(int $id, ExpenseBook $book): StreamedResponse
    {
        $e = $book->find($id);
        $disk = Storage::disk(Ledger::EVIDENCE_DISK);
        abort_unless($e->proof_path && $disk->exists($e->proof_path), 404);

        return $disk->download($e->proof_path, ExpenseBook::number($id).'.'.pathinfo($e->proof_path, PATHINFO_EXTENSION), ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff', 'Content-Type' => 'application/octet-stream']);
    }
}

<?php

namespace Modules\Sales\Http\Controllers;

use Illuminate\Contracts\View\View;
use Modules\Sales\Actions\TransferDocumentDirectory;

final class PrintTransferDocumentController
{
    public function __invoke(int $documentId): View
    {
        return view('sales::transfer-print', [
            'detail' => app(TransferDocumentDirectory::class)->find($documentId),
        ]);
    }
}

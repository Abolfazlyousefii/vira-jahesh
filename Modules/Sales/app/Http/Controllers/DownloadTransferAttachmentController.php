<?php

namespace Modules\Sales\Http\Controllers;

use Illuminate\Support\Facades\Storage;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Sales\Actions\TransferAttachments;
use Modules\Sales\Actions\TransferDocumentAccess;
use Modules\Sales\Models\TransferDocument;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class DownloadTransferAttachmentController
{
    public function __invoke(int $documentId, int $attachmentId): StreamedResponse
    {
        WorkspaceAccess::check('Customers', 'customers.view');
        $document = TransferDocument::findOrFail($documentId);
        app(TransferDocumentAccess::class)->checkDownload($document);
        $attachment = $document->attachments()->findOrFail($attachmentId);

        abort_unless($attachment->disk === TransferAttachments::DISK
            && preg_match('/^[a-f0-9-]{36}\.(pdf|jpg|jpeg|png|webp)$/D', $attachment->path) === 1, 404);

        $disk = Storage::disk(TransferAttachments::DISK);
        abort_unless($disk->exists($attachment->path), 404);

        return $disk->download($attachment->path, $attachment->original_name, [
            'Content-Type' => 'application/octet-stream',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}

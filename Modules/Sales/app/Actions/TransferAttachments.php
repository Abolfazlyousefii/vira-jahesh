<?php

namespace Modules\Sales\Actions;

use finfo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

final class TransferAttachments
{
    public const DISK = 'transfer_documents';

    private const TYPES = [
        'application/pdf' => ['pdf'],
        'image/jpeg' => ['jpg', 'jpeg'],
        'image/png' => ['png'],
        'image/webp' => ['webp'],
    ];

    public function fingerprints(array $files): array
    {
        Validator::make(['attachments' => $files], ['attachments' => 'array|max:5', 'attachments.*' => 'required|file|max:5120'], [], ['attachments' => 'پیوست‌ها', 'attachments.*' => 'فایل پیوست'])->validate();

        return array_map(function (UploadedFile $file): array {
            $metadata = $this->metadata($file);

            return [$metadata['original_name'], $metadata['mime_type'], $metadata['size_bytes'], hash_file('sha256', $file->getRealPath())];
        }, array_values($files));
    }

    public function stage(array $files): array
    {
        Validator::make(['attachments' => $files], [
            'attachments' => 'array|max:5',
            'attachments.*' => 'required|file|max:5120',
        ], [], ['attachments' => 'پیوست‌ها', 'attachments.*' => 'فایل پیوست'])->validate();

        // Validate all content before writing any file.
        $metadata = [];
        foreach ($files as $file) {
            $metadata[] = $this->metadata($file);
        }

        $written = [];
        try {
            foreach (array_values($files) as $index => $file) {
                $row = $metadata[$index];
                $written[] = $row;
                $path = Storage::disk(self::DISK)->putFileAs('', $file, $row['path'], 'private');
                if ($path !== $row['path']) {
                    throw new RuntimeException('Transfer attachment write failed.');
                }
            }
        } catch (Throwable $exception) {
            $this->discard($written);
            throw $exception;
        }

        return $metadata;
    }

    private function metadata(UploadedFile $file): array
    {
        $realPath = $file->getRealPath();
        $extension = strtolower($file->getClientOriginalExtension());
        $mime = $realPath && is_file($realPath) ? (new finfo(FILEINFO_MIME_TYPE))->file($realPath) : false;
        $size = $realPath && is_file($realPath) ? filesize($realPath) : false;

        if (! $mime || ! isset(self::TYPES[$mime]) || ! in_array($extension, self::TYPES[$mime], true)
            || ! $size || $size > 5120 * 1024) {
            throw ValidationException::withMessages(['attachments' => 'فقط PDF، JPEG، PNG یا WebP معتبر تا ۵ مگابایت مجاز است.']);
        }

        if ($mime !== 'application/pdf') {
            $image = @getimagesize($realPath);
            if (! $image || $image['mime'] !== $mime) {
                throw ValidationException::withMessages(['attachments' => 'تصویر پیوست معتبر نیست.']);
            }
        }

        $name = preg_replace('~[\p{C}/\\\\%]+~u', '_', $file->getClientOriginalName());
        $name = mb_substr(trim($name ?? ''), 0, 180);

        return [
            'disk' => self::DISK,
            'path' => Str::uuid().'.'.$extension,
            'original_name' => $name !== '' ? $name : 'attachment.'.$extension,
            'mime_type' => $mime,
            'size_bytes' => $size,
            'uploaded_by' => auth()->id(),
        ];
    }

    public function discard(array $metadata): void
    {
        foreach ($metadata as $row) {
            try {
                Storage::disk(self::DISK)->delete($row['path']);
            } catch (Throwable $exception) {
                report($exception);
            }
        }
    }
}

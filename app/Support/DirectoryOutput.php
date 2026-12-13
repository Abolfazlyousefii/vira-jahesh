<?php

namespace App\Support;

use Illuminate\Support\Collection;

final class DirectoryOutput
{
    public function send(string $format, string $title, string $filename, array $headers, Collection $rows, string $backUrl, bool $filtered)
    {
        if ($format === 'print') {
            return response()->view('directories.print', compact('title', 'headers', 'rows', 'backUrl', 'filtered'))
                ->header('Cache-Control', 'private, no-store');
        }

        return response()->streamDownload(function () use ($rows, $headers): void {
            $stream = fopen('php://output', 'w');
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, $headers, ',', '"', '');
            foreach ($rows as $row) {
                fputcsv($stream, array_map(fn ($value) => is_string($value) && preg_match('/^[\p{Z}\p{C}]*[=+@-]|^[\t\r\n]/u', $value) ? "'".$value : $value, $row), ',', '"', '');
            }
            fclose($stream);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }
}

<?php

namespace App\Support;

use Symfony\Component\HttpFoundation\StreamedResponse;

/** CSV downloads that Excel and Google Sheets open (volunteer list, phase report, letterhead report). */
final class CsvExport
{
    /** @param iterable<array<int, mixed>> $rows */
    public static function download(string $filename, array $header, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($header, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");  // UTF-8 marker so Excel shows Malay names correctly
            fputcsv($out, $header);
            foreach ($rows as $row) {
                fputcsv($out, array_map([self::class, 'cell'], $row));
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    /** Text a person typed must never run as a spreadsheet formula (CSV injection). */
    public static function cell(mixed $value): string
    {
        $value = (string) $value;

        return preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }

    /** "volunteers-gotong-royong-2026-11-20.csv" */
    public static function filename(string $prefix, string $title = ''): string
    {
        $slug = \Illuminate\Support\Str::slug(\Illuminate\Support\Str::limit($title, 40, ''));

        return $prefix.($slug !== '' ? '-'.$slug : '').'-'.now()->setTimezone(config('app.display_timezone'))->format('Y-m-d').'.csv';
    }
}

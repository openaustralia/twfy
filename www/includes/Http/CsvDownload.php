<?php

namespace OpenAustralia\TWFY\Http;

use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A list sent as a CSV file to download.
 */
final class CsvDownload {

    /**
     * The response that sends the file.
     *
     * @param string $filename
     *   The name the browser saves it under.
     * @param list<string> $headings
     *   The first row.
     * @param iterable<list<int|string>> $rows
     *   One list of cells for each row.
     */
    public static function response(string $filename, array $headings, iterable $rows): StreamedResponse {
        return response()->streamDownload(function () use ($headings, $rows): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, $headings, escape: '');
            foreach ($rows as $row) {
                fputcsv($output, $row, escape: '');
            }
            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv;charset=UTF-8']);
    }

}

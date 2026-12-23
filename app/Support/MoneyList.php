<?php

namespace App\Support;

use Symfony\Component\HttpFoundation\StreamedResponse;

/** A money list as a spreadsheet file. */
class MoneyList
{
    /**
     * @param  list<string>  $headings
     * @param  iterable<list<mixed>>  $rows
     */
    public static function csv(string $filename, array $headings, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($headings, $rows): void {
            $output = fopen('php://output', 'w');
            if ($output === false) {
                return;
            }
            // Excel needs the mark to read Urdu.
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, $headings);
            foreach ($rows as $row) {
                fputcsv($output, SafeCsv::row($row));
            }
            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}

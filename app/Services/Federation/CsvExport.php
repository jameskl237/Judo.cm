<?php

namespace App\Services\Federation;

use Symfony\Component\HttpFoundation\StreamedResponse;

/** Fichier CSV qui s'ouvre directement dans Excel en français. */
class CsvExport
{
    /**
     * @param  list<string>  $headers
     * @param  iterable<array<int, mixed>>  $rows
     */
    public static function download(string $name, array $headers, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($headers, $rows) {
            $file = fopen('php://output', 'w');
            fwrite($file, "\xEF\xBB\xBF");
            fputcsv($file, $headers, ';', '"', '');
            foreach ($rows as $row) {
                fputcsv($file, array_map(self::cell(...), $row), ';', '"', '');
            }
            fclose($file);
        }, "judocm-$name-".today()->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Un texte saisi par un utilisateur ne doit jamais devenir une formule du tableur. */
    private static function cell(mixed $value): string
    {
        $text = (string) $value;

        return is_string($value) && preg_match('/^[=+\-@\t\r]/', $text) ? "'".$text : $text;
    }
}

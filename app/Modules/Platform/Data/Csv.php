<?php

namespace App\Modules\Platform\Data;

use RuntimeException;

/**
 * How the CRM writes CSV files (DES-0007 "Exporters", "Importers"), and how
 * it reads back the cells it wrote.
 */
final class Csv
{
    /**
     * Without it Excel misreads accents.
     */
    public const string BYTE_ORDER_MARK = "\u{FEFF}";

    /**
     * A text a spreadsheet would run as a formula gets an apostrophe in front.
     */
    public static function escaped(string $text): string
    {
        return $text !== '' && str_contains("=+-@\t\r\n", $text[0]) ? "'".$text : $text;
    }

    /**
     * The text without the apostrophe `escaped()` puts in front.
     */
    public static function unescaped(string $text): string
    {
        return strlen($text) > 1 && $text[0] === "'" && str_contains("=+-@\t\r\n", $text[1]) ? substr($text, 1) : $text;
    }

    /**
     * Writes one row.
     *
     * @param  resource  $stream
     * @param  list<string>  $cells
     */
    public static function put($stream, array $cells): void
    {
        if (fputcsv($stream, $cells, escape: '', eol: "\r\n") === false) {
            throw new RuntimeException('The CSV file cannot be written.');
        }
    }
}

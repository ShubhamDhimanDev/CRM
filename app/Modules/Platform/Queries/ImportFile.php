<?php

namespace App\Modules\Platform\Queries;

use App\Modules\Platform\Data\Csv;
use App\Modules\Platform\Models\ImportRun;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\LazyCollection;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Reads an uploaded CSV file: the first row holds the column names, and
 * empty rows are left out. Commas, semicolons and tabs separate cells,
 * whichever the first row uses. Text that is not UTF-8 is read as
 * Windows-1252, which Excel writes. Cells are trimmed and lose the
 * apostrophe that exports put in front of a formula.
 */
class ImportFile
{
    private const int NAME_MAX = 100;

    /**
     * The column names, each of them once: "Column 3" when it has none, and
     * "Email (2)" for the second "Email".
     *
     * @return list<string>
     */
    public function headers(string $path): array
    {
        $stream = $this->open($path);

        try {
            $names = $this->next($stream, $this->delimiter($stream)) ?? [];
        } finally {
            fclose($stream);
        }

        $headers = [];

        foreach ($names as $index => $name) {
            $name = $name === '' ? __('Column :number', ['number' => $index + 1]) : Str::limit($name, self::NAME_MAX, '');
            $unique = $name;

            for ($number = 2; in_array($unique, $headers, true); $number++) {
                $unique = $name.' ('.$number.')';
            }

            $headers[] = $unique;
        }

        return $headers;
    }

    /**
     * The rows after the first one that hold anything, with their number in
     * the file, where the column names are row 1.
     *
     * @return LazyCollection<int, list<string>>
     */
    public function rows(string $path): LazyCollection
    {
        return LazyCollection::make(function () use ($path) {
            $stream = $this->open($path);

            try {
                $delimiter = $this->delimiter($stream);
                $number = 0;

                while (($cells = $this->next($stream, $delimiter)) !== null) {
                    $number++;

                    if ($number > 1 && array_any($cells, fn (string $cell): bool => $cell !== '')) {
                        yield $number => $cells;
                    }
                }
            } finally {
                fclose($stream);
            }
        });
    }

    /**
     * Whether it can be a CSV file; one saved as an Excel workbook or as
     * UTF-16 text holds null bytes.
     */
    public function isText(string $path): bool
    {
        $stream = $this->open($path);
        $start = (string) fread($stream, 8192);
        fclose($stream);

        return ! str_contains($start, "\0");
    }

    /**
     * @return resource
     */
    private function open(string $path)
    {
        $stream = Storage::disk(ImportRun::DISK)->readStream($path);

        return is_resource($stream) ? $stream : throw new RuntimeException("The import file [{$path}] cannot be read.");
    }

    /**
     * The separator that splits the first row into most cells. The stream
     * is then at the first row, after a byte order mark.
     *
     * @param  resource  $stream
     * @return non-empty-string
     */
    private function delimiter($stream): string
    {
        $start = fread($stream, strlen(Csv::BYTE_ORDER_MARK)) === Csv::BYTE_ORDER_MARK ? strlen(Csv::BYTE_ORDER_MARK) : 0;
        $best = ',';
        $most = 0;

        foreach ([',', ';', "\t"] as $delimiter) {
            fseek($stream, $start);
            $count = count(fgetcsv($stream, null, $delimiter, escape: '') ?: []);

            if ($count > $most) {
                $best = $delimiter;
                $most = $count;
            }
        }

        fseek($stream, $start);

        return $best;
    }

    /**
     * The next row; null at the end of the file.
     *
     * @param  resource  $stream
     * @param  non-empty-string  $delimiter
     * @return list<string>|null
     */
    private function next($stream, string $delimiter): ?array
    {
        $cells = fgetcsv($stream, null, $delimiter, escape: '');

        return $cells === false ? null : array_map($this->tidy(...), $cells);
    }

    private function tidy(?string $cell): string
    {
        $cell ??= '';

        if (! mb_check_encoding($cell, 'UTF-8')) {
            $cell = (string) mb_convert_encoding($cell, 'UTF-8', 'Windows-1252');
        }

        return Csv::unescaped(trim($cell));
    }
}

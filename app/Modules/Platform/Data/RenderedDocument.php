<?php

namespace App\Modules\Platform\Data;

use Illuminate\Support\Str;

/**
 * A finished PDF and what it is of.
 */
final readonly class RenderedDocument
{
    /**
     * @param  string  $key  The registered document, for example `billing.invoice`
     * @param  int  $recordId  The id of the record it was made from
     * @param  string  $contents  The bytes of the PDF
     */
    public function __construct(
        public string $key,
        public int $recordId,
        public string $title,
        public ?string $number,
        public string $contents,
    ) {}

    /**
     * The name of the file for people: its number, else its title. Numbers may
     * hold a slash.
     */
    public function fileName(): string
    {
        $name = trim((string) preg_replace('/[^A-Za-z0-9._-]+/', '-', Str::ascii($this->number ?? $this->title)), '-.');

        return ($name === '' ? 'document' : $name).'.pdf';
    }
}

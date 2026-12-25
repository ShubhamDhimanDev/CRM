<?php

namespace App\Modules\Platform\Data;

/**
 * What a module puts in one document (DES-0009 "PDF documents").
 */
final readonly class DocumentData
{
    /**
     * @param  string  $title  Printed at the top, for example "Quote" or "Tax invoice"
     * @param  string|null  $number  The document's number; null while it has none
     * @param  array<string, mixed>  $view  The variables of the document's view, which escapes them
     * @param  DocumentSeller|null  $seller  The stored details of an issued document; null prints the current ones
     */
    public function __construct(
        public string $title,
        public ?string $number,
        public array $view = [],
        public ?DocumentSeller $seller = null,
    ) {}
}

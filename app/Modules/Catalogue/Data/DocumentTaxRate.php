<?php

namespace App\Modules\Catalogue\Data;

/**
 * The tax rate a document line keeps a copy of (DES-0009 T2).
 */
final readonly class DocumentTaxRate
{
    /**
     * @param  string  $percent  A decimal string from 0 to 100
     */
    public function __construct(
        public string $key,
        public string $name,
        public string $percent,
    ) {}
}

<?php

namespace App\Modules\Payments\Data;

/**
 * A card reader of the business.
 */
final readonly class CardReader
{
    /**
     * @param  string  $id  The provider's id of it
     * @param  bool|null  $isOnline  Null when it was not asked
     */
    public function __construct(
        public string $id,
        public string $name,
        public ?bool $isOnline = null,
    ) {}
}

<?php

namespace App\Modules\Communications\Data;

use App\Modules\Platform\Actions\StoreDocument;

/**
 * A stored file to send with an email.
 */
final readonly class MessageAttachment
{
    /**
     * @param  string  $path  On the private disk, as `StoreDocument` returned it
     * @param  string  $name  The file name the customer sees
     *
     * @see StoreDocument
     */
    public function __construct(
        public string $path,
        public string $name,
    ) {}
}

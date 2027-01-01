<?php

namespace App\Modules\Communications\Data;

use SensitiveParameter;

/**
 * A file a customer sent in a chat, as the provider gave it.
 */
final readonly class ChatFile
{
    /**
     * @param  string|null  $type  The media type, from an app that did not say it with the message
     */
    public function __construct(
        #[SensitiveParameter] public string $contents,
        public ?string $type = null,
    ) {}
}

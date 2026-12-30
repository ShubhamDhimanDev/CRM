<?php

namespace App\Modules\Communications\Data;

use SensitiveParameter;

/**
 * A file a customer sent in a chat, as the provider gave it.
 */
final readonly class ChatFile
{
    public function __construct(#[SensitiveParameter] public string $contents) {}
}

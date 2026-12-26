<?php

namespace App\Modules\Communications\Data;

use Illuminate\Http\UploadedFile;

/**
 * What a user wrote in the composer (DES-0012 "Writing").
 */
final readonly class WrittenEmail
{
    /**
     * @param  string  $key  Made by the composer: the same key is sent once
     * @param  list<EmailAddress>  $to
     * @param  list<EmailAddress>  $cc
     * @param  string|null  $subject  Null for an answer, which keeps the subject
     * @param  list<UploadedFile>  $files
     */
    public function __construct(
        public string $key,
        public array $to,
        public array $cc,
        public ?string $subject,
        public string $text,
        public array $files = [],
    ) {}
}

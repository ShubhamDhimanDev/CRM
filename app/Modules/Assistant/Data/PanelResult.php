<?php

namespace App\Modules\Assistant\Data;

/**
 * What the admin panel answered to an action.
 */
final readonly class PanelResult
{
    /**
     * @param  array<array-key, mixed>  $data
     */
    private function __construct(
        public bool $isSuccessful,
        public string $message,
        public array $data = [],
    ) {}

    /**
     * @param  array<array-key, mixed>  $data
     */
    public static function success(string $message, array $data = []): self
    {
        return new self(true, $message, $data);
    }

    /**
     * @param  array<string, list<string>>  $errors  Messages by field
     */
    public static function failure(string $message, array $errors = []): self
    {
        return new self(false, $message, $errors);
    }
}

<?php

namespace App\Modules\Assistant\Data;

/**
 * What the CRM answered to an action.
 */
final readonly class PanelResult
{
    /**
     * @param  array<array-key, mixed>  $data
     * @param  string|null  $component  The page component, of a page
     * @param  list<string>  $deferred  The parts the page loads after it is shown
     */
    private function __construct(
        public bool $isSuccessful,
        public string $message,
        public array $data = [],
        public ?string $component = null,
        public array $deferred = [],
    ) {}

    /**
     * @param  array<array-key, mixed>  $data
     * @param  list<string>  $deferred
     */
    public static function success(string $message, array $data = [], ?string $component = null, array $deferred = []): self
    {
        return new self(true, $message, $data, $component, $deferred);
    }

    /**
     * @param  array<string, list<string>>  $errors  Messages by field
     */
    public static function failure(string $message, array $errors = []): self
    {
        return new self(false, $message, $errors);
    }
}

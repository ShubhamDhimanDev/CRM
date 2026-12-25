<?php

namespace App\Modules\Platform\Data\Imports;

use App\Modules\Platform\Enums\ImportRowOutcome;

/**
 * What became of one row, for the counts and the report.
 */
final readonly class ImportRowResult
{
    private function __construct(
        public ImportRowOutcome $outcome,
        public string $reason = '',
    ) {}

    public static function created(string $note = ''): self
    {
        return new self(ImportRowOutcome::Created, $note);
    }

    /**
     * The row belongs to a record that was there already.
     */
    public static function updated(string $note = ''): self
    {
        return new self(ImportRowOutcome::Updated, $note);
    }

    public static function rejected(string $reason): self
    {
        return new self(ImportRowOutcome::Rejected, $reason);
    }
}

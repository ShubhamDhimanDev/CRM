<?php

namespace App\Modules\Platform\Enums;

/**
 * What an import did with a row (DES-0007 "Importers", #14).
 */
enum ImportRowOutcome: string
{
    case Created = 'created';
    case Updated = 'updated';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Created => 'Created',
            self::Updated => 'Updated',
            self::Rejected => 'Rejected',
        };
    }

    /**
     * The column of `import_runs` that counts it.
     */
    public function countColumn(): string
    {
        return $this->value.'_count';
    }
}

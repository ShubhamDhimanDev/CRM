<?php

namespace App\Modules\Scheduling\Data\Settings;

use App\Modules\Platform\Contracts\Concerns\ReadsSettingsValues;
use App\Modules\Platform\Contracts\SettingsGroup;

/**
 * Group `scheduling.job_sheet` (DES-0022): the checklist of every job, what
 * the customer signs, and what a technician is asked for before a job is
 * done.
 */
final class JobSheetSettings implements SettingsGroup
{
    use ReadsSettingsValues;

    public const int ITEMS_MAX = 30;

    public const int LABEL_MAX = 200;

    public const int STATEMENT_MAX = 500;

    private const string STATEMENT_DEFAULT = 'I confirm that the work was done.';

    /**
     * @param  list<string>  $checklist
     */
    public function __construct(
        public readonly array $checklist,
        public readonly string $signature_statement,
        public readonly bool $asks_checklist,
        public readonly bool $asks_photo,
        public readonly bool $asks_signature,
    ) {}

    public static function group(): string
    {
        return 'scheduling.job_sheet';
    }

    public static function defaults(): array
    {
        return [
            'checklist' => [],
            'signature_statement' => self::STATEMENT_DEFAULT,
            'asks_checklist' => false,
            'asks_photo' => false,
            'asks_signature' => false,
        ];
    }

    public static function rules(): array
    {
        return [
            'checklist' => ['present', 'list', 'max:'.self::ITEMS_MAX],
            'checklist.*' => ['required', 'string', 'max:'.self::LABEL_MAX, 'distinct'],
            'signature_statement' => ['required', 'string', 'max:'.self::STATEMENT_MAX],
            'asks_checklist' => ['required', 'boolean'],
            'asks_photo' => ['required', 'boolean'],
            'asks_signature' => ['required', 'boolean'],
        ];
    }

    public static function fromArray(array $values): static
    {
        $values = [...self::defaults(), ...$values];

        return new self(
            array_values(array_unique(self::stringList($values['checklist']))),
            self::nullableString($values['signature_statement']) ?? self::STATEMENT_DEFAULT,
            self::boolValue($values['asks_checklist'], false),
            self::boolValue($values['asks_photo'], false),
            self::boolValue($values['asks_signature'], false),
        );
    }

    public function toArray(): array
    {
        return [
            'checklist' => $this->checklist,
            'signature_statement' => $this->signature_statement,
            'asks_checklist' => $this->asks_checklist,
            'asks_photo' => $this->asks_photo,
            'asks_signature' => $this->asks_signature,
        ];
    }
}

<?php

namespace App\Modules\Pipelines\Data\Settings;

use App\Modules\Platform\Contracts\Concerns\ReadsSettingsValues;
use App\Modules\Platform\Contracts\SettingsGroup;

/**
 * Group `pipelines.board` (DES-0007 "Settings groups"): how many days won
 * and lost deals stay in the board's won and lost columns. Default 30.
 */
final class PipelineBoardSettings implements SettingsGroup
{
    use ReadsSettingsValues;

    public const int CLOSED_DAYS_MAX = 365;

    public function __construct(public readonly int $closed_days_shown) {}

    public static function group(): string
    {
        return 'pipelines.board';
    }

    public static function defaults(): array
    {
        return ['closed_days_shown' => 30];
    }

    public static function rules(): array
    {
        return ['closed_days_shown' => ['required', 'integer', 'between:1,'.self::CLOSED_DAYS_MAX]];
    }

    public static function fromArray(array $values): static
    {
        $days = self::intValue([...self::defaults(), ...$values]['closed_days_shown'], 30);

        return new self($days >= 1 && $days <= self::CLOSED_DAYS_MAX ? $days : 30);
    }

    public function toArray(): array
    {
        return ['closed_days_shown' => $this->closed_days_shown];
    }
}

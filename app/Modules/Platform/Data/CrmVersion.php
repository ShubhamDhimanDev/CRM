<?php

namespace App\Modules\Platform\Data;

use InvalidArgumentException;

/**
 * A core or pack version, `MAJOR.MINOR.PATCH` with an optional pre-release
 * suffix (ADR-0008 section 1).
 */
final readonly class CrmVersion
{
    public const string PATTERN = '/^(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)(-[0-9A-Za-z.-]+)?$/D';

    private function __construct(
        public string $value,
        public int $major,
    ) {}

    /**
     * @throws InvalidArgumentException when the value is not a version
     */
    public static function parse(string $value): self
    {
        if (preg_match(self::PATTERN, $value, $matches) !== 1) {
            throw new InvalidArgumentException("[{$value}] is not a version (MAJOR.MINOR.PATCH).");
        }

        return new self($value, (int) $matches[1]);
    }

    public static function isValid(string $value): bool
    {
        return preg_match(self::PATTERN, $value) === 1;
    }

    /**
     * -1, 0 or 1 when this version is lower than, equal to or higher than the other.
     */
    public function compare(self $other): int
    {
        return version_compare($this->value, $other->value);
    }

    public function isLowerThan(self $other): bool
    {
        return $this->compare($other) < 0;
    }
}

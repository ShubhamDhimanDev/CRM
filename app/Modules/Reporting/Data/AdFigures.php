<?php

namespace App\Modules\Reporting\Data;

use App\Modules\Platform\Data\Money;

/**
 * What ads cost next to what they brought in: only the leads and the won
 * value of the channels or campaigns the money went to. Null when it cannot
 * be told which those are.
 */
final readonly class AdFigures
{
    public function __construct(
        public Money $spend,
        public ?int $leads = null,
        public ?Money $value = null,
    ) {}

    /**
     * Several as one; null when there are none.
     *
     * @param  list<self>  $figures
     */
    public static function together(array $figures): ?self
    {
        return $figures === [] ? null : new self(
            array_reduce($figures, fn (Money $total, self $one): Money => $total->plus($one->spend), Money::zero()),
            array_sum(array_map(fn (self $one): int => $one->leads ?? 0, $figures)),
            array_reduce($figures, fn (Money $total, self $one): Money => $total->plus($one->value ?? Money::zero()), Money::zero()),
        );
    }

    /**
     * Null while they brought no lead.
     */
    public function costPerLead(): ?Money
    {
        return $this->leads === null || $this->leads === 0 ? null : Money::of($this->spend->amount->div($this->leads, Money::SCALE));
    }

    /**
     * How many times the spend was won back, such as 4.2.
     */
    public function returnOnSpend(): ?float
    {
        return $this->value === null || $this->spend->isZero() ? null : round((float) $this->value->amount->div($this->spend->amount, 6)->value, 2);
    }

    /**
     * @return array{spend: string, costPerLead: string|null, returnOnSpend: float|null}
     */
    public function toArray(): array
    {
        return [
            'spend' => $this->spend->storageValue(),
            'costPerLead' => $this->costPerLead()?->storageValue(),
            'returnOnSpend' => $this->returnOnSpend(),
        ];
    }
}

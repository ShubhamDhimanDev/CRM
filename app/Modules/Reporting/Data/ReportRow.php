<?php

namespace App\Modules\Reporting\Data;

use App\Modules\Platform\Data\Money;

/**
 * The figures of one group of deals in a period: the leads that came in, and
 * the deals that were won and lost in it, whenever they came in.
 */
final readonly class ReportRow
{
    /**
     * @param  int  $answered  The online leads of the period that somebody contacted
     * @param  int  $answerSeconds  How long those waited, added up
     * @param  Money  $value  What the won deals are worth
     * @param  AdFigures|null  $ads  Null without ad spend, or for a reader who may not see it
     */
    public function __construct(
        public string $name,
        public int $leads,
        public int $answered,
        public int $answerSeconds,
        public int $won,
        public int $lost,
        public Money $value,
        public ?AdFigures $ads = null,
    ) {}

    /**
     * Several rows as one.
     *
     * @param  list<self>  $rows
     */
    public static function together(string $name, array $rows): self
    {
        $sum = fn (string $figure): int => array_sum(array_column($rows, $figure));

        return new self(
            $name,
            $sum('leads'),
            $sum('answered'),
            $sum('answerSeconds'),
            $sum('won'),
            $sum('lost'),
            array_reduce($rows, fn (Money $total, self $row): Money => $total->plus($row->value), Money::zero()),
            AdFigures::together(array_values(array_filter(array_column($rows, 'ads')))),
        );
    }

    public function withAds(?AdFigures $ads): self
    {
        return new self($this->name, $this->leads, $this->answered, $this->answerSeconds, $this->won, $this->lost, $this->value, $ads);
    }

    /**
     * The average time to the first contact; null while nobody was contacted.
     */
    public function responseSeconds(): ?int
    {
        return $this->answered === 0 ? null : (int) round($this->answerSeconds / $this->answered);
    }

    /**
     * Won deals of those closed, from 0 to 1; null while nothing was closed.
     */
    public function winRate(): ?float
    {
        $closed = $this->won + $this->lost;

        return $closed === 0 ? null : round($this->won / $closed, 4);
    }

    /**
     * @return array{name: string, leads: int, responseSeconds: int|null, won: int, lost: int, winRate: float|null, value: string, ads: array{spend: string, costPerLead: string|null, returnOnSpend: float|null}|null}
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'leads' => $this->leads,
            'responseSeconds' => $this->responseSeconds(),
            'won' => $this->won,
            'lost' => $this->lost,
            'winRate' => $this->winRate(),
            'value' => $this->value->storageValue(),
            'ads' => $this->ads?->toArray(),
        ];
    }
}

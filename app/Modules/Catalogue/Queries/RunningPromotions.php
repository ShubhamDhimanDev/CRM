<?php

namespace App\Modules\Catalogue\Queries;

use App\Modules\Catalogue\Models\Promotion;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * The promotions that count today, as the business counts days (DES-0027).
 */
class RunningPromotions
{
    public function __construct(private readonly Settings $settings) {}

    /**
     * The oldest first, with the ids of the items they are limited to.
     *
     * @return Collection<int, Promotion>
     */
    public function get(): Collection
    {
        $today = $this->today();

        return Promotion::query()
            ->with('items:catalogue_items.id')
            ->where('is_active', true)
            ->whereDate('starts_on', '<=', $today)
            ->where(fn ($query) => $query->whereNull('ends_on')->orWhereDate('ends_on', '>=', $today))
            ->orderBy('id')
            ->get();
    }

    /**
     * `Y-m-d`.
     */
    public function today(): string
    {
        return CarbonImmutable::now($this->settings->get(RegionalSettings::class)->timezone)->toDateString();
    }
}

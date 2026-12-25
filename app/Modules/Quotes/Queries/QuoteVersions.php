<?php

namespace App\Modules\Quotes\Queries;

use App\Models\User;
use App\Modules\Quotes\Models\Quote;

/**
 * All versions of a quote for the quote page (DES-0009 T7), the first one
 * first: the quote it began with and every quote made from that one. It
 * leaves out versions the user may not see.
 */
class QuoteVersions
{
    public function __construct(private readonly QuoteStates $states) {}

    /**
     * @return list<array{id: int, number: string, status: string, total: string, currency: string, createdAt: string|null, sentAt: string|null}>
     */
    public function handle(Quote $quote, User $user): array
    {
        // A new version stays on the deal and always has a higher id.
        $quotes = Quote::query()->where('deal_id', $quote->deal_id)->orderBy('id')->get()->keyBy('id');
        $first = $quote->id;

        while (($parent = $quotes->get($first)?->revised_from_id) !== null && $quotes->has($parent)) {
            $first = $parent;
        }

        $family = [$first => true];
        $versions = [];

        foreach ($quotes as $version) {
            if ($version->id !== $first && ! isset($family[$version->revised_from_id ?? 0])) {
                continue;
            }

            $family[$version->id] = true;

            if (! $user->can('view', $version)) {
                continue;
            }

            $versions[] = [
                'id' => $version->id,
                'number' => $version->number,
                'status' => $this->states->of($version)->value,
                'total' => $version->total->storageValue(),
                'currency' => $version->currency,
                'createdAt' => $version->created_at?->toIso8601String(),
                'sentAt' => $version->sent_at?->toIso8601String(),
            ];
        }

        return $versions;
    }
}

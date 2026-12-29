<?php

namespace App\Modules\Communications\Queries;

use App\Modules\Communications\Data\MarketingFooter;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\DocumentSeller;
use App\Modules\Platform\Data\Settings\BrandSettings;
use App\Modules\Platform\Data\Settings\BusinessSettings;

/**
 * The lines under every follow-up email, from the business settings. Nobody
 * can switch them off.
 */
class MarketingFooterQuery
{
    public function __construct(private readonly Settings $settings) {}

    /**
     * @param  string|null  $linkToken  Null for a preview, whose link leads nowhere
     */
    public function handle(?string $linkToken): MarketingFooter
    {
        $seller = DocumentSeller::fromSettings($this->settings->get(BusinessSettings::class), $this->settings->get(BrandSettings::class));

        return new MarketingFooter(
            sender: implode(' · ', array_filter([
                $seller->name,
                $seller->legalName(),
                implode(', ', $seller->addressLines(app()->getLocale())),
                ...$seller->contactLines(),
            ], fn (?string $part): bool => $part !== null && $part !== '')),
            unsubscribeUrl: $linkToken === null ? '#' : route('communications.unsubscribe.show', ['token' => $linkToken]),
        );
    }
}

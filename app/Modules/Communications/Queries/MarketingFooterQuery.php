<?php

namespace App\Modules\Communications\Queries;

use App\Modules\Communications\Data\MarketingFooter;
use App\Modules\Communications\Enums\ChannelType;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\DocumentSeller;
use App\Modules\Platform\Data\Settings\BrandSettings;
use App\Modules\Platform\Data\Settings\BusinessSettings;

/**
 * The lines under every follow-up message, from the business settings. Nobody
 * can switch them off.
 */
class MarketingFooterQuery
{
    public function __construct(
        private readonly Settings $settings,
        private readonly MessageChannels $channels,
    ) {}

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

    /**
     * Who writes and how to opt out, as short as it can be, because every SMS
     * costs. With a link when the sender takes no replies.
     *
     * @param  string|null  $linkToken  Null for a preview
     */
    public function forSms(?string $linkToken): string
    {
        $name = DocumentSeller::fromSettings($this->settings->get(BusinessSettings::class), $this->settings->get(BrandSettings::class))->name;

        if ($this->channels->find(ChannelType::Sms)?->acceptsReplies() !== false) {
            return __(':name. Reply STOP to opt out', ['name' => $name]);
        }

        return __(':name. Opt out: :url', ['name' => $name, 'url' => $linkToken === null ? url('/') : route('communications.unsubscribe.show', ['token' => $linkToken])]);
    }
}

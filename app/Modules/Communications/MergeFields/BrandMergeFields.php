<?php

namespace App\Modules\Communications\MergeFields;

use App\Modules\Communications\Contracts\MergeFieldProvider;
use App\Modules\Communications\Data\MergeField;
use App\Modules\Communications\Data\Settings\FollowUpSettings;
use App\Modules\Communications\Enums\MergeFieldType;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Settings\BrandSettings;
use App\Modules\Platform\Data\Settings\BusinessSettings;

/**
 * The merge fields `brand.*`: the business as its customers know it.
 */
class BrandMergeFields implements MergeFieldProvider
{
    public function __construct(private readonly Settings $settings) {}

    public static function namespace(): string
    {
        return 'brand';
    }

    public static function fields(): array
    {
        return [
            new MergeField('name', 'Brand name'),
            new MergeField('phone', 'Business phone'),
            new MergeField('email', 'Business email'),
            new MergeField('website', 'Website', MergeFieldType::Url),
            new MergeField('review_url', 'Review page', MergeFieldType::Url),
        ];
    }

    public static function recordClass(): ?string
    {
        return null;
    }

    public function values(?object $record): array
    {
        $business = $this->settings->get(BusinessSettings::class);

        return [
            'name' => $this->settings->get(BrandSettings::class)->name(),
            'phone' => $business->phone,
            'email' => $business->email,
            'website' => $business->website,
            'review_url' => $this->settings->get(FollowUpSettings::class)->review_url,
        ];
    }

    public function samples(): array
    {
        $values = $this->values(null);

        return [...$values, 'review_url' => $values['review_url'] ?? 'https://example.com/review'];
    }
}

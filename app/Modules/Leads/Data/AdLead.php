<?php

namespace App\Modules\Leads\Data;

/**
 * A lead as an ad platform gives it: the answers, and the ad it came from.
 */
final readonly class AdLead
{
    /**
     * The entry of `lead_submissions.payload` with the ad's details, beside
     * the answers.
     */
    public const string PAYLOAD_KEY = '_ad';

    /**
     * The longest id that can be stored.
     */
    public const int ID_MAX = 191;

    /**
     * @param  string  $id  The platform's id of the lead
     * @param  array<string, string|list<string>>  $answers  By the name of the question
     * @param  array<string, string>  $clickIds  By name, such as `gclid`
     * @param  list<AdFormQuestion>  $questions  What the lead itself tells about its form, for a platform that cannot be asked
     */
    public function __construct(
        public string $id,
        public string $formId,
        public array $answers = [],
        public ?string $campaignId = null,
        public ?string $campaignName = null,
        public ?string $adsetId = null,
        public ?string $adsetName = null,
        public ?string $adId = null,
        public ?string $adName = null,
        public array $clickIds = [],
        public array $questions = [],
    ) {}

    /**
     * What is stored of it. The ad's details go under one key of their own,
     * named like the attribution columns, so no answer can pass for them.
     *
     * @return array<string, mixed>
     */
    public function toPayload(?string $formName): array
    {
        return [
            ...array_diff_key(FormFields::clean($this->answers), [self::PAYLOAD_KEY => true]),
            self::PAYLOAD_KEY => array_filter([
                'campaign_id' => $this->campaignId,
                'campaign_name' => $this->campaignName,
                'adset_id' => $this->adsetId,
                'adset_name' => $this->adsetName,
                'ad_id' => $this->adId,
                'ad_name' => $this->adName,
                'form_external_id' => $this->formId,
                'form_name' => $formName,
                'click_ids' => $this->clickIds,
            ], fn (string|array|null $value): bool => $value !== null && $value !== '' && $value !== []),
        ];
    }
}

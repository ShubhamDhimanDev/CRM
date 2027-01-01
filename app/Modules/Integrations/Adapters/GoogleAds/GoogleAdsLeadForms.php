<?php

namespace App\Modules\Integrations\Adapters\GoogleAds;

use App\Modules\Integrations\Data\ProviderField;
use App\Modules\Integrations\Queries\ActiveConnection;
use App\Modules\Leads\Contracts\AdLeadSource;
use App\Modules\Leads\Data\AdForm;
use App\Modules\Leads\Data\AdFormQuestion;
use App\Modules\Leads\Data\AdLead;
use App\Modules\Leads\Data\FormFields;
use RuntimeException;

/**
 * The lead forms of Google Ads, on Search, YouTube and Display (#15,
 * DES-0045). Google sends each lead with its answers to the webhook and has
 * nothing to ask in return, so a form is known from its first lead on.
 */
class GoogleAdsLeadForms implements AdLeadSource
{
    public const string KEY = 'google_ads';

    public const string LABEL = 'Google Ads';

    /**
     * Where the answers to Google's own questions usually go.
     */
    private const array TARGETS = [
        'FULL_NAME' => 'contact.first_name',
        'FIRST_NAME' => 'contact.first_name',
        'LAST_NAME' => 'contact.last_name',
        'EMAIL' => 'contact.email',
        'WORK_EMAIL' => 'contact.email',
        'PHONE_NUMBER' => 'contact.phone',
        'PHONE_NUMBER_VERIFIED' => 'contact.phone',
        'WORK_PHONE' => 'contact.phone',
        'STREET_ADDRESS' => 'contact.address_line1',
        'CITY' => 'contact.locality',
        'REGION' => 'contact.region',
        'POSTAL_CODE' => 'contact.postcode',
        'COUNTRY' => 'contact.country_code',
    ];

    public function __construct(private readonly ActiveConnection $connections) {}

    /**
     * @return list<ProviderField>
     */
    public static function fields(): array
    {
        return [
            new ProviderField('webhook_key', 'Webhook key', secret: true, help: 'Any long text you make up. Enter the same one at Google. Whoever knows it can send leads to the CRM.'),
        ];
    }

    /**
     * @return list<string>
     */
    public static function setupSteps(): array
    {
        return [
            'Make up a webhook key, enter it below and connect.',
            'In Google Ads under Campaigns, Assets, open your lead form, or create one and save it.',
            'In the form open "Export leads from Google Ads", then "Other data integration options". Enter the webhook address below and the same key.',
            'Choose "Send test data" and save. The form then appears here under Lead sources, switched off. The test itself makes no lead.',
            'Check there where the answers go, and switch the form on. Do this for every lead form.',
        ];
    }

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return self::LABEL;
    }

    public function isAvailable(): bool
    {
        return $this->connections->exists(self::KEY);
    }

    public function canListForms(): bool
    {
        return false;
    }

    public function listForms(): array
    {
        return [];
    }

    public function findForm(string $formId): ?AdForm
    {
        return null;
    }

    public function fetchLead(string $externalId): AdLead
    {
        throw new RuntimeException('Google Ads sends its leads and gives none on request.');
    }

    /**
     * The lead in a delivery; null when it lacks the id of the lead or form.
     *
     * @param  array<array-key, mixed>  $given
     */
    public function read(array $given): ?AdLead
    {
        $id = $this->text($given['lead_id'] ?? null);
        $formId = $this->text($given['form_id'] ?? null);

        if ($id === null || $formId === null) {
            return null;
        }

        $answers = [];
        $questions = [];

        foreach (is_array($given['user_column_data'] ?? null) ? $given['user_column_data'] : [] as $column) {
            $label = is_array($column) ? $this->text($column['column_name'] ?? null) : null;
            $columnId = is_array($column) ? $this->text($column['column_id'] ?? null) ?? $label : null;
            $name = $columnId === null ? '' : FormFields::name($columnId);

            if ($name === '') {
                continue;
            }

            $questions[$name] = new AdFormQuestion($name, $label, self::TARGETS[$columnId] ?? null);
            $answer = $this->text($column['string_value'] ?? null);

            if ($answer !== null) {
                $answers[$name] = $answer;
            }
        }

        return new AdLead(
            id: strlen($id) > AdLead::ID_MAX ? 'sha256:'.hash('sha256', $id) : $id,
            formId: $formId,
            answers: $answers,
            campaignId: $this->text($given['campaign_id'] ?? null),
            adsetId: $this->text($given['adgroup_id'] ?? null) ?? $this->text($given['asset_group_id'] ?? null),
            adId: $this->text($given['creative_id'] ?? null),
            clickIds: array_filter(['gclid' => $this->text($given['gcl_id'] ?? null)], is_string(...)),
            questions: array_values($questions),
        );
    }

    /**
     * Google sends 0 for an id that does not apply.
     */
    private function text(mixed $value): ?string
    {
        $text = is_string($value) || is_int($value) ? trim(mb_scrub((string) $value)) : '';

        return $text === '' || $value === 0 ? null : $text;
    }
}

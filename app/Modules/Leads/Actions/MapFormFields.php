<?php

namespace App\Modules\Leads\Actions;

use App\Modules\Communications\Data\ConsentAnswer;
use App\Modules\Contacts\Data\ContactData;
use App\Modules\Leads\Data\AdLead;
use App\Modules\Leads\Data\AttributionData;
use App\Modules\Leads\Data\FieldTargets;
use App\Modules\Leads\Data\FormFields;
use App\Modules\Leads\Data\FormOptions;
use App\Modules\Leads\Data\LeadData;
use App\Modules\Leads\Enums\SourceType;
use App\Modules\Leads\Models\LeadSource;
use App\Modules\Leads\Queries\FormFinder;
use App\Modules\Pipelines\Actions\DealRules;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Contracts\CustomFields;
use App\Modules\Platform\Enums\CustomFieldStorage;
use App\Modules\Platform\Models\CustomField;
use Illuminate\Support\Facades\Validator;

/**
 * Turns the fields of a form post into a lead with the source's field map
 * (DES-0007 "Lead capture"). Nobody can correct a lead afterwards, so a
 * detail that does not fit never refuses it: long text is cut, and an email,
 * phone number or country that cannot be stored goes into the message. So does
 * a web address in a name, because emails greet people by their name; a dot
 * inside a name gets a space behind it, so that mail programs make no link.
 *
 * UTM values, click ids, the referrer and the landing page need no mapping:
 * they are taken by their own names, else from the landing page's address. An
 * ad platform's lead brings the names and ids of its campaign and ad along.
 */
class MapFormFields
{
    private const int MESSAGE_MAX = 20000;

    /** The longest value of each contact column that is cut rather than moved. */
    private const array CONTACT_LENGTHS = [
        'first_name' => 100,
        'last_name' => 100,
        'address_line1' => 255,
        'address_line2' => 255,
        'locality' => 100,
        'region' => 100,
        'postcode' => 20,
    ];

    /** What the contact Actions ask of the columns that cannot be cut. */
    private const array CONTACT_RULES = [
        'email' => ['email', 'max:255'],
        'phone' => ['max:40'],
        'country_code' => ['size:2', 'alpha:ascii'],
    ];

    public function __construct(
        private readonly CustomFields $customFields,
        private readonly FormFinder $formFinder,
    ) {}

    /**
     * @param  array<string, mixed>  $fields  The stored payload
     */
    public function handle(LeadSource $source, array $fields): LeadData
    {
        $ad = $source->type === SourceType::AdPlatform ? $fields[AdLead::PAYLOAD_KEY] ?? [] : [];
        $byName = [];

        foreach (FormFields::clean($source->type === SourceType::AdPlatform ? array_diff_key($fields, [AdLead::PAYLOAD_KEY => true]) : $fields) as $name => $value) {
            $byName[FormFields::comparableName($name)] ??= $value;
        }

        $mapped = [];

        foreach ($source->field_map ?? [] as $field => $target) {
            $value = $byName[FormFields::comparableName((string) $field)] ?? null;

            if ($value !== null) {
                $mapped[$target][(string) $field] = $value;
            }
        }

        [$contact, $leftOver] = $this->contact($mapped);
        $searched = $this->formFinder->searched($source, $fields);

        return new LeadData(
            contact: $contact,
            title: mb_substr($this->first($mapped, FieldTargets::DEAL_TITLE) ?? '', 0, DealRules::TITLE_MAX),
            customFields: $this->customFieldValues($this->withSearched($mapped, $searched['fields'])),
            message: $this->message($mapped, $leftOver, $searched['text']),
            attribution: $this->attribution($mapped, $byName, is_array($ad) ? $ad : []),
            productIds: $searched['productIds'],
            productNames: $this->productNames($mapped),
            marketingConsent: $this->consent($source, $mapped[FieldTargets::MARKETING_CONSENT] ?? [], 'Agrees to marketing emails (field :field)'),
            smsConsent: $this->consent($source, $mapped[FieldTargets::SMS_CONSENT] ?? [], 'Agrees to marketing SMS (field :field)'),
        );
    }

    /**
     * What the visitor ticked: the text next to the box, when the form has its
     * own. Otherwise only the name of the field, as a website may show any text.
     *
     * @param  array<string, mixed>  $answers  By field name
     */
    private function consent(LeadSource $source, array $answers, string $default): ?string
    {
        foreach ($answers as $name => $answer) {
            if (ConsentAnswer::isYes($answer)) {
                return FormOptions::of($source)->fields[$name]['label'] ?? __($default, ['field' => $name]);
            }
        }

        return null;
    }

    /**
     * The contact, and the details that do not fit it by field name.
     *
     * @param  array<string, non-empty-array<string, mixed>>  $mapped
     * @return array{ContactData, array<string, string>}
     */
    private function contact(array $mapped): array
    {
        $values = [];
        $leftOver = [];

        foreach (FieldTargets::CONTACT as $target) {
            $column = substr($target, strlen('contact.'));
            $value = $this->first($mapped, $target);

            if ($value === null) {
                continue;
            }

            if ($column === 'first_name' || $column === 'last_name') {
                if (preg_match('~://|\bwww\.~iu', $value) === 1) {
                    $leftOver[(string) array_key_first($mapped[$target])] = $value;

                    continue;
                }

                $value = (string) preg_replace('/\.(?=[^\s.])/u', '. ', $value);
            }

            $value = mb_substr($value, 0, self::CONTACT_LENGTHS[$column] ?? null);

            if (Validator::make([$column => $value], [$column => self::CONTACT_RULES[$column] ?? []])->passes()) {
                $values[$column] = $value;
            } else {
                $leftOver[(string) array_key_first($mapped[$target])] = $value;
            }
        }

        return [new ContactData(
            firstName: $values['first_name'] ?? '',
            lastName: $values['last_name'] ?? null,
            email: $values['email'] ?? null,
            phone: $values['phone'] ?? null,
            addressLine1: $values['address_line1'] ?? null,
            addressLine2: $values['address_line2'] ?? null,
            locality: $values['locality'] ?? null,
            region: $values['region'] ?? null,
            postcode: $values['postcode'] ?? null,
            countryCode: $values['country_code'] ?? null,
        ), $leftOver];
    }

    /**
     * The fields mapped to the message, each under its name when there are
     * several, the contact details that did not fit, and what they looked for
     * in the product finder.
     *
     * @param  array<string, non-empty-array<string, mixed>>  $mapped
     * @param  array<string, string>  $leftOver
     */
    private function message(array $mapped, array $leftOver, ?string $searched): ?string
    {
        $fields = $mapped[FieldTargets::MESSAGE] ?? [];
        $parts = [];

        foreach ($fields as $name => $value) {
            $parts[] = count($fields) === 1 ? $this->text($value) : $name.': '.$this->text($value);
        }

        foreach ($leftOver as $name => $value) {
            $parts[] = $name.': '.$value;
        }

        if ($searched !== null) {
            $parts[] = __('Looked for:').' '.$searched;
        }

        return $parts === [] ? null : mb_substr(implode("\n\n", $parts), 0, self::MESSAGE_MAX);
    }

    /**
     * What a visitor chose in the product finder also fills the deal's field
     * with the same key, such as a size, unless the form asks for it itself.
     *
     * @param  array<string, non-empty-array<string, mixed>>  $mapped
     * @param  array<string, string>  $searched
     * @return array<string, non-empty-array<string, mixed>>
     */
    private function withSearched(array $mapped, array $searched): array
    {
        $dealFields = $this->customFields->definitions(Deal::ALIAS)->keyBy('key');

        foreach ($searched as $key => $value) {
            if ($dealFields->has($key)) {
                $mapped[FieldTargets::CUSTOM_FIELD_PREFIX.$key] ??= [$key => $value];
            }
        }

        return $mapped;
    }

    /**
     * @param  array<string, non-empty-array<string, mixed>>  $mapped
     * @return list<string>
     */
    private function productNames(array $mapped): array
    {
        $names = [];

        foreach ($mapped[FieldTargets::PRODUCT] ?? [] as $value) {
            foreach (is_array($value) ? $value : [$value] as $name) {
                $names[] = (string) $this->text($name);
            }
        }

        return $names;
    }

    /**
     * @param  array<string, non-empty-array<string, mixed>>  $mapped
     * @param  array<string, mixed>  $byName
     * @param  array<array-key, mixed>  $ad  What the ad platform says about the ad; it counts before any answer
     */
    private function attribution(array $mapped, array $byName, array $ad): AttributionData
    {
        $landingPage = $this->first($mapped, 'attribution.landing_page') ?? $this->text($byName['landing_page'] ?? null);
        parse_str((string) parse_url((string) $landingPage, PHP_URL_QUERY), $query);
        $query = FormFields::clean($query);

        $value = fn (string $name): ?string => $this->first($mapped, FieldTargets::ATTRIBUTION_PREFIX.$name)
            ?? $this->text($byName[$name] ?? null)
            ?? $this->text($query[$name] ?? null);
        $mappedValue = fn (string $name): ?string => $this->text($ad[$name] ?? null) ?? $this->first($mapped, FieldTargets::ATTRIBUTION_PREFIX.$name);

        $clickIds = [];

        $adClickIds = is_array($ad['click_ids'] ?? null) ? $ad['click_ids'] : [];

        foreach (FieldTargets::CLICK_IDS as $name) {
            $clickIds[$name] = $this->text($adClickIds[$name] ?? null) ?? $value($name);
        }

        return new AttributionData(
            utmSource: $value('utm_source'),
            utmMedium: $value('utm_medium'),
            utmCampaign: $value('utm_campaign'),
            utmTerm: $value('utm_term'),
            utmContent: $value('utm_content'),
            referrer: $mappedValue('referrer') ?? $this->text($byName['referrer'] ?? null),
            landingPage: $landingPage,
            clickIds: array_filter($clickIds, is_string(...)),
            campaignId: $mappedValue('campaign_id'),
            adsetId: $mappedValue('adset_id'),
            adId: $mappedValue('ad_id'),
            formExternalId: $mappedValue('form_external_id'),
            campaignName: $mappedValue('campaign_name'),
            adsetName: $mappedValue('adset_name'),
            adName: $mappedValue('ad_name'),
            formName: $mappedValue('form_name'),
            postcode: $mappedValue('postcode'),
            locality: $mappedValue('locality'),
        );
    }

    /**
     * The deal's custom field values in the shape each field stores.
     * `CaptureLead` leaves out what still does not fit and notes it.
     *
     * @param  array<string, non-empty-array<string, mixed>>  $mapped
     * @return array<string, mixed>
     */
    private function customFieldValues(array $mapped): array
    {
        $definitions = $this->customFields->definitions(Deal::ALIAS)->keyBy('key');
        $values = [];

        foreach ($mapped as $target => $submitted) {
            $key = FieldTargets::customFieldKey($target);

            if ($key === null || $key === '') {
                continue;
            }

            $field = $definitions->get($key);
            $values[$key] = $field === null ? $this->first($mapped, $target) : $this->customFieldValue($field, $submitted);
        }

        return $values;
    }

    /**
     * @param  non-empty-array<string, mixed>  $submitted
     */
    private function customFieldValue(CustomField $field, array $submitted): mixed
    {
        $values = [];

        foreach ($submitted as $value) {
            foreach (is_array($value) ? $value : [$value] as $item) {
                $values[] = $item;
            }
        }

        $storage = $field->fieldType()->storage();

        if ($storage === CustomFieldStorage::Boolean) {
            $value = $values[0] ?? null;

            return is_bool($value) ? $value : (filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $value);
        }

        $texts = array_map(fn (mixed $value): string => $this->option($field, (string) $this->text($value)), $values);

        return $storage === CustomFieldStorage::Multi ? array_values(array_unique($texts)) : implode(', ', $texts);
    }

    /**
     * Websites often send an option's label; the field stores its value.
     */
    private function option(CustomField $field, string $text): string
    {
        if (! $field->fieldType()->usesOptions()) {
            return $text;
        }

        $options = $field->optionValues();

        return array_find($options, fn (string $value): bool => $value === $text)
            ?? array_find($options, fn (string $value): bool => mb_strtolower($field->optionLabel($value) ?? $value) === mb_strtolower($text))
            ?? $text;
    }

    /**
     * The first value mapped to the target, as text.
     *
     * @param  array<string, non-empty-array<string, mixed>>  $mapped
     */
    private function first(array $mapped, string $target): ?string
    {
        $values = $mapped[$target] ?? [];

        return $values === [] ? null : $this->text(reset($values));
    }

    private function text(mixed $value): ?string
    {
        return match (true) {
            is_array($value) => implode(', ', array_map(fn (mixed $item): string => (string) $this->text($item), $value)),
            is_bool($value) => $value ? 'Yes' : 'No',
            is_scalar($value) => (string) $value,
            default => null,
        };
    }
}

<?php

namespace App\Modules\Platform\Data;

use App\Modules\Platform\Contracts\PackRegistry;
use App\Modules\Platform\Contracts\SettingsGroup;
use App\Modules\Platform\Data\Settings\BrandSettings;
use App\Modules\Platform\Data\Settings\BusinessSettings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Data\Settings\TaxSettings;
use Closure;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The answers `crm:install` collects, from flags or prompts (DES-0006
 * "crm:install", P7). Country values (currency, tax, business identifier,
 * locale, timezone) are install answers, never pack data.
 */
final readonly class InstallAnswers
{
    /**
     * The key of the first tax rate (DES-0002 amendment 2026-12-14).
     */
    public const string TAX_RATE_KEY = 'standard';

    /**
     * The settings groups the answers can set.
     *
     * @var list<class-string<SettingsGroup>>
     */
    public const array SETTINGS_GROUPS = [BrandSettings::class, RegionalSettings::class, BusinessSettings::class, TaxSettings::class];

    private const array LABELS = [
        'name' => 'Brand name',
        'legal_name' => 'Legal business name',
        'locale' => 'Locale',
        'timezone' => 'Timezone',
        'currency' => 'Currency',
        'tax_label' => 'Name of the tax',
        'tax_rate' => 'Tax percentage',
        'prices_include_tax' => 'Prices include tax',
        'identifier_label' => 'Business identifier label',
        'identifier_value' => 'Business identifier value',
    ];

    public function __construct(
        public string $pack,
        public string $name,
        public ?string $legalName,
        public string $locale,
        public string $timezone,
        public string $currency,
        public ?string $taxLabel,
        public ?string $taxRate,
        public bool $pricesIncludeTax,
        public ?string $identifierLabel,
        public ?string $identifierValue,
        public string $ownerName,
        public string $ownerEmail,
    ) {}

    /**
     * Validates raw answers (snake_case keys, empty strings read as unanswered).
     *
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public static function from(array $input): self
    {
        $input = array_map(fn (mixed $value): mixed => is_string($value) ? (trim($value) === '' ? null : trim($value)) : $value, $input);
        $input['currency'] = is_string($input['currency'] ?? null) ? strtoupper($input['currency']) : null;

        /** @var array{pack: string, name: string, legal_name?: string|null, locale: string, timezone: string, currency: string, tax_label?: string|null, tax_rate?: string|null, prices_include_tax?: bool|null, identifier_label?: string|null, identifier_value?: string|null, owner_name: string, owner_email: string} $valid */
        $valid = Validator::make($input, self::rules())->validate();

        return new self(
            pack: $valid['pack'],
            name: $valid['name'],
            legalName: $valid['legal_name'] ?? null,
            locale: $valid['locale'],
            timezone: $valid['timezone'],
            currency: $valid['currency'],
            taxLabel: $valid['tax_label'] ?? null,
            taxRate: $valid['tax_rate'] ?? null,
            pricesIncludeTax: (bool) ($valid['prices_include_tax'] ?? false),
            identifierLabel: $valid['identifier_label'] ?? null,
            identifierValue: $valid['identifier_value'] ?? null,
            ownerName: $valid['owner_name'],
            ownerEmail: mb_strtolower($valid['owner_email']),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'pack' => ['required', 'string', Rule::in(app(PackRegistry::class)->industryPacks())],
            'name' => ['required', 'string', 'max:'.BrandSettings::DISPLAY_NAME_MAX],
            'legal_name' => ['nullable', 'string', 'max:'.BusinessSettings::NAME_MAX],
            'locale' => ['required', 'string', Rule::in(RegionalSettings::supportedLocales())],
            'timezone' => ['required', 'string', 'timezone:all'],
            'currency' => ['required', 'string', 'size:3', Rule::in(Currency::codes())],
            'tax_label' => ['nullable', 'string', 'max:'.TaxSettings::TAX_LABEL_MAX],
            'tax_rate' => ['nullable', 'string', 'regex:'.TaxSettings::PERCENT_PATTERN, self::atMostOneHundred()],
            'prices_include_tax' => ['nullable', 'boolean'],
            'identifier_label' => ['nullable', 'required_with:identifier_value', 'string', 'max:'.BusinessSettings::IDENTIFIER_LABEL_MAX],
            'identifier_value' => ['nullable', 'required_with:identifier_label', 'string', 'max:'.BusinessSettings::IDENTIFIER_VALUE_MAX],
            'owner_name' => ['required', 'string', 'max:255'],
            'owner_email' => ['required', 'string', 'email', 'max:255'],
        ];
    }

    /**
     * @return Closure(string, mixed, Closure(string): mixed): void
     */
    private static function atMostOneHundred(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) && is_numeric($value) && bccomp($value, '100', 4) > 0) {
                $fail(__('The tax percentage may not be greater than 100.'));
            }
        };
    }

    /**
     * The settings values the answers set, by group; groups the answers do not touch are left out.
     *
     * @return array<class-string<SettingsGroup>, array<string, mixed>>
     */
    public function settings(): array
    {
        $settings = [
            BrandSettings::class => ['display_name' => $this->name],
            RegionalSettings::class => ['locale' => $this->locale, 'timezone' => $this->timezone, 'currency' => $this->currency],
        ];

        $business = array_filter([
            'legal_name' => $this->legalName,
            'identifiers' => $this->identifierLabel === null || $this->identifierValue === null ? null : [
                ['label' => $this->identifierLabel, 'value' => $this->identifierValue, 'show_on_documents' => true],
            ],
        ], fn (mixed $value): bool => $value !== null);

        if ($business !== []) {
            $settings[BusinessSettings::class] = $business;
        }

        if ($this->taxRate !== null) {
            $label = $this->taxLabel ?? TaxSettings::defaults()['tax_label'];

            $settings[TaxSettings::class] = [
                'tax_label' => $label,
                'prices_include_tax' => $this->pricesIncludeTax,
                'rates' => [
                    ['key' => self::TAX_RATE_KEY, 'name' => $label, 'percent' => $this->taxRate, 'archived' => false],
                    ...TaxSettings::defaults()['rates'],
                ],
                'default_rate_key' => self::TAX_RATE_KEY,
            ];
        } elseif ($this->taxLabel !== null || $this->pricesIncludeTax) {
            $settings[TaxSettings::class] = array_filter([
                'tax_label' => $this->taxLabel,
                'prices_include_tax' => $this->pricesIncludeTax,
            ], fn (mixed $value): bool => $value !== null);
        }

        return $settings;
    }

    /**
     * The answers stored on the install run: no secrets, no personal data.
     *
     * @return array<string, mixed>
     */
    public function toRecord(): array
    {
        return [
            'pack' => $this->pack,
            'name' => $this->name,
            'locale' => $this->locale,
            'timezone' => $this->timezone,
            'currency' => $this->currency,
            'tax_label' => $this->taxLabel,
            'tax_rate' => $this->taxRate,
            'prices_include_tax' => $this->pricesIncludeTax,
            'identifier_label' => $this->identifierLabel,
        ];
    }

    /**
     * Compares the answers with the settings in effect after the install
     * stored what it may: the answers to store on the run, with the value in
     * effect wherever an earlier run's value was kept, and one line per
     * answer that is not in effect. The business identifier's value is
     * compared, but never stored or printed.
     *
     * @param  array<class-string<SettingsGroup>, SettingsGroup>  $groups  Every group of `SETTINGS_GROUPS`
     * @return array{record: array<string, mixed>, differences: list<string>}
     */
    public function settledBy(array $groups): array
    {
        $answered = [];

        foreach (self::SETTINGS_GROUPS as $group) {
            $answered[$group] = $group::fromArray($this->settings()[$group] ?? []);
        }

        $given = self::comparable($answered);
        $record = $this->toRecord();
        $differences = [];

        foreach (self::comparable($groups) as $key => $value) {
            if ($value === $given[$key]) {
                continue;
            }

            if (array_key_exists($key, $record)) {
                $record[$key] = $value;
            }

            $differences[] = $key === 'identifier_value'
                ? 'Business identifier value: the stored value is in effect, not the one given'
                : self::LABELS[$key].': ['.self::display($value).'] is in effect, not ['.self::display($given[$key]).']';
        }

        return ['record' => $record, 'differences' => $differences];
    }

    /**
     * The value of each answer as the settings hold it.
     *
     * @param  array<class-string<SettingsGroup>, SettingsGroup>  $groups
     * @return array<key-of<self::LABELS>, string|bool|null>
     */
    private static function comparable(array $groups): array
    {
        $brand = $groups[BrandSettings::class]->toArray();
        $regional = $groups[RegionalSettings::class]->toArray();
        $business = $groups[BusinessSettings::class]->toArray();
        $tax = $groups[TaxSettings::class]->toArray();
        $identifier = $business['identifiers'][0] ?? null;
        $rate = array_column($tax['rates'], null, 'key')[$tax['default_rate_key']] ?? null;
        $hasRate = $rate !== null && $rate['key'] !== TaxSettings::defaults()['default_rate_key'];

        return [
            'name' => $brand['display_name'],
            'legal_name' => $business['legal_name'],
            'locale' => $regional['locale'],
            'timezone' => $regional['timezone'],
            'currency' => $regional['currency'],
            'tax_label' => $tax['tax_label'],
            'tax_rate' => $hasRate ? rtrim(rtrim($rate['percent'], '0'), '.') : null,
            'prices_include_tax' => $tax['prices_include_tax'],
            'identifier_label' => $identifier['label'] ?? null,
            'identifier_value' => $identifier['value'] ?? null,
        ];
    }

    private static function display(string|bool|null $value): string
    {
        return match ($value) {
            null => 'none',
            true => 'yes',
            false => 'no',
            default => $value,
        };
    }
}

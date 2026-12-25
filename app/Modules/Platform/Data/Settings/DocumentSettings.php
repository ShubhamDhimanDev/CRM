<?php

namespace App\Modules\Platform\Data\Settings;

use App\Modules\Platform\Contracts\Concerns\ReadsSettingsValues;
use App\Modules\Platform\Contracts\SettingsGroup;
use App\Modules\Platform\Enums\PaperSize;
use Illuminate\Validation\Rule;
use Locale;

/**
 * Group `platform.documents`: how PDF documents are laid out (DES-0009
 * "PDF documents").
 */
final class DocumentSettings implements SettingsGroup
{
    use ReadsSettingsValues;

    /**
     * Fits the space the layout keeps for it on every page.
     */
    public const int FOOTER_TEXT_MAX = 300;

    /**
     * @param  PaperSize|null  $paper_size  Null uses the usual size of the business's country
     * @param  string|null  $footer_text  Printed at the bottom of every page
     */
    public function __construct(
        public readonly ?PaperSize $paper_size,
        public readonly ?string $footer_text,
    ) {}

    public static function group(): string
    {
        return 'platform.documents';
    }

    public static function defaults(): array
    {
        return [
            'paper_size' => null,
            'footer_text' => null,
        ];
    }

    public static function rules(): array
    {
        return [
            'paper_size' => ['nullable', Rule::enum(PaperSize::class)],
            'footer_text' => ['nullable', 'string', 'max:'.self::FOOTER_TEXT_MAX],
        ];
    }

    public static function fromArray(array $values): static
    {
        $values = [...self::defaults(), ...$values];

        return new self(
            paper_size: PaperSize::tryFrom(self::stringValue($values['paper_size'], '')),
            footer_text: self::nullableString($values['footer_text']),
        );
    }

    public function toArray(): array
    {
        return [
            'paper_size' => $this->paper_size?->value,
            'footer_text' => $this->footer_text,
        ];
    }

    /**
     * The size to print on: the chosen one, or the usual one in the region of
     * the install's locale, else in the country of the business.
     */
    public function paperSize(RegionalSettings $regional, BusinessSettings $business): PaperSize
    {
        $region = Locale::getRegion($regional->locale);

        return $this->paper_size ?? PaperSize::forCountry(is_string($region) && $region !== '' ? $region : $business->address['country']);
    }
}

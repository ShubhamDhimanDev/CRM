<?php

namespace App\Modules\Ai\Data\Settings;

use App\Modules\Platform\Contracts\Concerns\ReadsSettingsValues;
use App\Modules\Platform\Contracts\SettingsGroup;

/**
 * Group `ai.help` (DES-0045): what staff may ask the AI service for, and what
 * it should know about the business. Both only work while a service is
 * connected.
 */
final class AiSettings implements SettingsGroup
{
    use ReadsSettingsValues;

    public const int ABOUT_MAX = 3000;

    public function __construct(
        public readonly bool $summaries,
        public readonly bool $drafts,
        public readonly ?string $about_business,
    ) {}

    public static function group(): string
    {
        return 'ai.help';
    }

    public static function defaults(): array
    {
        return ['summaries' => true, 'drafts' => true, 'about_business' => null];
    }

    public static function rules(): array
    {
        return [
            'summaries' => ['required', 'boolean'],
            'drafts' => ['required', 'boolean'],
            'about_business' => ['nullable', 'string', 'max:'.self::ABOUT_MAX],
        ];
    }

    public static function fromArray(array $values): static
    {
        $values = [...self::defaults(), ...$values];

        return new self(
            self::boolValue($values['summaries'], true),
            self::boolValue($values['drafts'], true),
            self::nullableString($values['about_business']),
        );
    }

    public function toArray(): array
    {
        return ['summaries' => $this->summaries, 'drafts' => $this->drafts, 'about_business' => $this->about_business];
    }
}

<?php

namespace App\Modules\Platform\Data\Settings;

use App\Modules\Platform\Contracts\Concerns\ReadsSettingsValues;
use App\Modules\Platform\Contracts\SettingsGroup;

/**
 * Group `platform.email`: how outgoing mail presents itself
 * (DES-0002 "Phase 1 settings groups").
 *
 * The from address stays in `.env` (`MAIL_FROM_ADDRESS`), because it must
 * match the verified sending domain (ADR-0004 section 3).
 */
final class EmailSettings implements SettingsGroup
{
    use ReadsSettingsValues;

    public const int FROM_NAME_MAX = 100;

    public const int REPLY_TO_MAX = 254;

    public const int FOOTER_TEXT_MAX = 1000;

    /**
     * @param  string|null  $from_name  Null = the brand name
     */
    public function __construct(
        public readonly ?string $from_name,
        public readonly ?string $reply_to,
        public readonly ?string $footer_text,
    ) {}

    public static function group(): string
    {
        return 'platform.email';
    }

    public static function defaults(): array
    {
        return [
            'from_name' => null,
            'reply_to' => null,
            'footer_text' => null,
        ];
    }

    public static function rules(): array
    {
        return [
            'from_name' => ['nullable', 'string', 'max:'.self::FROM_NAME_MAX],
            'reply_to' => ['nullable', 'string', 'email', 'max:'.self::REPLY_TO_MAX],
            'footer_text' => ['nullable', 'string', 'max:'.self::FOOTER_TEXT_MAX],
        ];
    }

    public static function fromArray(array $values): static
    {
        $values = [...self::defaults(), ...$values];

        return new self(
            from_name: self::nullableString($values['from_name']),
            reply_to: self::nullableString($values['reply_to']),
            footer_text: self::nullableString($values['footer_text']),
        );
    }

    public function toArray(): array
    {
        return [
            'from_name' => $this->from_name,
            'reply_to' => $this->reply_to,
            'footer_text' => $this->footer_text,
        ];
    }

    /**
     * The sender name: this group's own, else the brand name.
     */
    public function fromNameFor(BrandSettings $brand): string
    {
        return $this->from_name ?? $brand->name();
    }
}

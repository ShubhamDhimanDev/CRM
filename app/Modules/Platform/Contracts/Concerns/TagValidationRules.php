<?php

namespace App\Modules\Platform\Contracts\Concerns;

use App\Modules\Platform\Models\Tag;
use Closure;

/**
 * Validation rules for a tag name (DES-0005 "Tags"), used by the tag
 * Actions and by the tag Form Requests. Names are tidied
 * (`Tag::tidy()`) before they are validated.
 */
trait TagValidationRules
{
    /**
     * A name that fits `tags.name` and, lower-cased, `tags.normalized_name`
     * (lower-casing can lengthen a string, for example `İ`).
     *
     * @return list<string|Closure(string, mixed, Closure(string): mixed): void>
     */
    protected function tagNameRules(): array
    {
        return [
            'bail',
            'required',
            'string',
            'max:'.Tag::MAX_LENGTH,
            function (string $attribute, mixed $value, Closure $fail): void {
                if (is_string($value) && mb_strlen(Tag::normalize($value)) > Tag::MAX_LENGTH) {
                    $fail(__('validation.max.string', ['max' => Tag::MAX_LENGTH]));
                }
            },
        ];
    }
}

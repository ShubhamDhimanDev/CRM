<?php

namespace App\Modules\Platform\Http\Requests\Admin;

use App\Modules\Platform\Http\Middleware\ResolveSettingsSection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

/**
 * Validates a save of a settings section (DES-0002 "Admin panel", save flow).
 *
 * The rules come from the section's settings group. Only the section's
 * editable fields that the request sends are validated and passed on, so a
 * page may save some keys of a group (for example the brand name without
 * the generated logo paths). `UpdateSettings` validates the merged payload
 * again and runs the group's guard, so it stays the authority.
 * `ResolveSettingsSection` has already authorised the user.
 */
class UpdateSettingsSectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $section = ResolveSettingsSection::sectionOf($this);
        $group = $section->settingsClass;

        if ($group === null) {
            return [];
        }

        $input = $this->all();
        $submitted = array_values(array_filter(
            $section->editableFields(),
            fn (string $field): bool => array_key_exists($field, $input),
        ));

        return array_filter(
            $group::rules(),
            fn (string $attribute): bool => in_array(Str::before($attribute, '.'), $submitted, true),
            ARRAY_FILTER_USE_KEY,
        );
    }

    /**
     * Readable names for nested fields, so an error reads "The percent field
     * is required." instead of "The rates.1.percent field is required.": the
     * last named segment of the path, with underscores as spaces.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $names = [];

        foreach (array_keys($this->rules()) as $attribute) {
            if (! str_contains($attribute, '.')) {
                continue;
            }

            $segments = array_values(array_filter(explode('.', $attribute), fn (string $segment): bool => $segment !== '*'));
            $names[$attribute] = str_replace('_', ' ', (string) end($segments));
        }

        return $names;
    }
}

<?php

namespace App\Modules\Platform\Data\Settings;

use App\Modules\Platform\Contracts\Concerns\ReadsSettingsValues;
use App\Modules\Platform\Contracts\GuardsSettingsChanges;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Contracts\SettingsGroup;
use Illuminate\Validation\ValidationException;

/**
 * Group `platform.modules`: the install-wide on/off state of each module
 * (DES-0002 S11, ADR-0009 section 5).
 *
 * `states` holds only the modules an administrator (or a pack) switched;
 * a module missing from it uses its definition's `enabledByDefault()`, and a
 * core module is always on, whatever is stored. Read the effective state
 * through `Contracts\ModuleRegistry`, and change it through
 * `Actions\SetModuleEnabled`.
 */
final class ModuleSettings implements GuardsSettingsChanges, SettingsGroup
{
    use ReadsSettingsValues;

    /**
     * @param  array<string, bool>  $states  Switched modules by module key, sorted by key
     */
    public function __construct(
        public readonly array $states,
    ) {}

    public static function group(): string
    {
        return 'platform.modules';
    }

    public static function defaults(): array
    {
        return [
            'states' => [],
        ];
    }

    public static function rules(): array
    {
        return [
            'states' => ['present', 'array'],
            'states.*' => ['boolean'],
        ];
    }

    /**
     * Refuses a change that breaks the module rules (core modules stay on,
     * hard dependencies stay enabled), whoever saves the group: the
     * `SetModuleEnabled` Action, a pack or `crm:install`. Only modules whose
     * effective state changes are checked, against the states being saved.
     *
     * @throws ValidationException
     */
    public static function guardChanges(array $before, array $after): void
    {
        $modules = app(ModuleRegistry::class);
        $beforeStates = self::fromArray($before)->states;
        $afterStates = self::fromArray($after)->states;
        $errors = [];

        foreach (array_keys([...$beforeStates, ...$afterStates]) as $key) {
            if (($beforeStates[$key] ?? null) === ($afterStates[$key] ?? null)) {
                continue;
            }

            $refusal = $modules->refusalFor($key, $afterStates[$key] ?? $modules->isEnabledIn($key, $afterStates), $afterStates);

            if ($refusal !== null) {
                $errors["states.{$key}"] = $refusal;
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    public static function fromArray(array $values): static
    {
        $states = [];

        foreach (self::arrayValue($values['states'] ?? []) as $key => $enabled) {
            if (is_string($key) && $key !== '' && (is_bool($enabled) || is_int($enabled) || is_string($enabled))) {
                $states[$key] = self::boolValue($enabled, false);
            }
        }

        ksort($states);

        return new self(states: $states);
    }

    public function toArray(): array
    {
        return [
            'states' => $this->states,
        ];
    }
}

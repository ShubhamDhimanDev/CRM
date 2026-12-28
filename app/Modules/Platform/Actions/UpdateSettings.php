<?php

namespace App\Modules\Platform\Actions;

use App\Models\User;
use App\Modules\Platform\Contracts\GuardsSettingsChanges;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Contracts\SettingsGroup;
use App\Modules\Platform\Data\AuditEntry;
use App\Modules\Platform\Data\JsonContent;
use App\Modules\Platform\Events\SettingsUpdated;
use App\Modules\Platform\Models\Setting;
use App\Modules\Platform\Queries\SettingsReader;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * The only writer of settings (DES-0002 "Settings classes and service").
 *
 * Merges the given values over the group's current values, validates the
 * whole payload with the group's rules, runs the group's
 * `GuardsSettingsChanges` guard when it has one (inside the transaction that
 * locks the row), saves the row and records one
 * audit entry `platform.setting.updated` with the changed keys only, all in
 * one transaction. After commit it forgets the settings cache, so the next
 * read sees the new values, and dispatches `SettingsUpdated`. Saving
 * values that change nothing writes nothing.
 */
class UpdateSettings
{
    public const string AUDIT_EVENT = 'platform.setting.updated';

    public function __construct(private readonly RecordAudit $recordAudit) {}

    /**
     * @template T of SettingsGroup
     *
     * @param  User|null  $actor  Null when written by `crm:install` / `crm:upgrade`
     * @param  class-string<T>  $group
     * @param  array<string, mixed>|Closure(T): array<string, mixed>  $values  Keys to change; keys the group does not know are ignored. A closure gets the current values from the locked row and returns the keys to change, so a change computed from stored values cannot lose a concurrent update
     * @return T The group as saved
     *
     * @throws ValidationException when the merged payload breaks the group's rules or guard
     */
    public function handle(?User $actor, string $group, array|Closure $values): SettingsGroup
    {
        return DB::transaction(function () use ($actor, $group, $values): SettingsGroup {
            $setting = Setting::query()->where('group', $group::group())->lockForUpdate()->first()
                ?? new Setting(['group' => $group::group()]);

            $current = SettingsReader::resolve($group, $setting->exists ? $setting->payload : []);
            $before = $current->toArray();
            $values = $values instanceof Closure ? $values($current) : $values;
            $candidate = [...$before, ...Arr::only($values, array_keys($group::defaults()))];

            /** @var array<string, mixed> $validated */
            $validated = Validator::make($candidate, $group::rules())->validate();
            $saved = SettingsReader::resolve($group, [...$before, ...$validated]);
            $after = $saved->toArray();

            if (is_subclass_of($group, GuardsSettingsChanges::class)) {
                $group::guardChanges($before, $after);
            }

            $changedKeys = array_values(array_filter(
                array_keys($after),
                fn (string $key): bool => ! JsonContent::same($after[$key], $before[$key] ?? null),
            ));

            if ($changedKeys === []) {
                return $saved;
            }

            $setting->payload = $after;
            $setting->updated_by = $actor?->id;
            $setting->save();

            $auditLog = $this->recordAudit->handle(new AuditEntry(
                event: self::AUDIT_EVENT,
                subject: $setting,
                subjectLabel: $group::group(),
                before: Arr::only($before, $changedKeys),
                after: Arr::only($after, $changedKeys),
                actorId: $actor?->id,
            ));

            DB::afterCommit(function () use ($group, $changedKeys, $auditLog): void {
                app(Settings::class)->forget();

                SettingsUpdated::dispatch($group::group(), $changedKeys, $auditLog->actor_id, $auditLog->id);
            });

            return $saved;
        }, attempts: 3);
    }
}

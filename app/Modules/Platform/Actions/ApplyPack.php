<?php

namespace App\Modules\Platform\Actions;

use App\Modules\Platform\Contracts\PackRegistry;
use App\Modules\Platform\Contracts\PackSectionRegistry;
use App\Modules\Platform\Contracts\PackSectionSeeder;
use App\Modules\Platform\Data\AuditEntry;
use App\Modules\Platform\Data\CrmVersion;
use App\Modules\Platform\Data\PackContext;
use App\Modules\Platform\Data\PackManifest;
use App\Modules\Platform\Data\PackResult;
use App\Modules\Platform\Data\PackSectionResult;
use App\Modules\Platform\Enums\ActorType;
use App\Modules\Platform\Enums\ContextKey;
use App\Modules\Platform\Enums\PackRecordOutcome;
use App\Modules\Platform\Models\CrmRelease;
use App\Modules\Platform\Models\InstalledPack;
use App\Modules\Platform\Models\PackRecord;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Applies a pack (DES-0006 "ApplyPack", P4-P6), on install and on every
 * upgrade.
 *
 * 1. Loads the manifest and refuses a pack that does not support the code's
 *    major; validates every item of every section that has a seeder before
 *    anything is written. Sections without a seeder are reported pending.
 * 2. Per section, in manifest order and one transaction per section: skips
 *    items already in `pack_records`, skips (without a row) items whose
 *    dependency does not exist yet, adopts an existing record with the
 *    item's key, or creates the record through the seeder; then records the
 *    `pack_records` row.
 * 3. Records one audit entry `platform.pack.section_applied` per section
 *    that created or adopted anything (actor `system`).
 * 4. Records the industry pack in `installed_packs` (not `core`).
 *
 * Items are never updated or re-created, so admin edits and deletions
 * survive; applying the same pack again changes nothing.
 */
class ApplyPack
{
    public const string AUDIT_EVENT = 'platform.pack.section_applied';

    public function __construct(
        private readonly PackRegistry $packs,
        private readonly PackSectionRegistry $sections,
        private readonly RecordAudit $recordAudit,
    ) {}

    /**
     * @param  array<string, mixed>  $answers  The install answers (no secrets), passed to the seeders
     *
     * @throws InvalidArgumentException when the pack does not exist, does not support this core major or has an invalid item
     * @throws RuntimeException naming the pack, section and item when a seeder fails
     */
    public function handle(string $packKey, array $answers = []): PackResult
    {
        $manifest = $this->packs->manifest($packKey);
        $coreMajor = CrmVersion::parse((string) config('crm.version'))->major;

        if (! $manifest->supportsCoreMajor($coreMajor)) {
            throw new InvalidArgumentException("Pack [{$packKey}] {$manifest->version} does not support core major {$coreMajor}.");
        }

        $this->ensureOnlyIndustryPack($manifest);

        $sections = $this->validatedSections($manifest);
        $context = new PackContext($manifest->key, $manifest->version, $answers);
        $results = [];

        foreach ($manifest->sections as $section) {
            $seeder = $this->sections->seeder($section);

            $results[] = $seeder === null
                ? new PackSectionResult($section, seederRegistered: false)
                : $this->applySection($seeder, $sections[$section], $context);
        }

        $result = new PackResult($manifest->key, $manifest->version, $results);

        if ($manifest->key !== PackRegistry::CORE) {
            $this->recordInstalledPack($manifest, $result);
        }

        return $result;
    }

    /**
     * What `handle()` would do now, without writing anything (`crm:upgrade
     * --dry-run`): the items it would seed as `<section>: <record key>`, and
     * the ones it would skip as `<section>: <record key> (<reason>)`.
     *
     * @return array{new: list<string>, waiting: list<string>}
     *
     * @throws InvalidArgumentException when the pack does not exist or has an invalid item
     */
    public function preview(string $packKey): array
    {
        $new = [];
        $waiting = [];

        foreach ($this->validatedSections($this->packs->manifest($packKey)) as $section => $items) {
            $seeder = $this->sections->seeder($section);

            if ($seeder === null) {
                continue;
            }

            $seeded = $this->seededKeys($packKey, $section);

            foreach ($items as $item) {
                $recordKey = $seeder->recordKey($item);

                if (array_key_exists($recordKey, $seeded)) {
                    continue;
                }

                $reason = $seeder->pendingReason($item);

                if ($reason === null) {
                    $new[] = "{$section}: {$recordKey}";
                } else {
                    $waiting[] = "{$section}: {$recordKey} ({$reason})";
                }
            }
        }

        return ['new' => $new, 'waiting' => $waiting];
    }

    /**
     * An install has exactly one industry pack in Phase 1 (DES-0006), so a
     * resumed install cannot switch to another one halfway.
     *
     * @throws InvalidArgumentException when another industry pack is already installed
     */
    private function ensureOnlyIndustryPack(PackManifest $manifest): void
    {
        if ($manifest->key === PackRegistry::CORE) {
            return;
        }

        $other = InstalledPack::query()->whereNot('key', $manifest->key)->value('key')
            ?? PackRecord::query()->whereNotIn('pack_key', [PackRegistry::CORE, $manifest->key])->value('pack_key');

        if (is_string($other)) {
            throw new InvalidArgumentException("Pack [{$manifest->key}] cannot be applied: this install already uses the pack [{$other}].");
        }
    }

    /**
     * The record keys seeded by earlier runs, as array keys.
     *
     * @return array<string, int>
     */
    private function seededKeys(string $packKey, string $section): array
    {
        return array_flip(PackRecord::query()
            ->where('pack_key', $packKey)
            ->where('section', $section)
            ->pluck('record_key')
            ->all());
    }

    /**
     * The items of every section that has a seeder, keyed by section.
     *
     * @return array<string, list<array<string, mixed>>>
     *
     * @throws InvalidArgumentException naming every invalid item
     */
    private function validatedSections(PackManifest $manifest): array
    {
        $sections = [];
        $errors = [];

        foreach ($manifest->sections as $section) {
            $seeder = $this->sections->seeder($section);

            if ($seeder === null) {
                continue;
            }

            $items = $this->packs->items($manifest, $section);
            $rules = $seeder->rules();
            $rules['key'] = ['required', 'string', ...(array) ($rules['key'] ?? [])];
            $recordKeys = [];

            foreach ($items as $index => $item) {
                $validator = Validator::make($item, $rules);

                if ($validator->fails()) {
                    $errors[] = "{$section}[{$index}]: ".implode(' ', $validator->errors()->all());

                    continue;
                }

                $recordKey = $seeder->recordKey($item);

                if (array_key_exists($recordKey, $recordKeys)) {
                    $errors[] = "{$section}[{$index}]: the key [{$recordKey}] is used twice.";
                }

                $recordKeys[$recordKey] = true;
            }

            $sections[$section] = $items;
        }

        if ($errors !== []) {
            throw new InvalidArgumentException("Pack [{$manifest->key}] has invalid items: ".implode(' ', $errors));
        }

        return $sections;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function applySection(PackSectionSeeder $seeder, array $items, PackContext $context): PackSectionResult
    {
        $section = $seeder::section();

        return DB::transaction(function () use ($seeder, $items, $context, $section): PackSectionResult {
            $seeded = $this->seededKeys($context->packKey, $section);

            $created = [];
            $adopted = [];
            $pending = [];
            $alreadySeeded = 0;

            foreach ($items as $item) {
                $recordKey = $seeder->recordKey($item);

                if (array_key_exists($recordKey, $seeded)) {
                    $alreadySeeded++;

                    continue;
                }

                try {
                    $reason = $seeder->pendingReason($item);

                    if ($reason !== null) {
                        $pending[$recordKey] = $reason;

                        continue;
                    }

                    $record = $seeder->find($item);
                    $outcome = $record === null ? PackRecordOutcome::Created : PackRecordOutcome::Adopted;
                    $record ??= $seeder->create($item, $context);
                } catch (Throwable $exception) {
                    throw new RuntimeException("Pack [{$context->packKey}], item [{$section}: {$recordKey}]: ".CrmRelease::describeError($exception), previous: $exception);
                }

                PackRecord::query()->create([
                    'pack_key' => $context->packKey,
                    'section' => $section,
                    'record_key' => $recordKey,
                    'record_type' => $record->type,
                    'record_id' => $record->id,
                    'outcome' => $outcome,
                    'pack_version' => $context->packVersion,
                    'seeded_at' => CarbonImmutable::now('UTC'),
                ]);

                if ($outcome === PackRecordOutcome::Created) {
                    $created[] = $recordKey;
                } else {
                    $adopted[] = $recordKey;
                }
            }

            $result = new PackSectionResult($section, true, $created, $adopted, $pending, $alreadySeeded);

            if ($result->changedAnything()) {
                $this->recordAudit->handle(new AuditEntry(
                    event: self::AUDIT_EVENT,
                    context: [
                        'pack' => $context->packKey,
                        'pack_version' => $context->packVersion,
                        'section' => $section,
                        'created' => $created,
                        'adopted' => $adopted,
                        'pending' => array_keys($pending),
                    ],
                    actorType: ActorType::System,
                    actorLabel: $this->origin(),
                ));
            }

            return $result;
        });
    }

    /**
     * The command that applies the pack, for the audit actor label.
     */
    private function origin(): string
    {
        $origin = Context::getHidden(ContextKey::Origin->value);

        return is_string($origin) && $origin !== '' ? $origin : 'crm:pack';
    }

    /**
     * Stores the industry pack and the version applied; a run that changes
     * nothing for the same version leaves the row as it is.
     */
    private function recordInstalledPack(PackManifest $manifest, PackResult $result): void
    {
        $now = CarbonImmutable::now('UTC');
        $installed = InstalledPack::query()->where('key', $manifest->key)->first();

        if ($installed === null) {
            InstalledPack::query()->create(['key' => $manifest->key, 'version' => $manifest->version, 'applied_at' => $now, 'last_applied_at' => $now]);

            return;
        }

        if ($installed->version !== $manifest->version || $result->changedAnything()) {
            $installed->update(['version' => $manifest->version, 'last_applied_at' => $now]);
        }
    }
}

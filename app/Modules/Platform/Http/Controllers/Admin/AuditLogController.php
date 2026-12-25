<?php

namespace App\Modules\Platform\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Platform\Actions\RecordAudit;
use App\Modules\Platform\Contracts\RecordTypeRegistry;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Queries\AuditLogQuery;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The audit log viewer (DES-0003 "Viewer", TASK-0026), read-only. The route
 * authorises `platform.audit.view`. Days and times are in the install's time
 * zone. A filter that is not understood is ignored.
 */
class AuditLogController extends Controller
{
    public function __construct(private readonly RecordTypeRegistry $recordTypes) {}

    public function index(Request $request, AuditLogQuery $auditLogs, Settings $settings): Response
    {
        $regional = $settings->get(RegionalSettings::class);

        $actorId = $request->integer('user') ?: null;
        $type = $this->key($request, 'type');
        $recordId = $type === null ? null : ($request->integer('record') ?: null);
        $event = $this->key($request, 'event');
        $from = $this->day($request, 'from', $regional->timezone);
        $until = $this->day($request, 'until', $regional->timezone);

        $entries = $auditLogs->paginate(
            actorId: $actorId,
            subjectType: $type,
            subjectId: $recordId,
            event: $event,
            from: $from,
            until: $until?->endOfDay(),
        )->withQueryString();

        return Inertia::render('platform/admin/audit-log', [
            'entries' => $entries->through(fn (AuditLog $entry): array => $this->entryProps($entry, $request->user())),
            'filters' => [
                'user' => $actorId,
                'type' => $type,
                'record' => $recordId,
                'event' => $event,
                'from' => $from?->toDateString(),
                'until' => $until?->toDateString(),
            ],
            'options' => [
                'users' => User::query()->orderBy('name')->orderBy('id')->get(['id', 'name'])
                    ->map(fn (User $user): array => ['id' => $user->id, 'name' => $user->name])
                    ->all(),
                'types' => $this->options('subject_type', $this->typeLabel(...)),
                'events' => $this->options('event', $this->eventLabel(...)),
            ],
            'timezone' => $regional->timezone,
            'locale' => $regional->locale,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function entryProps(AuditLog $entry, ?User $viewer): array
    {
        return [
            'id' => $entry->id,
            'occurredAt' => $entry->occurred_at->toIso8601String(),
            'event' => $this->eventLabel($entry->event),
            'actorType' => $entry->actor_type->value,
            'actorLabel' => $entry->actor_label,
            'subject' => $entry->subject_type === null ? null : [
                'type' => $entry->subject_type,
                'typeLabel' => $this->typeLabel($entry->subject_type),
                'id' => $entry->subject_id,
                'label' => $entry->subject_label,
            ],
            'before' => (object) $this->visibleValues($entry, $entry->diff['before'] ?? [], $viewer),
            'after' => (object) $this->visibleValues($entry, $entry->diff['after'] ?? [], $viewer),
            'context' => (object) ($entry->context ?? []),
            'source' => $entry->source->value,
            'ipAddress' => $entry->ip_address,
        ];
    }

    /**
     * The values with those the viewer may not see replaced, such as cost
     * prices (`RecordType::$restrictedAttributes`).
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function visibleValues(AuditLog $entry, array $values, ?User $viewer): array
    {
        $restricted = $entry->subject_type === null ? [] : $this->recordTypes->get($entry->subject_type)->restrictedAttributes ?? [];

        foreach ($restricted as $attribute => $permission) {
            if (isset($values[$attribute]) && $viewer?->can($permission) !== true) {
                $values[$attribute] = RecordAudit::REDACTED;
            }
        }

        return $values;
    }

    /**
     * The values that occur in the log, by label. Both columns lead an index
     * (DES-0003 index map).
     *
     * @param  callable(string): string  $label
     * @return list<array{value: string, label: string}>
     */
    private function options(string $column, callable $label): array
    {
        return array_values(AuditLog::query()
            ->whereNotNull($column)
            ->distinct()
            ->pluck($column)
            ->map(fn (mixed $value): array => ['value' => (string) $value, 'label' => $label((string) $value)])
            ->sortBy('label', SORT_NATURAL | SORT_FLAG_CASE)
            ->all());
    }

    private function typeLabel(string $alias): string
    {
        return $this->recordTypes->get($alias)->label ?? $this->sentence(Str::after($alias, '.'));
    }

    /**
     * `platform.role.permissions_changed` reads "Role permissions changed".
     */
    private function eventLabel(string $event): string
    {
        return $this->sentence(Str::after($event, '.'));
    }

    private function sentence(string $key): string
    {
        return Str::ucfirst(str_replace(['.', '_'], ' ', $key));
    }

    /**
     * A key such as `platform.user` from the query string.
     */
    private function key(Request $request, string $parameter): ?string
    {
        $value = $request->query($parameter);

        return is_string($value) && preg_match('/^[a-z0-9._-]{1,100}$/', $value) === 1 ? $value : null;
    }

    /**
     * The start of a `YYYY-MM-DD` day in the install's time zone.
     */
    private function day(Request $request, string $parameter, string $timezone): ?CarbonImmutable
    {
        $value = $request->query($parameter);

        if (! is_string($value) || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts) !== 1 || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            return null;
        }

        return CarbonImmutable::parse($value, $timezone)->startOfDay();
    }
}
